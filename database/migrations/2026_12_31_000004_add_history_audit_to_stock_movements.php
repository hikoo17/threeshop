<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('transaction_no', 40)->nullable()->unique()->after('id');
            $table->string('status', 20)->default('recorded')->after('transaction_category');
            $table->timestamp('cancelled_at')->nullable()->after('status');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable()->after('cancelled_by');
            $table->timestamp('corrected_at')->nullable()->after('cancel_reason');
            $table->foreignId('corrected_by')->nullable()->after('corrected_at')->constrained('users')->nullOnDelete();
            $table->text('correction_reason')->nullable()->after('corrected_by');
        });

        DB::table('stock_movements')
            ->whereNull('transaction_no')
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('stock_movements')
                        ->where('id', $row->id)
                        ->update(['transaction_no' => 'STK-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT)]);
                }
            });

        Schema::create('stock_movement_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $table->string('file_path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movement_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->json('changes')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movement_audits');
        Schema::dropIfExists('stock_movement_attachments');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropConstrainedForeignId('corrected_by');
            $table->dropUnique(['transaction_no']);
            $table->dropColumn(['transaction_no', 'status', 'cancelled_at', 'cancel_reason', 'corrected_at', 'correction_reason']);
        });
    }
};
