<?php

namespace App\Console\Commands;

use App\Models\Generation;
use App\Services\ApplyGenerationSnapshot;
use App\Services\RetryUnconfirmedSubmission;
use App\Services\PixelforgeClient;
use Illuminate\Console\Command;

class ReconcileGenerations extends Command
{
    protected $signature = 'pixelforge:reconcile';
    protected $description = 'Poll pending Pixelforge generations in case webhook delivery was missed';

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationSnapshot $apply, RetryUnconfirmedSubmission $retryUnconfirmed): int
    {
        Generation::query()->whereIn('status', ['queued', 'processing'])->oldest()->limit(10)->get()->each(function (Generation $generation) use ($pixelforge, $apply) {
            try {
                if ($generation->provider_id) {
                    $snapshot = $pixelforge->generation($generation->provider_id);
                } else {
                    $retryUnconfirmed->retry($generation, $pixelforge, $apply);
                    return;
                }
                $apply->apply($snapshot);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        return self::SUCCESS;
    }
}
