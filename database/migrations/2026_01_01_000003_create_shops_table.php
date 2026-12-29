<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_connection_id')
                ->constrained('marketplace_connections')
                ->cascadeOnDelete();

            $table->string('external_shop_id', 191);
            $table->string('name', 191);
            $table->string('code', 191)->nullable();
            $table->string('region', 16)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('seller_type', 40)->nullable();
            $table->text('shop_cipher')->nullable();
            $table->string('status', 32)->default('connected');
            $table->boolean('is_mock')->default(false);
            $table->timestamp('authorization_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_shop_id'], 'shops_marketplace_external_unique');
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'marketplace_id']);
            $table->index(['marketplace_connection_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shops');
    }
};
