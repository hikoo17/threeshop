<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('abbreviation', 20)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('product_category_id')->nullable()->after('category_id')->constrained('categories')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->after('product_category_id')->constrained('units')->nullOnDelete();
        });

        Schema::table('master_products', function (Blueprint $table) {
            $table->foreignId('product_category_id')->nullable()->after('category_id')->constrained('categories')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->after('product_category_id')->constrained('units')->nullOnDelete();
        });

        $now = now();
        $categories = [
            'Radiator Hose',
            'L-Shaped Hose',
            'Straight Hose / Long Length',
            'Turbo',
            'Bypass',
            'Blower',
            'Fuel Tank',
            'Vacuum',
            'Oil Cooler',
        ];

        DB::table('categories')->insertOrIgnore(array_map(fn (string $name) => [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $categories));

        $units = [
            ['name' => 'Piece', 'abbreviation' => 'pcs'],
            ['name' => 'Set', 'abbreviation' => 'set'],
            ['name' => 'Meter', 'abbreviation' => 'm'],
            ['name' => 'Roll', 'abbreviation' => 'roll'],
            ['name' => 'Length', 'abbreviation' => 'length'],
        ];

        DB::table('units')->insertOrIgnore(array_map(fn (array $unit) => [
            'name' => $unit['name'],
            'abbreviation' => $unit['abbreviation'],
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $units));
    }

    public function down(): void
    {
        Schema::table('master_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_category_id');
            $table->dropConstrainedForeignId('unit_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_category_id');
            $table->dropConstrainedForeignId('unit_id');
        });

        Schema::dropIfExists('units');
        Schema::dropIfExists('categories');
    }
};
