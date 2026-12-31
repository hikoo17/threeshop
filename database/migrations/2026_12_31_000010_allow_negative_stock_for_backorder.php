<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->integer('stock_available')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->integer('stock_available')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->unsignedInteger('stock_available')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('stock_available')->default(0)->change();
        });
    }
};
