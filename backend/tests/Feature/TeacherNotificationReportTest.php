<?php

namespace Tests\Feature;

use App\Jobs\SendGateArrivalEmail;
use App\Jobs\SendGateArrivalSms;
use App\Mail\GateArrivalNotification;
use App\Models\EmailLog;
use App\Models\GateEntry;
use App\Models\ParentModel;
use App\Models\Section;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\GmailService;
use App\Services\SemaphoreSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeacherNotificationReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_sees_parent_contacts_and_both_qr_notification_channels_for_assigned_students_only(): void
    {
        [$teacherUser, $teacher] = $this->createTeacher('teacher@example.com');
        [, $otherTeacher] = $this->createTeacher('other-teacher@example.com');
        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $otherSection = Section::create(['name' => 'Grade 9 - Sampaguita', 'grade_level' => '9']);
        $subject = Subject::create(['name' => 'Science']);

        $student = $this->createStudent('Student One', 'STUDENT-001', $section, '09171234567');
        $otherStudent = $this->createStudent('Other Student', 'STUDENT-002', $otherSection, '09981234567');
        $this->enrollStudent($teacher, $student, $subject, $section);
        $this->enrollStudent($otherTeacher, $otherStudent, $subject, $otherSection);

        $parentUser = User::factory()->create(['role' => 'parent', 'name' => 'Parent One']);
        $parent = ParentModel::create([
            'user_id' => $parentUser->id,
            'email' => 'parent@example.com',
        ]);
        $parent->students()->attach($student->id);

        $entry = $this->createGateEntry($student);
        $otherEntry = $this->createGateEntry($otherStudent);
        EmailLog::create([
            'gate_entry_id' => $entry->id,
            'student_id' => $student->id,
            'student_name' => 'Student One',
            'student_number' => 'STUDENT-001',
            'parent_names' => 'Parent One',
            'recipient_email' => 'parent@example.com',
            'subject' => 'Student Arrived at School',
            'body' => 'Student One arrived.',
            'status' => 'sent',
        ]);
        SmsLog::create([
            'gate_entry_id' => $entry->id,
            'student_id' => $student->id,
            'student_name' => 'Student One',
            'student_number' => 'STUDENT-001',
            'parent_names' => 'Parent One',
            'parent_email' => 'parent@example.com',
            'recipient_number' => '639171234567',
            'message' => 'Student One arrived.',
            'status' => 'failed',
        ]);
        SmsLog::create([
            'gate_entry_id' => $otherEntry->id,
            'student_id' => $otherStudent->id,
            'student_name' => 'Other Student',
            'student_number' => 'STUDENT-002',
            'recipient_number' => '639981234567',
            'message' => 'Other Student arrived.',
            'status' => 'sent',
        ]);

        $this->actingAs($teacherUser, 'sanctum')
            ->getJson('/api/teacher/reports/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonCount(1, 'gate_scans')
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('students.0.name', 'Student One')
            ->assertJsonPath('gate_scans.0.student_name', 'Student One')
            ->assertJsonPath('gate_scans.0.scan_type', 'in')
            ->assertJsonPath('students.0.parents.0.name', 'Parent One')
            ->assertJsonPath('students.0.parent_guardian_number', '09171234567')
            ->assertJsonFragment([
                'student_name' => 'Student One',
                'parent_names' => 'Parent One',
                'status' => 'sent',
                'scan_date' => now()->toDateString(),
            ])
            ->assertJsonMissing(['student_name' => 'Other Student']);
    }

    public function test_teacher_sees_assigned_students_gate_scans_without_notification_logs(): void
    {
        [$teacherUser, $teacher] = $this->createTeacher('teacher@example.com');
        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $subject = Subject::create(['name' => 'Science']);
        $student = $this->createStudent('Student One', 'STUDENT-001', $section, '09171234567');
        $this->enrollStudent($teacher, $student, $subject, $section);
        $this->createGateEntry($student);

        $this->actingAs($teacherUser, 'sanctum')
            ->getJson('/api/teacher/reports/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'gate_scans')
            ->assertJsonCount(0, 'notifications')
            ->assertJsonPath('gate_scans.0.student_name', 'Student One');
    }

    public function test_gate_arrival_jobs_log_email_and_sms_once_with_student_parent_details(): void
    {
        Mail::fake();
        config([
            'services.semaphore.enabled' => true,
            'services.semaphore.key' => 'test-api-key',
        ]);
        Http::fake([
            'https://api.semaphore.co/api/v4/messages' => Http::response([
                ['message_id' => 123, 'status' => 'Pending'],
            ]),
        ]);

        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $student = $this->createStudent('Student One', 'STUDENT-001', $section, '09171234567');
        $entry = $this->createGateEntry($student);
        $parentUser = User::factory()->create(['role' => 'parent', 'name' => 'Parent One']);
        $parent = ParentModel::create([
            'user_id' => $parentUser->id,
            'email' => 'parent@example.com',
        ]);
        $parent->students()->attach($student->id);

        $emailJob = new SendGateArrivalEmail($student, $entry);
        $emailJob->handle(app(GmailService::class));
        $emailJob->handle(app(GmailService::class));

        $smsJob = new SendGateArrivalSms($student, $entry);
        $smsJob->handle(app(SemaphoreSmsService::class));
        $smsJob->handle(app(SemaphoreSmsService::class));

        $this->assertDatabaseHas('email_logs', [
            'gate_entry_id' => $entry->id,
            'student_id' => $student->id,
            'student_name' => 'Student One',
            'parent_names' => 'Parent One',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('sms_logs', [
            'gate_entry_id' => $entry->id,
            'student_id' => $student->id,
            'student_name' => 'Student One',
            'parent_names' => 'Parent One',
            'recipient_number' => '09171234567',
            'provider_message_id' => '123',
            'status' => 'sent',
        ]);
        $this->assertStringStartsWith(
            'GAFSAWATCH: Student One arrived at school.',
            SmsLog::where('gate_entry_id', $entry->id)->value('message'),
        );

        $this->assertSame(1, EmailLog::where('gate_entry_id', $entry->id)->count());
        $this->assertSame(1, SmsLog::where('gate_entry_id', $entry->id)->count());
        Mail::assertSentTimes(GateArrivalNotification::class, 1);
        Http::assertSentCount(1);
    }

    public function test_queued_gate_arrival_sms_does_not_send_when_disabled(): void
    {
        config([
            'services.semaphore.enabled' => false,
            'services.semaphore.key' => 'test-api-key',
        ]);
        Http::fake();

        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $student = $this->createStudent('Student One', 'STUDENT-001', $section, '09171234567');
        $entry = $this->createGateEntry($student);

        (new SendGateArrivalSms($student, $entry))->handle(app(SemaphoreSmsService::class));

        Http::assertNothingSent();
        $this->assertDatabaseMissing('sms_logs', ['gate_entry_id' => $entry->id]);
    }

    private function createTeacher(string $email): array
    {
        $user = User::factory()->create(['role' => 'teacher', 'email' => $email]);
        $teacher = Teacher::create(['user_id' => $user->id]);

        return [$user, $teacher];
    }

    private function createStudent(string $name, string $studentNumber, Section $section, string $guardianNumber): Student
    {
        $user = User::factory()->create(['role' => 'student', 'name' => $name]);

        return Student::create([
            'user_id' => $user->id,
            'student_number' => $studentNumber,
            'grade_level' => $section->grade_level,
            'section_id' => $section->id,
            'parent_email' => "parent-{$studentNumber}@example.com",
            'parent_guardian_number' => $guardianNumber,
            'qr_token' => Str::uuid()->toString(),
        ]);
    }

    private function enrollStudent(Teacher $teacher, Student $student, Subject $subject, Section $section): void
    {
        $assignment = TeachingAssignment::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'teaching_assignment_id' => $assignment->id,
            'enrollment_type' => 'regular',
        ]);
    }

    private function createGateEntry(Student $student): GateEntry
    {
        return GateEntry::create([
            'student_id' => $student->id,
            'scan_date' => now()->toDateString(),
            'scanned_at' => now(),
            'qr_token_used' => 'token-'.$student->id,
            'period' => 'morning',
            'scan_type' => 'in',
            'scan_number' => 1,
        ]);
    }
}
