<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminClassOfferingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_make_multiple_teacher_subject_offerings_without_a_program_block(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        $subjects = [
            Subject::create(['name' => 'English']),
            Subject::create(['name' => 'Research']),
        ];

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/class-offerings/bulk', [
                'teacher_id' => $teacher->id,
                'subject_ids' => collect($subjects)->pluck('id')->all(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.created', 2);

        $this->assertDatabaseCount('teacher_subject_offerings', 2);
        $this->assertDatabaseCount('teaching_assignments', 0);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/class-offerings')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.label', 'English — '.$teacher->user->name);
    }

    public function test_teacher_subject_offerings_can_be_removed_without_deleting_existing_classes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        $subject = Subject::create(['name' => 'English']);
        $offering = TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);
        $assignment = TeachingAssignment::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => Section::create(['name' => 'HUMSS', 'grade_level' => '11'])->id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/admin/class-offerings/{$offering->id}")
            ->assertOk();

        $this->assertDatabaseMissing('teacher_subject_offerings', ['id' => $offering->id]);
        $this->assertDatabaseHas('teaching_assignments', ['id' => $assignment->id]);
    }

    public function test_admin_can_sync_a_teachers_subject_offerings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        $keepSubject = Subject::create(['name' => 'English']);
        $removeSubject = Subject::create(['name' => 'Research']);
        TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $keepSubject->id,
        ]);
        TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $removeSubject->id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/teachers/{$teacher->id}/class-offerings", [
                'subject_ids' => [$keepSubject->id],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertDatabaseHas('teacher_subject_offerings', [
            'teacher_id' => $teacher->id,
            'subject_id' => $keepSubject->id,
        ]);
        $this->assertDatabaseMissing('teacher_subject_offerings', [
            'teacher_id' => $teacher->id,
            'subject_id' => $removeSubject->id,
        ]);
    }

    public function test_admin_can_clear_all_subject_offerings_from_a_teacher(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
        ]);
        TeacherSubjectOffering::create([
            'teacher_id' => $teacher->id,
            'subject_id' => Subject::create(['name' => 'English'])->id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/teachers/{$teacher->id}/class-offerings", [
                'subject_ids' => [],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseCount('teacher_subject_offerings', 0);
    }
}
