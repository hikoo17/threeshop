<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->timestamp('orders_synced_at')->nullable()->after('last_synced_at');
            $table->timestamp('products_synced_at')->nullable()->after('orders_synced_at');
            $table->timestamp('tracking_synced_at')->nullable()->after('products_synced_at');
            $table->string('last_sync_status', 16)->nullable()->after('tracking_synced_at');
            $table->text('last_sync_error')->nullable()->after('last_sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn([
                'orders_synced_at',
                'products_synced_at',
                'tracking_synced_at',
                'last_sync_status',
                'last_sync_error',
            ]);
        });
    }
};
