<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id')->unique();
            $table->string('provider_id')->nullable()->unique();
            $table->string('idempotency_key', 255)->unique();
            $table->text('prompt');
            $table->string('size', 20);
            $table->string('quality', 12);
            $table->json('reference_images')->nullable();
            $table->string('status', 16)->default('queued')->index();
            $table->unsignedTinyInteger('submission_retries')->default(0);
            $table->string('image_url', 2048)->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->json('usage')->nullable();
            $table->json('rates')->nullable();
            $table->json('error')->nullable();
            $table->decimal('estimated_provider_cost_usd', 18, 9);
            $table->decimal('estimated_charge_usd', 18, 9);
            $table->decimal('provider_cost_usd', 18, 9)->nullable();
            $table->decimal('charged_usd', 18, 9)->nullable();
            $table->timestamp('provider_created_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'completed_at']);
        });

        Schema::create('pixelforge_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('event_type', 80);
            $table->string('provider_generation_id')->nullable()->index();
            $table->json('payload');
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pixelforge_webhook_events');
        Schema::dropIfExists('generations');
        Schema::dropIfExists('users');
    }
};
