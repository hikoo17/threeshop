<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_po')->default(false)->after('stock_po');
            $table->unsignedSmallInteger('po_days')->nullable()->after('is_po');
            $table->string('po_note')->nullable()->after('po_days');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_po', 'po_days', 'po_note']);
        });
    }
};
