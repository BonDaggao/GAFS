<?php

namespace App\Http\Controllers\Api\Gate;

use App\Http\Controllers\Controller;
use App\Models\GateEntry;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GateScanController extends Controller
{
    public function __construct(private AttendanceService $attendanceService) {}

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
        ]);

        $result = $this->attendanceService->recordGateEntry($validated['token']);
        $entry = $result['entry'];
        $student = $result['student'] ?? null;

        if ($result['status'] === 'invalid') {
            return response()->json([
                'status' => 'invalid',
                'message' => 'Invalid or expired QR code.',
            ], 422);
        }

        if ($result['status'] === 'outside_scan_hours') {
            return response()->json([
                'status' => 'outside_scan_hours',
                'message' => 'Gate scans are available from 7:00 AM to 6:00 PM.',
                'data' => [
                    'student_name' => $student->user?->name,
                    'student_number' => $student->student_number,
                    'section' => $student->section?->name,
                    'profile_photo_url' => $student->profilePhotoDataUri(),
                ],
            ]);
        }

        $messages = [
            'checked_in' => ucfirst($entry->period).' IN recorded.',
            'checked_out' => 'OUT recorded.',
            'duplicate_scan' => 'Duplicate scan recorded. Student remains IN; scan again to record OUT.',
            'already_scanned' => 'Both IN and OUT scans are already recorded for this period.',
            'period_complete' => $entry->period === 'morning'
                ? 'Morning scans are complete. Afternoon scans start at 12:00 PM.'
                : 'Afternoon scans are complete for today.',
        ];
        $timeIns = GateEntry::query()
            ->where('student_id', $student->id)
            ->whereDate('scan_date', $entry->scan_date)
            ->where('scan_type', 'in')
            ->whereIn('period', ['morning', 'afternoon'])
            ->orderBy('scan_number')
            ->get(['period', 'scanned_at'])
            ->keyBy('period');

        return response()->json([
            'status' => $result['status'],
            'message' => $messages[$result['status']],
            'data' => [
                'student_name' => $student->user?->name,
                'student_number' => $student->student_number,
                'section' => $student->section?->name,
                'profile_photo_url' => $student->profilePhotoDataUri(),
                'morning_time_in' => isset($timeIns['morning'])
                    ? Carbon::parse($timeIns['morning']->scanned_at)->toIso8601String()
                    : null,
                'afternoon_time_in' => isset($timeIns['afternoon'])
                    ? Carbon::parse($timeIns['afternoon']->scanned_at)->toIso8601String()
                    : null,
                'date' => $entry->scan_date?->toDateString(),
                'period' => $entry->period,
                'scan_type' => $entry->scan_type,
            ],
        ], in_array($result['status'], ['already_scanned', 'period_complete'], true) ? 200 : 201);
    }
}
