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
            $table->boolean('is_po')->default(false)->after('stock_po');
            $table->unsignedSmallInteger('po_days')->nullable()->after('is_po');
            $table->string('po_note')->nullable()->after('po_days');
        });

        DB::table('product_variations')
            ->join('products', 'products.id', '=', 'product_variations.product_id')
            ->where('products.is_po', true)
            ->update([
                'product_variations.is_po' => true,
                'product_variations.po_days' => DB::raw('products.po_days'),
                'product_variations.po_note' => DB::raw('products.po_note'),
            ]);
    }

    public function down(): void
    {
        Schema::table('product_variations', function (Blueprint $table) {
            $table->dropColumn(['is_po', 'po_days', 'po_note']);
        });
    }
};
