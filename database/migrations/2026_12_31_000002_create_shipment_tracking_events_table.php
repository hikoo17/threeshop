<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('status_raw', 64)->nullable();
            $table->string('status_normalized', 32)->default('unknown');
            $table->text('description')->nullable();
            $table->string('location_name', 191)->nullable();
            $table->timestamp('event_time')->nullable();
            $table->string('event_hash', 64);
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['shipment_id', 'event_hash'], 'shipment_tracking_events_unique');
            $table->index(['shipment_id', 'event_time']);
            $table->index('status_normalized');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_tracking_events');
    }
};
