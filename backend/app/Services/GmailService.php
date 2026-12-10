<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\GateEntry;
use App\Models\Student;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class GmailService
{
    public function send(
        string $recipientEmail,
        string $subject,
        string $body,
        ?Mailable $mailable = null,
        ?Student $student = null,
        ?GateEntry $gateEntry = null,
    ): EmailLog
    {
        $attributes = [
            'recipient_email' => $recipientEmail,
            'subject' => $subject,
            'body' => $body,
            'status' => 'pending',
        ];

        if ($student) {
            $student->loadMissing(['user', 'parents.user']);
            $attributes += [
                'student_id' => $student->id,
                'student_name' => $student->user?->name ?? 'Unknown student',
                'student_number' => $student->student_number,
                'parent_names' => $student->parents
                    ->map(fn ($parent) => $parent->user?->name)
                    ->filter()
                    ->unique()
                    ->implode(', ') ?: null,
            ];
        }

        if ($gateEntry) {
            $attributes['gate_entry_id'] = $gateEntry->id;
        }

        $log = $gateEntry
            ? EmailLog::firstOrCreate(['gate_entry_id' => $gateEntry->id], $attributes)
            : EmailLog::create($attributes);

        if ($log->status === 'sent') {
            return $log;
        }

        $log->update([
            'status' => 'pending',
            'failure_reason' => null,
        ]);

        try {
            if ($mailable) {
                Mail::to($recipientEmail)->send($mailable);
            } else {
                Mail::raw($body, function ($message) use ($recipientEmail, $subject) {
                    $message->to($recipientEmail)->subject($subject);
                });
            }

            $log->update([
                'status' => 'sent',
                'sent_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'failure_reason' => Str::limit($exception->getMessage(), 1000, ''),
            ]);

            throw $exception;
        }

        return $log;
    }
}
