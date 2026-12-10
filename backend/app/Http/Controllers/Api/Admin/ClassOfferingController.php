<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Models\TeacherSubjectOffering;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassOfferingController extends Controller
{
    public function index(): JsonResponse
    {
        $offerings = TeacherSubjectOffering::with(['teacher.user', 'subject'])
            ->get()
            ->map(fn (TeacherSubjectOffering $offering) => [
                'id' => $offering->id,
                'teacher_id' => $offering->teacher_id,
                'subject_id' => $offering->subject_id,
                'teacher' => $offering->teacher,
                'subject' => $offering->subject,
                'label' => sprintf(
                    '%s — %s',
                    $offering->subject?->name,
                    $offering->teacher?->user?->name,
                ),
            ]);

        return response()->json(['data' => $offerings]);
    }

    public function storeBulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'teacher_id' => ['required', 'exists:teachers,id'],
            'subject_ids' => ['required', 'array', 'min:1'],
            'subject_ids.*' => ['required', 'integer', 'distinct', 'exists:subjects,id'],
        ]);

        $created = 0;

        DB::transaction(function () use ($validated, &$created): void {
            foreach ($validated['subject_ids'] as $subjectId) {
                $offering = TeacherSubjectOffering::firstOrCreate([
                    'teacher_id' => $validated['teacher_id'],
                    'subject_id' => $subjectId,
                ]);

                if ($offering->wasRecentlyCreated) {
                    $created++;
                }
            }
        });

        return response()->json([
            'message' => "{$created} subject offering(s) added.",
            'data' => ['created' => $created],
        ], 201);
    }

    public function syncForTeacher(Request $request, Teacher $teacher): JsonResponse
    {
        $validated = $request->validate([
            'subject_ids' => ['present', 'array'],
            'subject_ids.*' => ['required', 'integer', 'distinct', 'exists:subjects,id'],
        ]);

        $subjectIds = $validated['subject_ids'];

        DB::transaction(function () use ($teacher, $subjectIds): void {
            $removedOfferings = TeacherSubjectOffering::where('teacher_id', $teacher->id);
            if ($subjectIds !== []) {
                $removedOfferings->whereNotIn('subject_id', $subjectIds);
            }
            $removedOfferings->delete();

            foreach ($subjectIds as $subjectId) {
                TeacherSubjectOffering::firstOrCreate([
                    'teacher_id' => $teacher->id,
                    'subject_id' => $subjectId,
                ]);
            }
        });

        return response()->json([
            'message' => 'Teacher subjects updated successfully.',
            'data' => TeacherSubjectOffering::with(['teacher.user', 'subject'])
                ->where('teacher_id', $teacher->id)
                ->get(),
        ]);
    }

    public function destroy(TeacherSubjectOffering $classOffering): JsonResponse
    {
        $classOffering->delete();

        return response()->json(['message' => 'Subject offering removed successfully.']);
    }
}
