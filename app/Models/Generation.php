<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Generation extends Model
{
    protected $fillable = [
        'user_id', 'client_id', 'provider_id', 'idempotency_key', 'prompt', 'size', 'quality',
        'reference_images', 'status', 'submission_retries', 'image_url', 'image_url_expires_at', 'usage', 'rates', 'error',
        'estimated_provider_cost_usd', 'estimated_charge_usd', 'provider_cost_usd', 'charged_usd',
        'provider_created_at', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array', 'usage' => 'array', 'rates' => 'array', 'error' => 'array',
            'image_url_expires_at' => 'immutable_datetime', 'provider_created_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'estimated_provider_cost_usd' => 'decimal:9', 'estimated_charge_usd' => 'decimal:9',
            'provider_cost_usd' => 'decimal:9', 'charged_usd' => 'decimal:9',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
