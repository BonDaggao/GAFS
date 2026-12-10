<?php

namespace App\Jobs;

use App\Models\GateEntry;
use App\Models\SmsLog;
use App\Models\Student;
use App\Services\SemaphoreSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class SendGateArrivalSms implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Student $student,
        public GateEntry $entry,
    ) {}

    public function handle(SemaphoreSmsService $smsService): void
    {
        if (! config('services.semaphore.enabled')) {
            return;
        }

        $recipient = trim((string) $this->student->parent_guardian_number);

        if ($recipient === '') {
            return;
        }

        $this->student->loadMissing(['user', 'parents.user']);

        $message = sprintf(
            <<<'MESSAGE'
GAFSAWATCH: %s arrived at school.

Dear Parent/Guardian,

Student No.: %s

Date: %s
Time: %s

For more details, please visit %s.

Thank you,
Gamu Agri-Fishery School - A-Watch System
MESSAGE,
            $this->student->user?->name ?? 'Your child',
            $this->student->student_number,
            $this->entry->scan_date->format('F j, Y'),
            $this->entry->scanned_at->copy()->timezone('Asia/Manila')->format('h:i A'),
            config('app.frontend_url'),
        );

        $log = SmsLog::firstOrCreate(
            ['gate_entry_id' => $this->entry->id],
            [
                'student_id' => $this->student->id,
                'student_name' => $this->student->user?->name ?? 'Unknown student',
                'student_number' => $this->student->student_number,
                'parent_names' => $this->student->parents
                    ->map(fn ($parent) => $parent->user?->name)
                    ->filter()
                    ->unique()
                    ->implode(', ') ?: null,
                'parent_email' => $this->student->parent_email,
                'recipient_number' => $recipient,
                'message' => $message,
            ],
        );

        if ($log->status === 'sent') {
            return;
        }

        $log->update([
            'status' => 'pending',
            'failure_reason' => null,
        ]);

        try {
            $providerMessageId = $smsService->send($log->recipient_number, $log->message);

            $log->update([
                'status' => 'sent',
                'provider_message_id' => $providerMessageId,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'failure_reason' => Str::limit($exception->getMessage(), 1000, ''),
            ]);

            throw $exception;
        }
    }
}
