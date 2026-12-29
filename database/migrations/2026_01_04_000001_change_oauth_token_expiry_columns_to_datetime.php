<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TikTok Shop dapat mengembalikan refresh_token_expire_in di luar rentang
        // MySQL TIMESTAMP (maks. 2038-01-19). DATETIME menampung tanggal jauh.
        Schema::table('oauth_tokens', function (Blueprint $table) {
            $table->dateTime('access_token_expires_at')->nullable()->change();
            $table->dateTime('refresh_token_expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_tokens', function (Blueprint $table) {
            $table->timestamp('access_token_expires_at')->nullable()->change();
            $table->timestamp('refresh_token_expires_at')->nullable()->change();
        });
    }
};
