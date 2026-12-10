<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_student_with_a_12_digit_lrn_and_parent_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '10']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/students', [
                'name' => 'Test Student',
                'email' => 'student@example.com',
                'password' => 'password123',
                'student_number' => '123456789012',
                'grade_level' => '10',
                'section_id' => $section->id,
                'student_type' => 'regular',
                'parent_guardian_number' => '+639171234567',
                'parent_email' => 'parent@example.com',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student_number', '123456789012')
            ->assertJsonPath('data.parent_guardian_number', '+639171234567');

        $this->assertDatabaseHas('students', [
            'student_number' => '123456789012',
            'parent_guardian_number' => '+639171234567',
        ]);
    }

    public function test_admin_cannot_create_a_student_with_an_lrn_that_is_not_12_digits(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '10']);

        foreach (['12345678901', '1234567890123', '12345678901a'] as $studentNumber) {
            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/admin/students', [
                    'name' => 'Test Student',
                    'email' => Str::uuid().'@example.com',
                    'password' => 'password123',
                    'student_number' => $studentNumber,
                    'grade_level' => '10',
                    'section_id' => $section->id,
                    'student_type' => 'regular',
                    'parent_email' => 'parent@example.com',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('student_number');
        }
    }

    public function test_admin_can_update_a_student_parent_guardian_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '10']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => 'EXISTING-LRN',
            'grade_level' => '10',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/students/{$student->id}", [
                'parent_guardian_number' => '09171234567',
            ])
            ->assertOk()
            ->assertJsonPath('data.parent_guardian_number', '09171234567');

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'parent_guardian_number' => '09171234567',
        ]);
    }
}
