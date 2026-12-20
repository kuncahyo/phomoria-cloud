<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('photo_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('paper_cost_per_print')->default(1000);
            $table->string('status', 20)->default('printed')->index();
            $table->timestamp('printed_at')->nullable()->index();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'device_id', 'printed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_records');
    }
};
