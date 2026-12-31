<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logistics_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('logistics_return_id')->nullable()->constrained('returns')->cascadeOnDelete();
            $table->string('tracking_number', 191)->nullable();
            $table->string('type', 64);
            $table->string('rule', 64)->nullable();
            $table->string('priority', 16)->default('MEDIUM');
            $table->string('status', 16)->default('open');
            $table->string('title', 191)->nullable();
            $table->text('description')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('detected_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'priority'], 'logistics_alerts_user_status_index');
            $table->index(['shipment_id', 'type']);
            $table->index(['logistics_return_id', 'type'], 'logistics_alerts_return_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logistics_alerts');
    }
};
