<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SemaphoreSmsService
{
    public function send(string $recipientNumber, string $message): string
    {
        $apiKey = config('services.semaphore.key');

        if (! $apiKey) {
            throw new RuntimeException('Semaphore SMS API key is not configured.');
        }

        $number = preg_replace('/\D+/', '', $recipientNumber) ?? '';
        $number = preg_replace('/^0(?=9\d{9}$)/', '63', $number) ?? $number;

        if (! $number) {
            throw new RuntimeException('The parent/guardian phone number is invalid.');
        }

        $payload = [
            'apikey' => $apiKey,
            'number' => $number,
            'message' => $message,
        ];

        if (config('services.semaphore.sender_name')) {
            $payload['sendername'] = config('services.semaphore.sender_name');
        }

        $response = Http::asForm()
            ->timeout(10)
            ->post('https://api.semaphore.co/api/v4/messages', $payload)
            ->throw();

        $messages = $response->json();

        if (! is_array($messages) || ! isset($messages[0]['message_id'])) {
            throw new RuntimeException('Semaphore did not accept the SMS request.');
        }

        return (string) $messages[0]['message_id'];
    }
}
