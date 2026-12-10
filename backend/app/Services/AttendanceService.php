<?php

namespace App\Services;

use App\Jobs\SendAttendanceEmail;
use App\Jobs\SendGateArrivalEmail;
use App\Jobs\SendGateArrivalSms;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\GateEntry;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class AttendanceService
{
    // -------------------------------------------------------------------------
    // Daily student QR token
    // -------------------------------------------------------------------------

    /**
     * Return the student's daily QR token, regenerating it if it's from a previous day.
     */
    public function getOrCreateDailyToken(Student $student): string
    {
        $today = now()->toDateString();

        if ($student->daily_qr_date?->toDateString() === $today && $student->daily_qr_token) {
            return $student->daily_qr_token;
        }

        // Generate a new unique token for today
        do {
            $token = Str::uuid()->toString();
        } while (Student::where('daily_qr_token', $token)->exists());

        $student->update([
            'daily_qr_token' => $token,
            'daily_qr_date' => $today,
        ]);

        return $token;
    }

    // -------------------------------------------------------------------------
    // Gate entry (hardware scanner)
    // -------------------------------------------------------------------------

    /**
     * Record a gate entry for the student whose daily token matches.
     * Each period allows three scans: IN, duplicate, then OUT.
     */
    public function recordGateEntry(string $token): array
    {
        $today = now()->toDateString();

        $student = Student::query()
            ->where('daily_qr_token', $token)
            ->whereDate('daily_qr_date', $today)
            ->with(['user', 'section'])
            ->first();

        if (! $student) {
            return ['entry' => null, 'status' => 'invalid'];
        }

        $now = now();
        $time = $now->format('H:i:s');

        if (config('gate.time_rules_enabled')) {
            if ($time < '07:00:00' || $time >= '18:00:00') {
                return ['entry' => null, 'status' => 'outside_scan_hours', 'student' => $student];
            }
        }

        return DB::transaction(function () use ($student, $today, $now, $token, $time) {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if (config('gate.time_rules_enabled')) {
                $period = $time < '12:00:00' ? 'morning' : 'afternoon';
            } else {
                $morningScans = GateEntry::query()
                    ->where('student_id', $student->id)
                    ->whereDate('scan_date', $today)
                    ->where('period', 'morning')
                    ->count();

                $period = $morningScans < 3 ? 'morning' : 'afternoon';
            }

            $periodEndsAt = $period === 'morning'
                ? $now->copy()->setTime(12, 0)
                : $now->copy()->setTime(18, 0);

            $entries = GateEntry::query()
                ->where('student_id', $student->id)
                ->whereDate('scan_date', $today)
                ->where('period', $period)
                ->orderBy('scan_number')
                ->get();

            $lastEntry = $entries->last();
            if ($lastEntry?->scan_type === 'in' && config('gate.time_rules_enabled')) {
                $autoOutAt = Carbon::parse($lastEntry->scanned_at)->addHour();
                if ($periodEndsAt->lessThan($autoOutAt)) {
                    $autoOutAt = $periodEndsAt;
                }

                if ($now->greaterThanOrEqualTo($autoOutAt)) {
                    $lastEntry = $this->createGateEntry(
                        $student,
                        $today,
                        $period,
                        'out',
                        $autoOutAt,
                        $lastEntry->qr_token_used ?? $token,
                        $lastEntry->scan_number + 1,
                    );

                    return ['entry' => $lastEntry, 'status' => 'already_scanned', 'student' => $student];
                }
            }

            $nextNumber = ($lastEntry?->scan_number ?? 0) + 1;
            if ($nextNumber > 3) {
                return ['entry' => $lastEntry, 'status' => 'period_complete', 'student' => $student];
            }

            $scanType = match ($nextNumber) {
                1 => 'in',
                2 => 'duplicate',
                3 => 'out',
            };
            $entry = $this->createGateEntry($student, $today, $period, $scanType, $now, $token, $nextNumber);

            if ($period === 'morning' && $nextNumber === 1) {
                SendGateArrivalEmail::dispatch($student, $entry);

                if (config('services.semaphore.enabled') && filled($student->parent_guardian_number)) {
                    SendGateArrivalSms::dispatch($student, $entry);
                }
            }

            return [
                'entry' => $entry,
                'status' => match ($scanType) {
                    'in' => 'checked_in',
                    'duplicate' => 'duplicate_scan',
                    'out' => 'checked_out',
                },
                'student' => $student,
            ];
        });
    }

    /**
     * Automatically close open periods after one hour, or at the period cutoff.
     */
    public function autoCloseGateEntries(): int
    {
        if (! config('gate.time_rules_enabled')) {
            return 0;
        }

        $now = now();
        $closedCount = 0;

        $openEntries = GateEntry::query()
            ->whereIn('period', ['morning', 'afternoon'])
            ->where('scan_type', 'in')
            ->whereDate('scan_date', '<=', $now->toDateString())
            ->orderBy('id')
            ->get();

        foreach ($openEntries as $checkIn) {
            $closedCount += DB::transaction(function () use ($checkIn, $now) {
                Student::query()->whereKey($checkIn->student_id)->lockForUpdate()->firstOrFail();

                $entries = GateEntry::query()
                    ->where('student_id', $checkIn->student_id)
                    ->whereDate('scan_date', $checkIn->scan_date->toDateString())
                    ->where('period', $checkIn->period)
                    ->orderBy('scan_number')
                    ->get();
                $lastEntry = $entries->last();

                if (! $lastEntry || ! in_array($lastEntry->scan_type, ['in', 'duplicate'], true)) {
                    return 0;
                }

                $checkOutAt = Carbon::parse($checkIn->scanned_at)->addHour();
                $periodEndsAt = Carbon::parse($checkIn->scan_date->toDateString().' '.
                    ($checkIn->period === 'morning' ? '12:00:00' : '18:00:00'));

                if ($periodEndsAt->lessThan($checkOutAt)) {
                    $checkOutAt = $periodEndsAt;
                }

                if ($checkOutAt->greaterThan($now)) {
                    return 0;
                }

                $this->createGateEntry(
                    $checkIn->student,
                    $checkIn->scan_date->toDateString(),
                    $checkIn->period,
                    'out',
                    $checkOutAt,
                    $checkIn->qr_token_used ?? '',
                    $lastEntry->scan_number + 1,
                );

                return 1;
            });
        }

        return $closedCount;
    }

    private function createGateEntry(
        Student $student,
        string $date,
        string $period,
        string $scanType,
        Carbon $scannedAt,
        string $token,
        int $scanNumber,
    ): GateEntry {
        return GateEntry::create([
            'student_id' => $student->id,
            'scan_date' => $date,
            'scanned_at' => $scannedAt,
            'qr_token_used' => $token,
            'period' => $period,
            'scan_type' => $scanType,
            'scan_number' => $scanNumber,
        ]);
    }

    // -------------------------------------------------------------------------
    // Session roster
    // -------------------------------------------------------------------------

    /**
     * Return enrolled students for a session, each annotated with:
     *  - gate_entry_today (bool)
     *  - attendance_status (present|absent|late|null)
     *  - attendance_record_id (int|null)
     */
    public function getSessionRoster(ClassSession $session): Collection
    {
        $enrollments = StudentEnrollment::query()
            ->where('teaching_assignment_id', $session->teaching_assignment_id)
            ->with(['student.user', 'student.gateEntries' => function ($q) use ($session) {
                $q->whereDate('scan_date', $session->session_date->toDateString());
            }])
            ->get();

        // Index existing attendance records by student_id
        $records = AttendanceRecord::query()
            ->where('class_session_id', $session->id)
            ->get()
            ->keyBy('student_id');

        return $enrollments->map(function ($enrollment) use ($records) {
            $student = $enrollment->student;
            $record = $records->get($student->id);
            $latestGateEntry = $student->gateEntries->sortByDesc('scanned_at')->first();

            return (object) [
                'student_id' => $student->id,
                'student_name' => $student->user?->name,
                'student_number' => $student->student_number,
                'gate_entry_today' => $latestGateEntry !== null && $latestGateEntry->scan_type !== 'out',
                'gate_scanned_at' => $latestGateEntry?->scanned_at,
                'attendance_status' => $record?->status,
                'attendance_record_id' => $record?->id,
                'enrollment_type' => $enrollment->enrollment_type,
            ];
        });
    }

    // -------------------------------------------------------------------------
    // Auto-finalize pending attendance when a session finishes
    // -------------------------------------------------------------------------

    /**
     * When a session is closed or expires, mark enrolled students without an
     * explicit attendance record as absent. Explicit records are preserved.
     */
    public function finalizeSessionAttendance(ClassSession $session): void
    {
        if (! $session->teaching_assignment_id) {
            return;
        }

        $enrollments = StudentEnrollment::query()
            ->where('teaching_assignment_id', $session->teaching_assignment_id)
            ->with('student')
            ->get();

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;

            $alreadyRecorded = AttendanceRecord::query()
                ->where('student_id', $student->id)
                ->where('class_session_id', $session->id)
                ->exists();

            if ($alreadyRecorded) {
                continue;
            }

            $record = AttendanceRecord::create([
                'student_id' => $student->id,
                'class_session_id' => $session->id,
                'status' => 'absent',
                'scanned_at' => null,
            ]);

            SendAttendanceEmail::dispatch($student, $session, 'absent');
        }

        $session->update(['absent_processed' => true]);
    }

    // -------------------------------------------------------------------------
    // Cron / scheduled job: mark absent for expired sessions not yet closed
    // -------------------------------------------------------------------------

    public function markAbsentForExpiredSessions(): int
    {
        $processedCount = 0;

        $sessions = ClassSession::query()
            ->where('expires_at', '<=', now())
            ->where('absent_processed', false)
            ->whereNull('closed_at')
            ->whereNotNull('teaching_assignment_id')
            ->get();

        foreach ($sessions as $session) {
            $this->finalizeSessionAttendance($session);
            $processedCount++;
        }

        return $processedCount;
    }

    // -------------------------------------------------------------------------
    // QR SVG helper
    // -------------------------------------------------------------------------

    public function qrCodeSvg(string $token): string
    {
        return (string) QrCode::size(300)->margin(2)->errorCorrection('H')->generate($token);
    }
}
