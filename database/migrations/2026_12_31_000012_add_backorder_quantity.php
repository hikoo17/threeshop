<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->unsignedInteger('backorder_qty')->default(0)->after('stock_available');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('backorder_qty')->default(0)->after('stock_available');
        });

        DB::statement('UPDATE product_variations SET backorder_qty = ABS(stock_available), stock_available = 0 WHERE stock_available < 0');
        DB::statement('UPDATE products SET backorder_qty = ABS(stock_available), stock_available = 0 WHERE stock_available < 0');

        Schema::table('product_variations', function (Blueprint $table) {
            $table->unsignedInteger('stock_available')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('stock_available')->default(0)->change();
        });
    }

    public function down(): void
    {
        DB::statement('UPDATE product_variations SET stock_available = stock_available - backorder_qty WHERE backorder_qty > 0');

        Schema::table('product_variations', function (Blueprint $table) {
            $table->dropColumn('backorder_qty');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('backorder_qty');
        });

        Schema::table('product_variations', function (Blueprint $table) {
            $table->integer('stock_available')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->integer('stock_available')->default(0)->change();
        });
    }
};
