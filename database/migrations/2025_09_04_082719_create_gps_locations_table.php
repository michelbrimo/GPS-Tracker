<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('gps_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained();
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 10, 8);
            $table->decimal('speed', 8, 2)->nullable();
            $table->decimal('altitude', 8, 2)->nullable();
            $table->integer('heading')->nullable();
            $table->timestamp('timestamp');
            $table->timestamps();
            
            $table->index(['device_id', 'timestamp']);
            $table->index(['latitude', 'longitude']); // Regular composite index instead of spatial


        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gps_locations');
    }
};
