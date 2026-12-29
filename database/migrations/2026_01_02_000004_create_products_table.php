<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();

            $table->string('external_item_id', 64);
            $table->string('name', 255);
            $table->longText('description')->nullable();
            $table->string('category_id', 64)->nullable();
            $table->string('sku', 191)->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('price', 18, 2)->default(0);
            $table->decimal('original_price', 18, 2)->default(0);
            $table->unsignedInteger('stock_available')->default(0);
            $table->unsignedInteger('stock_reserved')->default(0);
            $table->boolean('has_model')->default(false);
            $table->string('status', 16)->default('inactive');
            $table->string('raw_status', 32)->nullable();
            $table->text('image_url')->nullable();
            $table->unsignedInteger('variations_count')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('item_created_at')->nullable();
            $table->timestamp('item_updated_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'external_item_id'], 'products_shop_external_unique');
            $table->index(['user_id', 'status']);
            $table->index(['shop_id', 'status']);
            $table->index(['name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
