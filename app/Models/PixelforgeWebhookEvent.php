<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PixelforgeWebhookEvent extends Model
{
    protected $fillable = ['event_id', 'event_type', 'provider_generation_id', 'payload', 'received_at'];
    protected function casts(): array { return ['payload' => 'array', 'received_at' => 'immutable_datetime']; }
}
