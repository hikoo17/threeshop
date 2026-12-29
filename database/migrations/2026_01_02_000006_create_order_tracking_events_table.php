<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();

            $table->string('logistics_status', 96)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('event_time')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'event_time']);
            $table->index(['shop_id', 'logistics_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tracking_events');
    }
};
