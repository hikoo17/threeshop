<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('shipment_tracking_event_id')->nullable();
            $table->string('name', 191);
            $table->string('query', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('source', 24)->default('geocoded');
            $table->string('display_name', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('shipment_id');
            $table->index('query');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_locations');
    }
};
