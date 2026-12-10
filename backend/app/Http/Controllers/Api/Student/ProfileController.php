<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $student = $user->student;

        if (! $student) {
            return response()->json(['message' => 'Student profile not found.'], 404);
        }

        $student->load([
            'section',
            'teachingAssignments.subject',
            'teachingAssignments.section',
            'teachingAssignments.teacher.user',
        ]);

        $enrollments = $student->teachingAssignments->map(fn ($assignment) => [
            'id' => $assignment->id,
            'enrollment_type' => $assignment->pivot->enrollment_type ?? 'regular',
            'subject' => $assignment->subject?->name,
            'teacher_name' => $assignment->teacher?->user?->name,
            'block' => $assignment->section?->name,
        ]);

        $classmates = $student->section
            ? $student->section->students()->count()
            : 0;

        return response()->json([
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'student' => [
                'student_number' => $student->student_number,
                'grade_level' => $student->grade_level,
                'student_type' => $student->student_type,
                'parent_email' => $student->parent_email,
                'parent_guardian_number' => $student->parent_guardian_number,
                'section' => $student->section,
                'profile_photo_url' => $student->profilePhotoDataUri(),
            ],
            'classmates' => $classmates,
            'enrollments' => $enrollments,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function updatePhoto(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'string', 'max:500000'],
            'content_type' => ['required', 'in:image/jpeg,image/png'],
        ]);

        $student = $request->user()->student;

        if (! $student) {
            return response()->json(['message' => 'Student profile not found.'], 404);
        }

        $contents = base64_decode($validated['photo'], true);
        $image = $contents === false ? false : getimagesizefromstring($contents);
        $mimeType = $contents === false ? false : (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (
            $contents === false
            || $image === false
            || ! in_array($mimeType, ['image/jpeg', 'image/png'], true)
            || $mimeType !== $validated['content_type']
        ) {
            throw ValidationException::withMessages([
                'photo' => 'Upload a valid JPEG or PNG image.',
            ]);
        }

        if (strlen($contents) > 375 * 1024) {
            throw ValidationException::withMessages([
                'photo' => 'The optimized profile photo must be smaller than 375 KB.',
            ]);
        }

        $extension = $mimeType === 'image/png' ? 'png' : 'jpg';
        $path = "student-profiles/{$student->id}/".Str::uuid().".{$extension}";
        $disk = Storage::disk(config('filesystems.profile_photo_disk'));
        $stored = $disk->put($path, $contents);

        if (! $stored) {
            throw new RuntimeException('Unable to store the student profile photo.');
        }

        $previousPath = $student->profile_photo_path;
        try {
            $student->forceFill(['profile_photo_path' => $path])->saveOrFail();
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($previousPath) {
            $disk->delete($previousPath);
        }

        $savedStudent = $student->fresh();
        if (! $savedStudent || $savedStudent->profile_photo_path !== $path) {
            throw new RuntimeException('Unable to verify the saved student profile photo.');
        }

        $savedPhoto = $savedStudent->profilePhotoDataUri();
        if (! $savedPhoto) {
            throw new RuntimeException('Unable to read the saved student profile photo.');
        }

        return response()->json([
            'message' => 'Profile photo updated successfully.',
            'profile_photo_url' => $savedPhoto,
        ]);
    }

    public function deletePhoto(Request $request): JsonResponse
    {
        $student = $request->user()->student;

        if (! $student) {
            return response()->json(['message' => 'Student profile not found.'], 404);
        }

        $photoPath = $student->profile_photo_path;
        if ($photoPath) {
            $student->forceFill(['profile_photo_path' => null])->saveOrFail();

            if (! Storage::disk(config('filesystems.profile_photo_disk'))->delete($photoPath)) {
                throw new RuntimeException('Unable to delete the student profile photo file.');
            }
        }

        return response()->json([
            'message' => 'Profile photo deleted successfully.',
            'profile_photo_url' => null,
        ]);
    }
}
