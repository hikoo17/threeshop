<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logistics_return_id')->constrained('returns')->cascadeOnDelete();
            $table->string('status_raw', 64)->nullable();
            $table->string('status_normalized', 32)->default('unknown');
            $table->text('description')->nullable();
            $table->string('location_name', 191)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_source', 24)->nullable();
            $table->timestamp('event_time')->nullable();
            $table->string('event_hash', 64);
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['logistics_return_id', 'event_hash'], 'return_tracking_events_unique');
            $table->index(['logistics_return_id', 'event_time'], 'return_tracking_events_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_tracking_events');
    }
};
