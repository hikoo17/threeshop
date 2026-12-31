<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('stock_movements')
            ->where('type', 'out')
            ->where('transaction_category', 'purchase')
            ->update(['transaction_category' => 'sale_manual']);
    }

    public function down(): void
    {
        DB::table('stock_movements')
            ->where('type', 'out')
            ->where('transaction_category', 'sale_manual')
            ->update(['transaction_category' => 'purchase']);
    }
};
