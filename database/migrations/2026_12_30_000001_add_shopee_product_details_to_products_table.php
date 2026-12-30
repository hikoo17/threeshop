<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('video_url', 500)->nullable()->after('images');
            $table->string('gtin_code', 64)->nullable()->after('description');
            $table->decimal('weight', 10, 2)->nullable()->after('gtin_code');
            $table->unsignedInteger('package_length')->nullable()->after('weight');
            $table->unsignedInteger('package_width')->nullable()->after('package_length');
            $table->unsignedInteger('package_height')->nullable()->after('package_width');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'video_url',
                'gtin_code',
                'weight',
                'package_length',
                'package_width',
                'package_height',
            ]);
        });
    }
};
