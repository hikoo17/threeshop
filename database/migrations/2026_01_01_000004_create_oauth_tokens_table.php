<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_connection_id')
                ->unique()
                ->constrained('marketplace_connections')
                ->cascadeOnDelete();

            // Nilai terenkripsi (Laravel encrypted cast) — gunakan longText.
            $table->longText('access_token');
            $table->longText('refresh_token');
            $table->string('token_type', 32)->nullable();
            $table->json('scopes')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->timestamp('refresh_token_expires_at')->nullable();
            $table->timestamp('last_refreshed_at')->nullable();
            $table->timestamps();

            $table->index('access_token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_tokens');
    }
};
