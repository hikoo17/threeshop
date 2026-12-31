<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->string('return_id', 191)->nullable();
            $table->string('external_order_id', 191);
            $table->string('tracking_number', 191)->nullable();
            $table->string('carrier', 191)->nullable();
            $table->string('status_raw', 64)->nullable();
            $table->string('status_normalized', 32)->default('unknown');
            $table->string('status_label', 96)->nullable();
            $table->boolean('is_physical')->nullable();
            $table->string('source', 32)->default('order_status');
            $table->boolean('is_returned')->default(false);
            $table->string('last_location_name', 191)->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'return_id'], 'returns_marketplace_return_unique');
            $table->index(['user_id', 'status_normalized'], 'returns_user_status_index');
            $table->index('order_id');
            $table->index('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
