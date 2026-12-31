<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('transaction_category', 50)->default('purchase')->after('source');
            $table->unsignedInteger('stock_before')->default(0)->after('quantity');
            $table->unsignedInteger('stock_after')->default(0)->after('stock_before');
            $table->string('supplier_name', 191)->nullable()->after('channel');
            $table->string('purchase_order_no', 191)->nullable()->after('supplier_name');
            $table->json('metadata')->nullable()->after('note');
            $table->string('idempotency_key', 80)->nullable()->after('metadata');
            $table->string('attachment_path', 255)->nullable()->after('idempotency_key');
            $table->unique(['user_id', 'idempotency_key'], 'stock_movements_idempotency_unique');
            $table->index(['transaction_category', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique('stock_movements_idempotency_unique');
            $table->dropIndex(['transaction_category', 'occurred_at']);
            $table->dropColumn([
                'transaction_category',
                'stock_before',
                'stock_after',
                'supplier_name',
                'purchase_order_no',
                'metadata',
                'idempotency_key',
                'attachment_path',
            ]);
        });
    }
};
