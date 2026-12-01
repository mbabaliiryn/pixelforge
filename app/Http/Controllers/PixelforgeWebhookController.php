<?php

namespace App\Http\Controllers;

use App\Models\PixelforgeWebhookEvent;
use App\Services\ApplyGenerationSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, ApplyGenerationSnapshot $apply): Response
    {
        $raw = $request->getContent();
        $parts = [];
        foreach (explode(',', (string) $request->header('Pixelforge-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }
        $timestamp = filter_var($parts['t'] ?? null, FILTER_VALIDATE_INT);
        $secret = config('services.pixelforge.webhook_secret');
        abort_unless($secret && $timestamp && abs(time() - $timestamp) <= 300, 400, 'Invalid webhook signature.');
        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $secret);
        abort_unless(isset($parts['v1']) && hash_equals($expected, $parts['v1']), 400, 'Invalid webhook signature.');

        $event = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(($event['object'] ?? null) === 'event' && is_string($event['id'] ?? null), 400);
        $generation = data_get($event, 'data.object');
        DB::transaction(function () use ($event, $generation, $apply) {
            $inserted = PixelforgeWebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'event_type' => $event['type'] ?? 'unknown',
                'provider_generation_id' => data_get($generation, 'id'),
                'payload' => json_encode($event, JSON_THROW_ON_ERROR),
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted && str_starts_with((string) ($event['type'] ?? ''), 'generation.')) {
                $apply->apply($generation ?? []);
            }
        });
        return response()->noContent();
    }
}
