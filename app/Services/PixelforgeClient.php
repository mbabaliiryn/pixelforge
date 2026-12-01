<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PixelforgeClient
{
    private function request()
    {
        $key = config('services.pixelforge.api_key');
        if (! $key) {
            throw new RuntimeException('Pixelforge API credentials are not configured.');
        }
        return Http::baseUrl(rtrim(config('services.pixelforge.base_url'), '/'))
            ->acceptJson()->withToken($key)->timeout(12)->connectTimeout(5);
    }

    public function pricing(): array
    {
        $response = Http::baseUrl(rtrim(config('services.pixelforge.base_url'), '/'))
            ->acceptJson()->timeout(8)->get('/pricing')->throw();
        return $response->json();
    }

    public function create(array $payload, string $idempotencyKey): Response
    {
        return $this->request()->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $payload);
    }

    public function generation(string $providerId): array
    {
        return $this->request()->get('/generations/'.rawurlencode($providerId))->throw()->json();
    }
}
