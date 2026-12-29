<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();

            $table->string('external_item_id', 64);
            $table->string('external_model_id', 64)->default('0');
            $table->string('item_name', 255);
            $table->string('model_name', 191)->nullable();
            $table->string('sku', 191)->nullable();
            $table->json('variation')->nullable();
            $table->text('image_url')->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('original_price', 18, 2)->default(0);
            $table->decimal('unit_price', 18, 2)->default(0);
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id']);
            $table->index(['shop_id', 'external_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
