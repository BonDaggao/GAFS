<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentProfileEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_profile_returns_their_enrolled_classes(): void
    {
        $studentUser = User::factory()->create(['role' => 'student']);
        $teacherUser = User::factory()->create(['role' => 'teacher', 'name' => 'Test Teacher']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '10']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $subject = Subject::create(['name' => 'Test Subject']);
        $assignment = TeachingAssignment::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => 'STUDENT-001',
            'grade_level' => '10',
            'section_id' => $section->id,
            'parent_guardian_number' => '09171234567',
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $student->teachingAssignments()->attach($assignment->id, ['enrollment_type' => 'regular']);

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertJsonCount(1, 'enrollments')
            ->assertJsonPath('enrollments.0.subject', 'Test Subject')
            ->assertJsonPath('enrollments.0.teacher_name', 'Test Teacher')
            ->assertJsonPath('enrollments.0.block', 'Test Section')
            ->assertJsonPath('enrollments.0.enrollment_type', 'regular')
            ->assertJsonPath('student.parent_email', 'parent@example.com')
            ->assertJsonPath('student.parent_guardian_number', '09171234567');
    }
}
