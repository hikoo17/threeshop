<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('marketplace_connection_id')->nullable()->constrained('marketplace_connections')->nullOnDelete();

            $table->string('type', 64);
            $table->string('status', 16)->default('info');
            $table->string('message', 500);
            $table->json('context')->nullable();
            $table->string('request_id', 191)->nullable();
            $table->string('error_code', 100)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['shop_id', 'created_at']);
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
    }
};
