<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();

            // Model "0" dipakai untuk produk tanpa variasi (stok tingkat produk).
            $table->string('external_model_id', 64)->default('0');
            $table->string('name', 255)->nullable();
            $table->string('sku', 191)->nullable();
            $table->decimal('price', 18, 2)->default(0);
            $table->decimal('original_price', 18, 2)->default(0);
            $table->unsignedInteger('stock_available')->default(0);
            $table->unsignedInteger('stock_reserved')->default(0);
            $table->string('status', 32)->nullable();
            $table->text('image_url')->nullable();
            $table->json('options')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'external_model_id'], 'product_variations_product_model_unique');
            $table->index(['shop_id', 'stock_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variations');
    }
};
