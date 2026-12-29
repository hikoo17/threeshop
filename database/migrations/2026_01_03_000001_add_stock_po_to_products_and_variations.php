<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Stok pre-order (PO) yang diatur manual dari halaman produk.
            $table->unsignedInteger('stock_po')->default(0);
        });

        Schema::table('product_variations', function (Blueprint $table) {
            $table->unsignedInteger('stock_po')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->dropColumn('stock_po');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('stock_po');
        });
    }
};
