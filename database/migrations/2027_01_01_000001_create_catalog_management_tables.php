<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('internal_code', 32);
            $table->string('name', 255);
            $table->longText('description')->nullable();
            $table->string('category_id', 64)->nullable();
            $table->string('sku', 191)->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('price', 18, 2)->default(0);
            $table->decimal('original_price', 18, 2)->default(0);
            $table->string('status', 16)->default('active');
            $table->text('image_url')->nullable();
            $table->json('images')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('gtin_code', 64)->nullable();
            $table->decimal('weight', 10, 2)->nullable();
            $table->unsignedInteger('package_length')->nullable();
            $table->unsignedInteger('package_width')->nullable();
            $table->unsignedInteger('package_height')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'internal_code']);
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'sku']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('master_product_id')->nullable()->after('user_id')->constrained('master_products')->nullOnDelete();
            $table->string('sync_status', 16)->default('not_connected')->after('status');
            $table->text('sync_error')->nullable()->after('sync_status');
            $table->json('pending_fields')->nullable()->after('sync_error');
            $table->string('last_sync_direction', 16)->nullable()->after('pending_fields');
            $table->json('last_sync_fields')->nullable()->after('last_sync_direction');
        });

        Schema::table('product_channels', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable()->after('published_at');
            $table->string('last_sync_direction', 16)->nullable()->after('last_synced_at');
            $table->json('last_sync_fields')->nullable()->after('last_sync_direction');
            $table->json('metadata')->nullable()->after('last_sync_fields');
        });

        Schema::create('catalog_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('master_product_id')->nullable()->constrained('master_products')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->foreignId('marketplace_id')->nullable()->constrained('marketplaces')->nullOnDelete();
            $table->string('direction', 16);
            $table->string('action', 32);
            $table->string('status', 16)->default('pending');
            $table->json('fields')->nullable();
            $table->string('message', 500)->nullable();
            $table->text('error')->nullable();
            $table->json('response')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['product_id', 'created_at']);
            $table->index(['status']);
        });

        Schema::create('catalog_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('master_product_id')->nullable()->constrained('master_products')->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->string('field', 32);
            $table->text('local_value')->nullable();
            $table->text('remote_value')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        $this->backfillMasterProducts();
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_conflicts');
        Schema::dropIfExists('catalog_sync_logs');

        Schema::table('product_channels', function (Blueprint $table) {
            $table->dropColumn(['last_synced_at', 'last_sync_direction', 'last_sync_fields', 'metadata']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('master_product_id');
            $table->dropColumn(['sync_status', 'sync_error', 'pending_fields', 'last_sync_direction', 'last_sync_fields']);
        });

        Schema::dropIfExists('master_products');
    }

    /**
     * Setiap produk yang sudah ada menjadi listing dari satu master product
     * (satu master per produk, tanpa menggabungkan produk berdasarkan nama).
     */
    private function backfillMasterProducts(): void
    {
        DB::table('products')
            ->orderBy('id')
            ->chunkById(200, function ($products): void {
                foreach ($products as $product) {
                    $now = now();
                    $isConnected = preg_match('/^\d+$/', (string) $product->external_item_id) === 1;

                    $masterId = DB::table('master_products')->insertGetId([
                        'user_id' => $product->user_id,
                        'internal_code' => 'PRD-'.str_pad((string) $product->id, 4, '0', STR_PAD_LEFT),
                        'name' => $product->name,
                        'description' => $product->description,
                        'category_id' => $product->category_id,
                        'sku' => $product->sku,
                        'currency' => $product->currency,
                        'price' => $product->price,
                        'original_price' => $product->original_price,
                        'status' => $product->status,
                        'image_url' => $product->image_url,
                        'images' => $product->images,
                        'video_url' => $product->video_url,
                        'gtin_code' => $product->gtin_code,
                        'weight' => $product->weight,
                        'package_length' => $product->package_length,
                        'package_width' => $product->package_width,
                        'package_height' => $product->package_height,
                        'metadata' => $product->metadata,
                        'created_at' => $product->created_at ?? $now,
                        'updated_at' => $product->updated_at ?? $now,
                    ]);

                    DB::table('products')->where('id', $product->id)->update([
                        'master_product_id' => $masterId,
                        'sync_status' => $isConnected ? 'synced' : 'not_connected',
                        'last_sync_direction' => $isConnected ? 'import' : null,
                    ]);
                }
            });
    }
};
