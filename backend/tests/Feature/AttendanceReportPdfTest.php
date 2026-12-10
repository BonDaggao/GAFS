<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\GateEntry;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceReportPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_download_a_filtered_attendance_pdf(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'Test Student']);
        $section = Section::create(['name' => 'Grade 11 - STEM A', 'grade_level' => '11']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $session = ClassSession::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
            'session_date' => '2026-11-12',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'session_qr_token' => Str::uuid()->toString(),
            'expires_at' => '2026-11-12 09:00:00',
        ]);
        AttendanceRecord::create([
            'student_id' => $student->id,
            'class_session_id' => $session->id,
            'status' => 'present',
        ]);
        foreach ([
            ['morning', 'in', '08:00:00'],
            ['morning', 'out', '11:00:00'],
            ['afternoon', 'in', '13:00:00'],
            ['afternoon', 'out', '16:00:00'],
        ] as [$period, $scanType, $time]) {
            GateEntry::create([
                'student_id' => $student->id,
                'scan_date' => '2026-11-12',
                'scanned_at' => "2026-11-12 {$time}",
                'qr_token_used' => 'test-token',
                'period' => $period,
                'scan_type' => $scanType,
                'scan_number' => $scanType === 'in' ? 1 : 3,
            ]);
        }

        $response = $this->actingAs($teacher, 'sanctum')
            ->get('/api/teacher/reports/attendance/pdf?from=2026-11-12&to=2026-11-12&student=Test&subject=Mathematics');

        $response
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=attendance-report.pdf');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_teacher_can_download_pdf_without_a_student_search_filter(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'All Report Student']);
        $section = Section::create(['name' => 'Grade 11 - STEM A', 'grade_level' => '11']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $session = ClassSession::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
            'session_date' => '2026-11-12',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'session_qr_token' => Str::uuid()->toString(),
            'expires_at' => '2026-11-12 09:00:00',
        ]);
        AttendanceRecord::create([
            'student_id' => $student->id,
            'class_session_id' => $session->id,
            'status' => 'present',
        ]);

        $response = $this->actingAs($teacher, 'sanctum')
            ->get('/api/teacher/reports/attendance/pdf?from=2026-11-12&to=2026-11-12');

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }
}
