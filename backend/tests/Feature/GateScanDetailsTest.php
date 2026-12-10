<?php

namespace Tests\Feature;

use App\Jobs\SendGateArrivalSms;
use App\Models\GateEntry;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class GateScanDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_scan_migration_can_resume_after_columns_were_added(): void
    {
        Schema::table('gate_entries', function (Blueprint $table) {
            $table->dropUnique('gate_entries_period_scan_unique');
            $table->dropIndex('gate_entries_student_id_scan_date_period_index');
            $table->unique(['student_id', 'scan_date'], 'gate_entries_student_id_scan_date_unique');
        });

        $migration = require database_path('migrations/2026_10_28_000000_add_period_scans_to_gate_entries.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('gate_entries', 'period'));
        $this->assertTrue(Schema::hasColumn('gate_entries', 'scan_type'));
        $this->assertTrue(Schema::hasColumn('gate_entries', 'scan_number'));
        $this->assertTrue(Schema::hasIndex('gate_entries', 'gate_entries_period_scan_unique'));
        $this->assertTrue(Schema::hasIndex('gate_entries', 'gate_entries_student_id_scan_date_period_index'));
        $this->assertFalse(Schema::hasIndex('gate_entries', 'gate_entries_student_id_scan_date_unique'));
    }

    public function test_gate_scan_returns_student_section_date_and_original_time_in(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 08:15:00', 'Asia/Manila'));
        config(['app.gate_scanner_key' => 'test-gate-key']);

        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'Test Student']);
        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '10',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $student->forceFill([
            'daily_qr_token' => 'daily-test-token',
            'daily_qr_date' => now()->toDateString(),
        ])->save();
        GateEntry::create([
            'student_id' => $student->id,
            'scan_date' => now()->toDateString(),
            'scanned_at' => Carbon::parse('2026-10-29 07:55:00', 'Asia/Manila'),
            'qr_token_used' => 'daily-test-token',
            'period' => 'morning',
            'scan_type' => 'in',
            'scan_number' => 1,
        ]);
        GateEntry::create([
            'student_id' => $student->id,
            'scan_date' => now()->toDateString(),
            'scanned_at' => Carbon::parse('2026-10-29 13:10:00', 'Asia/Manila'),
            'qr_token_used' => 'daily-test-token',
            'period' => 'afternoon',
            'scan_type' => 'in',
            'scan_number' => 1,
        ]);

        $this->postJson('/api/gate/scan', ['token' => 'daily-test-token'], [
            'X-Gate-Key' => 'test-gate-key',
        ])
            ->assertCreated()
            ->assertJsonPath('data.student_name', 'Test Student')
            ->assertJsonPath('data.student_number', '123456789012')
            ->assertJsonPath('data.section', 'Grade 10 - Malunggay')
            ->assertJsonPath('data.date', '2026-10-29')
            ->assertJsonPath('data.morning_time_in', '2026-10-29T07:55:00+08:00')
            ->assertJsonPath('data.afternoon_time_in', '2026-10-29T13:10:00+08:00');
    }

    public function test_first_morning_scan_queues_a_parent_sms_once(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 08:15:00', 'Asia/Manila'));
        config(['app.gate_scanner_key' => 'test-gate-key']);
        config(['services.semaphore.enabled' => true]);
        Queue::fake();

        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'Test Student']);
        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '10',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'parent_guardian_number' => '+639171234567',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $student->forceFill([
            'daily_qr_token' => 'daily-test-token',
            'daily_qr_date' => now()->toDateString(),
        ])->save();

        $this->postJson('/api/gate/scan', ['token' => 'daily-test-token'], [
            'X-Gate-Key' => 'test-gate-key',
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'checked_in');

        $this->postJson('/api/gate/scan', ['token' => 'daily-test-token'], [
            'X-Gate-Key' => 'test-gate-key',
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'duplicate_scan');

        Queue::assertPushed(SendGateArrivalSms::class, 1);
        Queue::assertPushed(SendGateArrivalSms::class, fn (SendGateArrivalSms $job): bool => $job->student->is($student));
    }

    public function test_first_morning_scan_does_not_queue_sms_when_disabled(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 08:15:00', 'Asia/Manila'));
        config(['app.gate_scanner_key' => 'test-gate-key']);
        config(['services.semaphore.enabled' => false]);
        Queue::fake();

        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'Test Student']);
        $section = Section::create(['name' => 'Grade 10 - Malunggay', 'grade_level' => '10']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '10',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'parent_guardian_number' => '+639171234567',
            'qr_token' => Str::uuid()->toString(),
        ]);
        $student->forceFill([
            'daily_qr_token' => 'daily-test-token',
            'daily_qr_date' => now()->toDateString(),
        ])->save();

        $this->postJson('/api/gate/scan', ['token' => 'daily-test-token'], [
            'X-Gate-Key' => 'test-gate-key',
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'checked_in');

        Queue::assertNotPushed(SendGateArrivalSms::class);
    }
}
