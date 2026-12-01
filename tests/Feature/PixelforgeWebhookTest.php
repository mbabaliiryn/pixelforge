<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\PixelforgeWebhookEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_webhook_is_deduplicated_and_terminal_status_cannot_regress(): void
    {
        config(['services.pixelforge.webhook_secret' => 'whsec_test_secret']);
        $user = User::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('long-test-password')]);
        $generation = $user->generations()->create([
            'client_id' => 'a7fa7d40-35a8-4ec7-aad7-670859d243a1',
            'idempotency_key' => 'b8fb8e51-46b9-4fd8-bbe8-781960e354b2',
            'prompt' => 'A quiet blue landscape', 'size' => '1024x1024', 'quality' => 'low',
            'reference_images' => [], 'status' => 'queued',
            'estimated_provider_cost_usd' => '0.000020000', 'estimated_charge_usd' => '0.000025000',
        ]);
        $snapshot = [
            'id' => 'gen_test_01', 'object' => 'generation', 'status' => 'succeeded',
            'metadata' => ['client_generation_id' => $generation->client_id],
            'usage' => ['input_text_tokens' => 1, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'total_tokens' => 1],
            'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_test_01.png',
            'image_url_expires_at' => now()->addDay()->toIso8601String(), 'completed_at' => now()->toIso8601String(),
        ];
        $this->sendEvent('evt_test_duplicate', 'generation.succeeded', $snapshot);
        $this->sendEvent('evt_test_duplicate', 'generation.succeeded', $snapshot);

        $stale = [...$snapshot, 'status' => 'processing', 'usage' => null];
        $this->sendEvent('evt_test_stale_processing', 'generation.processing', $stale);

        $this->assertSame(2, PixelforgeWebhookEvent::count());
        $this->assertSame('succeeded', $generation->fresh()->status);
        $this->assertSame('0.000005000', $generation->fresh()->provider_cost_usd);
        $this->assertSame('0.000006250', $generation->fresh()->charged_usd);
    }

    private function sendEvent(string $eventId, string $eventType, array $snapshot): void
    {
        $event = ['id' => $eventId, 'object' => 'event', 'type' => $eventType, 'created_at' => now()->toIso8601String(), 'data' => ['object' => $snapshot]];
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$raw, 'whsec_test_secret');
        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'HTTP_PIXELFORGE_EVENT_ID' => $eventId,
            'HTTP_PIXELFORGE_EVENT_TYPE' => $eventType,
        ], $raw)->assertNoContent();
    }
}
