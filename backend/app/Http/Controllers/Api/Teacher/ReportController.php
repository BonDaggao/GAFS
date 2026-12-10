<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\EmailLog;
use App\Models\GateEntry;
use App\Models\SmsLog;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function attendance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'status' => ['nullable', 'in:present,absent,late'],
            'student' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
        ]);

        $records = $this->attendanceQuery($request, $validated)->get();

        $summary = [
            'total' => $records->count(),
            'present' => $records->where('status', 'present')->count(),
            'late' => $records->where('status', 'late')->count(),
            'absent' => $records->where('status', 'absent')->count(),
        ];

        return response()->json([
            'summary' => $summary,
            'data' => $records,
        ]);
    }

    public function attendancePdf(Request $request): Response
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'status' => ['nullable', 'in:present,absent,late'],
            'student' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
        ]);

        $records = $this->attendanceQuery($request, $validated)->get();
        $summary = [
            'total' => $records->count(),
            'present' => $records->where('status', 'present')->count(),
            'late' => $records->where('status', 'late')->count(),
            'absent' => $records->where('status', 'absent')->count(),
        ];

        $studentSummaries = $records
            ->groupBy('student_id')
            ->map(function ($studentRecords) {
                return [
                    'student' => $studentRecords->first()->student,
                    'records' => $studentRecords,
                    'summary' => [
                        'total' => $studentRecords->count(),
                        'present' => $studentRecords->where('status', 'present')->count(),
                        'late' => $studentRecords->where('status', 'late')->count(),
                        'absent' => $studentRecords->where('status', 'absent')->count(),
                    ],
                ];
            })
            ->sortBy(fn (array $item) => $item['student']?->user?->name ?? '')
            ->values();

        $studentIds = $records->pluck('student_id')->unique()->filter();
        $gateReports = Student::with(['user', 'section'])
            ->whereIn('id', $studentIds)
            ->get()
            ->map(function (Student $student) use ($validated) {
                $entries = GateEntry::where('student_id', $student->id)
                    ->when($validated['from'] ?? null, fn ($query, $from) => $query->whereDate('scan_date', '>=', $from))
                    ->when($validated['to'] ?? null, fn ($query, $to) => $query->whereDate('scan_date', '<=', $to))
                    ->orderBy('scan_date')
                    ->get();

                $days = $entries
                    ->groupBy(fn (GateEntry $entry) => $entry->scan_date->toDateString())
                    ->map(function ($dayEntries, $date) {
                        $firstBy = fn (string $period, string $scanType) => $dayEntries
                            ->where('period', $period)
                            ->where('scan_type', $scanType)
                            ->sortBy('scanned_at')
                            ->first()?->scanned_at?->format('g:i A');

                        return [
                            'date' => $date,
                            'morning_in' => $firstBy('morning', 'in'),
                            'morning_out' => $firstBy('morning', 'out'),
                            'afternoon_in' => $firstBy('afternoon', 'in'),
                            'afternoon_out' => $firstBy('afternoon', 'out'),
                        ];
                    })
                    ->sortKeys()
                    ->values();

                return [
                    'student' => $student,
                    'days' => collect($days),
                ];
            });

        $pdf = Pdf::loadView('reports.attendance-pdf', [
            'teacher' => $request->user(),
            'filters' => $validated,
            'generatedAt' => now(),
            'records' => $records,
            'summary' => $summary,
            'studentSummaries' => $studentSummaries,
            'gateReports' => $gateReports,
        ]);

        return $pdf->download('attendance-report.pdf');
    }

    public function weeklySummary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $validated['from'] ?? now()->subWeek()->startOfWeek()->toDateString();
        $to = $validated['to'] ?? now()->subWeek()->endOfWeek()->toDateString();

        $records = AttendanceRecord::with(['student.user', 'classSession.subject', 'classSession.section'])
            ->whereHas('classSession', fn ($query) => $query
                ->where('teacher_id', $request->user()->id)
                ->whereBetween('session_date', [$from, $to]))
            ->get()
            ->groupBy(fn ($record) => $record->student_id);

        $summary = $records->map(function ($studentRecords) {
            return [
                'student' => $studentRecords->first()->student->load('user'),
                'present' => $studentRecords->where('status', 'present')->count(),
                'late' => $studentRecords->where('status', 'late')->count(),
                'absent' => $studentRecords->where('status', 'absent')->count(),
                'total' => $studentRecords->count(),
            ];
        })->values();

        return response()->json([
            'period' => ['from' => $from, 'to' => $to],
            'data' => $summary,
        ]);
    }

    public function gateNotifications(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;

        if (! $teacher) {
            return response()->json(['message' => 'Teacher profile not found.'], 404);
        }

        $teacherStudents = Student::query()
            ->whereHas('teachingAssignments', fn ($query) => $query->where('teacher_id', $teacher->id));
        $studentIds = (clone $teacherStudents)->select('students.id');

        $gateScans = GateEntry::query()
            ->whereIn('student_id', clone $studentIds)
            ->with(['student.user', 'student.section'])
            ->orderByDesc('scanned_at')
            ->limit(200)
            ->get()
            ->map(fn (GateEntry $entry) => [
                'id' => $entry->id,
                'student_name' => $entry->student?->user?->name ?? 'Unknown student',
                'section' => $entry->student?->section?->name,
                'period' => $entry->period,
                'scan_type' => $entry->scan_type,
                'scanned_at' => $entry->scanned_at,
                'scan_date' => $entry->scan_date?->format('Y-m-d'),
            ]);

        $students = (clone $teacherStudents)
            ->with(['user', 'section', 'parents.user'])
            ->orderBy('student_number')
            ->get()
            ->map(fn (Student $student) => [
                'id' => $student->id,
                'name' => $student->user?->name,
                'student_number' => $student->student_number,
                'grade_level' => $student->grade_level,
                'section' => $student->section?->name,
                'parents' => $student->parents
                    ->map(fn ($parent) => [
                        'name' => $parent->user?->name,
                        'email' => $parent->email ?: $parent->user?->email,
                    ])
                    ->values(),
                'parent_email' => $student->parent_email,
                'parent_guardian_number' => $student->parent_guardian_number,
            ]);

        $emailNotifications = EmailLog::query()
            ->whereNotNull('gate_entry_id')
            ->whereIn('student_id', clone $studentIds)
            ->with('gateEntry:id,scan_date')
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (EmailLog $log) => [
                'id' => 'email-'.$log->id,
                'scan_key' => $log->gate_entry_id ? 'gate-'.$log->gate_entry_id : 'email-'.$log->id,
                'gate_entry_id' => $log->gate_entry_id,
                'student_name' => $log->student_name ?? 'Unknown student',
                'parent_names' => $log->parent_names,
                'status' => $log->status,
                'failure_reason' => $log->failure_reason ?? null,
                'created_at' => $log->created_at,
                'sent_at' => $log->sent_at,
                'scan_date' => $log->gateEntry?->scan_date?->format('Y-m-d'),
            ]);

        $smsNotifications = SmsLog::query()
            ->whereIn('student_id', clone $studentIds)
            ->with('gateEntry:id,scan_date')
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (SmsLog $log) => [
                'id' => 'sms-'.$log->id,
                'scan_key' => $log->gate_entry_id ? 'gate-'.$log->gate_entry_id : 'sms-'.$log->id,
                'gate_entry_id' => $log->gate_entry_id,
                'student_name' => $log->student_name,
                'parent_names' => $log->parent_names,
                'status' => $log->status,
                'failure_reason' => $log->failure_reason,
                'created_at' => $log->created_at,
                'sent_at' => $log->sent_at,
                'scan_date' => $log->gateEntry?->scan_date?->format('Y-m-d'),
            ]);

        $notifications = $emailNotifications
            ->concat($smsNotifications)
            ->groupBy('scan_key')
            ->map(function ($logs) {
                $first = $logs->first();
                $statuses = $logs->pluck('status');
                $status = $statuses->contains('sent')
                    ? 'sent'
                    : ($statuses->contains('pending') ? 'pending' : 'failed');
                $failureReasons = $status === 'sent'
                    ? []
                    : $logs->pluck('failure_reason')->filter()->unique()->values()->all();
                $latest = $logs->sortByDesc('created_at')->first();
                $latestSent = $logs->pluck('sent_at')->filter()->sortDesc()->first();

                return [
                    'id' => $first['scan_key'],
                    'gate_entry_id' => $first['gate_entry_id'],
                    'student_name' => $first['student_name'],
                    'parent_names' => $first['parent_names'],
                    'status' => $status,
                    'failure_reason' => implode('; ', $failureReasons) ?: null,
                    'created_at' => $latest['created_at'],
                    'sent_at' => $latestSent,
                    'scan_date' => $first['scan_date'],
                ];
            })
            ->sortByDesc('created_at')
            ->take(200)
            ->values();

        return response()->json([
            'students' => $students,
            'gate_scans' => $gateScans,
            'notifications' => $notifications,
        ]);
    }

    private function attendanceQuery(Request $request, array $filters)
    {
        return AttendanceRecord::with([
            'student.user',
            'classSession.subject',
            'classSession.section',
        ])
            ->whereHas('classSession', fn ($query) => $query->where('teacher_id', $request->user()->id)
                ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('session_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('session_date', '<=', $to))
                ->when($filters['section_id'] ?? null, fn ($query, $sectionId) => $query->where('section_id', $sectionId)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['student'] ?? null, fn ($query, $student) => $query
                ->whereHas('student.user', fn ($studentQuery) => $studentQuery
                    ->where('name', 'like', "%{$student}%")))
            ->when($filters['subject'] ?? null, fn ($query, $subject) => $query
                ->whereHas('classSession.subject', fn ($subjectQuery) => $subjectQuery
                    ->where('name', 'like', "%{$subject}%")))
            ->latest();
    }
}
