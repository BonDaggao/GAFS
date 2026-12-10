<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSubjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_classes_assigned_to_each_subject(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create(['role' => 'teacher', 'name' => 'Ana Garcia']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $subject = Subject::create(['name' => 'Mathematics']);
        $section = Section::create(['name' => 'Grade 11 - STEM A', 'grade_level' => '11']);
        TeachingAssignment::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/subjects')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Mathematics')
            ->assertJsonPath('data.0.teaching_assignments_count', 1)
            ->assertJsonPath('data.0.teaching_assignments.0.section.name', 'Grade 11 - STEM A')
            ->assertJsonPath('data.0.teaching_assignments.0.teacher.user.name', 'Ana Garcia');
    }
}
