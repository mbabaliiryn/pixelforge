<?php

namespace App\Services;

use App\Models\Generation;
use Illuminate\Support\Facades\DB;

class RetryUnconfirmedSubmission
{
    public function retry(Generation $generation, PixelforgeClient $pixelforge, ApplyGenerationSnapshot $apply): void
    {
        $mayRetry = DB::transaction(function () use ($generation) {
            $locked = Generation::query()->lockForUpdate()->find($generation->id);
            if (! $locked || $locked->provider_id || in_array($locked->status, ['succeeded', 'failed'], true) || $locked->submission_retries >= 2) {
                return false;
            }
            $locked->increment('submission_retries');
            return true;
        });
        if (! $mayRetry) return;

        $response = $pixelforge->create([
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images ?? [],
            'metadata' => ['client_generation_id' => $generation->client_id],
        ], $generation->idempotency_key);
        if ($response->successful()) $apply->apply($response->json());
    }
}
