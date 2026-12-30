<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_channels', function (Blueprint $table) {
            $table->index('product_id', 'product_channels_product_id_idx');
        });

        Schema::table('product_channels', function (Blueprint $table) {
            $table->dropUnique('product_channels_product_id_channel_code_unique');
            $table->unique(['product_id', 'shop_id']);
        });
    }

    public function down(): void
    {
        Schema::table('product_channels', function (Blueprint $table) {
            $table->dropUnique('product_channels_product_id_shop_id_unique');
            $table->unique(['product_id', 'channel_code']);
        });
    }
};
