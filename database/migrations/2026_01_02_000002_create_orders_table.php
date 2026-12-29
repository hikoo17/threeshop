<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();

            $table->string('external_order_id', 64);
            $table->string('status', 32);
            $table->string('status_group', 32);
            $table->string('buyer_username', 191)->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->decimal('shipping_fee', 18, 2)->nullable();
            $table->string('payment_method', 64)->nullable();
            $table->string('shipping_carrier', 96)->nullable();
            $table->string('tracking_number', 128)->nullable();
            $table->string('package_number', 96)->nullable();
            $table->string('fulfillment_status', 64)->nullable();
            $table->string('logistics_status', 96)->nullable();

            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('items_quantity')->default(0);

            $table->json('recipient')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamp('order_created_at')->nullable();
            $table->timestamp('order_updated_at')->nullable();
            $table->timestamp('pay_time')->nullable();
            $table->timestamp('ship_by_date')->nullable();
            $table->timestamp('pickup_done_time')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'external_order_id'], 'orders_shop_external_unique');
            $table->index(['user_id', 'order_created_at']);
            $table->index(['user_id', 'status']);
            $table->index(['shop_id', 'order_created_at']);
            $table->index(['shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
