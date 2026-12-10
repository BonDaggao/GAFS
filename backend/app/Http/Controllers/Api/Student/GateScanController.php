<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\GateEntry;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GateScanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $student = $request->user()->student;

        if (! $student) {
            return response()->json(['message' => 'Student profile not found.'], 404);
        }

        $dates = GateEntry::query()
            ->where('student_id', $student->id)
            ->select('scan_date')
            ->distinct()
            ->orderByDesc('scan_date')
            ->limit(90)
            ->pluck('scan_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->values();

        $selectedDate = $validated['date'] ?? $dates->first();

        $records = $selectedDate
            ? GateEntry::query()
                ->where('student_id', $student->id)
                ->whereDate('scan_date', $selectedDate)
                ->orderBy('scanned_at')
                ->get(['id', 'scan_date', 'scanned_at', 'period', 'scan_type', 'scan_number'])
                ->map(fn (GateEntry $entry) => [
                    'id' => $entry->id,
                    'period' => $entry->period,
                    'scan_type' => $entry->scan_type,
                    'scan_number' => $entry->scan_number,
                    'scanned_at' => $entry->scanned_at?->toIso8601String(),
                ])
            : collect();

        return response()->json([
            'dates' => $dates,
            'selected_date' => $selectedDate,
            'records' => $records,
        ]);
    }
}
