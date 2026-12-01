<?php

namespace App\Services;

use App\Models\Generation;
use Illuminate\Support\Facades\DB;

class ApplyGenerationSnapshot
{
    public function apply(array $snapshot): ?Generation
    {
        $clientId = data_get($snapshot, 'metadata.client_generation_id');
        $generation = Generation::query()
            ->when($clientId, fn ($query) => $query->where('client_id', $clientId))
            ->when(! $clientId, fn ($query) => $query->where('provider_id', data_get($snapshot, 'id')))
            ->first();
        if (! $generation) return null;

        return DB::transaction(function () use ($generation, $snapshot) {
            $locked = Generation::query()->lockForUpdate()->find($generation->id);
            if (! $locked) return null;
            $incoming = data_get($snapshot, 'status');
            $locked->provider_id ??= data_get($snapshot, 'id');
            $locked->provider_created_at ??= data_get($snapshot, 'created_at');

            if (in_array($locked->status, ['succeeded', 'failed'], true)) {
                $locked->save();
                return $locked;
            }

            if ($incoming === 'processing') {
                $locked->status = 'processing';
                $locked->started_at ??= data_get($snapshot, 'started_at');
            } elseif ($incoming === 'succeeded') {
                $usage = data_get($snapshot, 'usage', []);
                $rates = data_get($snapshot, 'rates', []);
                $cost = GenerationCost::actual($usage, $rates);
                $locked->status = 'succeeded';
                $locked->usage = $usage;
                $locked->rates = $rates;
                $locked->image_url = data_get($snapshot, 'image_url');
                $locked->image_url_expires_at = data_get($snapshot, 'image_url_expires_at');
                $locked->provider_cost_usd = GenerationCost::dollars($cost['provider_nano']);
                $locked->charged_usd = GenerationCost::dollars($cost['charge_nano']);
                $locked->completed_at = data_get($snapshot, 'completed_at') ?? now();
                $locked->started_at ??= data_get($snapshot, 'started_at');
            } elseif ($incoming === 'failed') {
                $locked->status = 'failed';
                $locked->error = data_get($snapshot, 'error');
                $locked->provider_cost_usd = '0.000000000';
                $locked->charged_usd = '0.000000000';
                $locked->completed_at = data_get($snapshot, 'completed_at') ?? now();
            }
            $locked->save();
            return $locked;
        });
    }
}
