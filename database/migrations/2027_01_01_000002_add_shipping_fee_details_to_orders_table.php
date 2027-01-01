<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('actual_shipping_fee', 18, 2)->nullable()->after('shipping_fee');
            $table->boolean('actual_shipping_fee_confirmed')->nullable()->after('actual_shipping_fee');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['actual_shipping_fee', 'actual_shipping_fee_confirmed']);
        });
    }
};
