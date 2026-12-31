<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->string('external_order_id', 191);
            $table->string('tracking_number', 191)->nullable();
            $table->string('carrier', 191)->nullable();
            $table->string('status_raw', 64)->nullable();
            $table->string('status_normalized', 32)->default('unknown');
            $table->string('status_label', 96)->nullable();
            $table->string('marker_color', 16)->default('gray');
            $table->string('last_location_name', 191)->nullable();
            $table->unsignedBigInteger('last_location_id')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('ship_by_date')->nullable();
            $table->boolean('is_return')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status_normalized'], 'shipments_user_status_index');
            $table->index('marketplace_id');
            $table->index('shop_id');
            $table->index('tracking_number');
            $table->index('last_event_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
