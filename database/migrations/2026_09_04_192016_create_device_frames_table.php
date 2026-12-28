<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_frames', function (Blueprint $table) {

            $table->id();

            $table->foreignId('device_id')
                ->constrained('devices')
                ->cascadeOnDelete();

            $table->foreignId('frame_id')
                ->constrained('frames')
                ->cascadeOnDelete();

            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique([
                'device_id',
                'frame_id'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_frames');
    }
};