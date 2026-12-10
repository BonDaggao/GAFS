<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminBulkEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_bulk_enrolls_the_selected_blocks_students_in_a_teacher_subject_offering(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'HUMSS', 'grade_level' => '11']);
        $otherSection = Section::create(['name' => 'STEM', 'grade_level' => '11']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        $firstStudent = $this->createStudent($section, 'STUDENT-001');
        $secondStudent = $this->createStudent($section, 'STUDENT-002');
        $otherBlockStudent = $this->createStudent($otherSection, 'STUDENT-003');

        $subject = Subject::create(['name' => 'English']);
        $offering = TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/enrollments/bulk', [
                'section_id' => $section->id,
                'offering_id' => $offering->id,
                'enrollment_type' => 'irregular',
            ])
            ->assertOk()
            ->assertJsonPath('data.students', 2)
            ->assertJsonPath('data.classes', 1)
            ->assertJsonPath('data.new_enrollments', 2)
            ->assertJsonPath('data.updated_enrollments', 0);

        $assignment = TeachingAssignment::where('teacher_id', $teacher->id)
            ->where('subject_id', $subject->id)
            ->where('section_id', $section->id)
            ->firstOrFail();
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $firstStudent->id,
            'teaching_assignment_id' => $assignment->id,
            'enrollment_type' => 'irregular',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $secondStudent->id,
            'teaching_assignment_id' => $assignment->id,
            'enrollment_type' => 'irregular',
        ]);
        $this->assertDatabaseMissing('student_enrollments', [
            'student_id' => $otherBlockStudent->id,
            'teaching_assignment_id' => $assignment->id,
        ]);
        $this->assertDatabaseHas('teacher_section', [
            'teacher_id' => $teacher->id,
            'section_id' => $section->id,
        ]);
    }

    public function test_bulk_enrollment_reuses_an_existing_block_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'HUMSS', 'grade_level' => '11']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        $student = $this->createStudent($section, 'STUDENT-001');
        $assignment = $this->createAssignment($teacher, $section, 'Physics');
        $offering = TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $assignment->subject_id,
        ]);
        $student->teachingAssignments()->attach($assignment->id, ['enrollment_type' => 'regular']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/enrollments/bulk', [
                'section_id' => $section->id,
                'offering_id' => $offering->id,
                'enrollment_type' => 'irregular',
            ])
            ->assertOk()
            ->assertJsonPath('data.students', 1)
            ->assertJsonPath('data.classes', 1)
            ->assertJsonPath('data.new_enrollments', 0)
            ->assertJsonPath('data.updated_enrollments', 1);

        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'teaching_assignment_id' => $assignment->id,
            'enrollment_type' => 'irregular',
        ]);
        $this->assertDatabaseCount('teaching_assignments', 1);
    }

    private function createStudent(Section $section, string $studentNumber): Student
    {
        return Student::create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'student_number' => $studentNumber,
            'grade_level' => $section->grade_level,
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
    }

    private function createAssignment(Teacher $teacher, Section $section, string $subjectName): TeachingAssignment
    {
        return TeachingAssignment::create([
            'teacher_id' => $teacher->id,
            'subject_id' => Subject::create(['name' => $subjectName])->id,
            'section_id' => $section->id,
        ]);
    }
}
