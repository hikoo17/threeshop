<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->decimal('cost_price', 18, 2)->default(0)->after('price');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variation_id')->constrained('product_variations')->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 18, 2)->nullable();
            $table->decimal('unit_price', 18, 2)->nullable();
            $table->decimal('total_amount', 18, 2)->nullable();
            $table->string('reference_no', 191)->nullable();
            $table->string('channel', 40)->nullable();
            $table->string('note', 500)->nullable();
            $table->date('occurred_at')->nullable();
            $table->timestamps();

            $table->index(['variation_id', 'type']);
            $table->index(['shop_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        Schema::table('product_variations', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
