<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_tracking_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('running');
            $table->unsignedInteger('shipments_checked')->default(0);
            $table->unsignedInteger('shipments_updated')->default(0);
            $table->unsignedInteger('events_added')->default(0);
            $table->unsignedInteger('returns_checked')->default(0);
            $table->unsignedInteger('alerts_created')->default(0);
            $table->string('error_code', 96)->nullable();
            $table->text('message')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_tracking_sync_logs');
    }
};
