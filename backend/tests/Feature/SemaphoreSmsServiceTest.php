<?php

namespace Tests\Feature;

use App\Services\SemaphoreSmsService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SemaphoreSmsServiceTest extends TestCase
{
    public function test_it_sends_sms_through_semaphore(): void
    {
        config([
            'services.semaphore.key' => 'test-api-key',
            'services.semaphore.sender_name' => 'GAFSAWatch',
        ]);
        Http::fake([
            'https://api.semaphore.co/api/v4/messages' => Http::response([
                ['message_id' => 123, 'status' => 'Pending'],
            ]),
        ]);

        app(SemaphoreSmsService::class)->send(
            '+63 917 123 4567',
            'GAFS A-Watch: Student arrived at school.',
        );

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.semaphore.co/api/v4/messages'
            && $request->data()['number'] === '639171234567'
            && $request->data()['message'] === 'GAFS A-Watch: Student arrived at school.'
            && $request->data()['sendername'] === 'GAFSAWatch');
    }

    public function test_it_converts_a_local_philippine_mobile_number_to_international_format(): void
    {
        config(['services.semaphore.key' => 'test-api-key']);
        Http::fake([
            'https://api.semaphore.co/api/v4/messages' => Http::response([
                ['message_id' => 123, 'status' => 'Pending'],
            ]),
        ]);

        app(SemaphoreSmsService::class)->send('0956 359 5640', 'Test message');

        Http::assertSent(fn (Request $request): bool => $request->data()['number'] === '639563595640');
    }

    public function test_it_requires_an_api_key(): void
    {
        config(['services.semaphore.key' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Semaphore SMS API key is not configured.');

        app(SemaphoreSmsService::class)->send('639171234567', 'Test message');
    }

    public function test_it_throws_when_semaphore_rejects_the_request(): void
    {
        config(['services.semaphore.key' => 'test-api-key']);
        Http::fake([
            'https://api.semaphore.co/api/v4/messages' => Http::response(['error' => 'invalid number'], 422),
        ]);

        $this->expectException(RequestException::class);

        app(SemaphoreSmsService::class)->send('639171234567', 'Test message');
    }
}
