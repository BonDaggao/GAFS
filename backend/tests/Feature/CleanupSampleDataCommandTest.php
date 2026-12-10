<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CleanupSampleDataCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_removes_sample_records_but_preserves_admin_and_non_sample_records(): void
    {
        $this->seed(TestDataSeeder::class);

        $sampleAdmin = User::where('role', 'admin')->firstOrFail();
        $sampleStudent = Student::firstOrFail();
        $sampleAssignment = TeachingAssignment::firstOrFail();
        $sampleSection = Section::findOrFail($sampleAssignment->section_id);
        $sampleSubject = Subject::findOrFail($sampleAssignment->subject_id);

        $otherTeacherUser = User::factory()->create(['role' => 'teacher']);
        $otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id]);
        $otherStudentUser = User::factory()->create(['role' => 'student']);
        $otherStudent = Student::create([
            'user_id' => $otherStudentUser->id,
            'student_number' => 'NON-SAMPLE-001',
            'grade_level' => $sampleSection->grade_level,
            'section_id' => $sampleSection->id,
            'parent_email' => 'non-sample@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $otherAssignment = TeachingAssignment::create([
            'teacher_id' => $otherTeacher->id,
            'subject_id' => $sampleSubject->id,
            'section_id' => $sampleSection->id,
        ]);

        $this->artisan('gafs:cleanup-sample-data')
            ->expectsOutputToContain('Dry run only. No records were changed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('students', ['id' => $sampleStudent->id]);

        $this->artisan('gafs:cleanup-sample-data', [
            '--apply' => true,
            '--confirm' => 'DELETE-SAMPLE-DATA',
        ])->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $sampleAdmin->id, 'role' => 'admin']);
        $this->assertDatabaseMissing('students', ['id' => $sampleStudent->id]);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id]);
        $this->assertDatabaseHas('teaching_assignments', ['id' => $otherAssignment->id]);
        $this->assertDatabaseHas('sections', ['id' => $sampleSection->id]);
        $this->assertDatabaseHas('subjects', ['id' => $sampleSubject->id]);
    }
}
