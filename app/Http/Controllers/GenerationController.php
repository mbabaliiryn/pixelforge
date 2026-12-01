<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\ApplyGenerationSnapshot;
use App\Services\GenerationCost;
use App\Services\PixelforgeClient;
use App\Services\RetryUnconfirmedSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GenerationController extends Controller
{
    public function index(Request $request, PixelforgeClient $pixelforge): InertiaResponse
    {
        $pricing = cache()->remember('pixelforge-pricing', now()->addMinutes(10), fn () => $pixelforge->pricing());
        return Inertia::render('Generate', [
            'generations' => $request->user()->generations()->latest()->limit(30)->get(),
            'pricing' => $pricing,
        ]);
    }

    public function store(Request $request, PixelforgeClient $pixelforge, ApplyGenerationSnapshot $apply): RedirectResponse
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https', 'max:2048'],
        ]);
        $data['reference_images'] ??= [];
        $pricing = cache()->remember('pixelforge-pricing', now()->addMinutes(10), fn () => $pixelforge->pricing());
        $estimate = GenerationCost::estimate($data['prompt'], count($data['reference_images']), $data['quality'], $data['size'], $pricing);
        $clientId = (string) Str::uuid();
        $key = (string) Str::uuid();
        $generation = $request->user()->generations()->create([
            'client_id' => $clientId,
            'idempotency_key' => $key,
            'prompt' => $data['prompt'],
            'size' => $data['size'],
            'quality' => $data['quality'],
            'reference_images' => $data['reference_images'],
            'status' => 'queued',
            'estimated_provider_cost_usd' => GenerationCost::dollars($estimate['provider_nano']),
            'estimated_charge_usd' => GenerationCost::dollars($estimate['charge_nano']),
        ]);

        try {
            $response = $pixelforge->create([
                'prompt' => $data['prompt'], 'size' => $data['size'], 'quality' => $data['quality'],
                'reference_images' => $data['reference_images'],
                'metadata' => ['client_generation_id' => $clientId],
            ], $key);
            if (! $response->successful()) {
                $body = $response->json('error', []);
                $generation->forceFill([
                    'status' => 'failed', 'error' => ['code' => $body['code'] ?? 'provider_error', 'message' => $body['message'] ?? 'Pixelforge rejected this request.'],
                    'provider_cost_usd' => '0.000000000', 'charged_usd' => '0.000000000', 'completed_at' => now(),
                ])->save();
                $retryAfter = max(0, (int) $response->header('Retry-After', 0));
                $retryHint = in_array($response->status(), [429, 503], true) ? ' Retry after '.($retryAfter ?: 2).' seconds.' : '';
                return back()->withErrors(['prompt' => ($body['message'] ?? 'Pixelforge rejected this request.').$retryHint]);
            }
            $apply->apply($response->json());
        } catch (\Throwable $exception) {
            report($exception);
            // Leave accepted/uncertain requests in history; a retry with the same idempotency key is safe.
            return back()->with('warning', 'The provider response was interrupted. This request is saved and will reconcile by webhook; do not submit it again yet.');
        }

        return back()->with('success', 'Generation submitted. The estimate is a maximum; final charges update when it completes.');
    }

    public function refresh(Request $request, Generation $generation, PixelforgeClient $pixelforge, ApplyGenerationSnapshot $apply, RetryUnconfirmedSubmission $retryUnconfirmed)
    {
        abort_unless($generation->user_id === $request->user()->id, 404);
        if (! in_array($generation->status, ['succeeded', 'failed'], true)) {
            try {
                if ($generation->provider_id) {
                    $apply->apply($pixelforge->generation($generation->provider_id));
                } else {
                    $retryUnconfirmed->retry($generation, $pixelforge, $apply);
                }
            } catch (\Throwable $exception) { report($exception); }
        }
        return response()->json($generation->fresh());
    }
}
