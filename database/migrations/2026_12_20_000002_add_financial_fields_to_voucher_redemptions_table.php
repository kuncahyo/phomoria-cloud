<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_redemptions', function (Blueprint $table) {
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('voucher_type', 20)->default('active');
        });

        // Preserve the original voucher classification for existing redemptions.
        DB::table('voucher_redemptions')
            ->join('voucher_codes', 'voucher_codes.id', '=', 'voucher_redemptions.voucher_code_id')
            ->where('voucher_codes.status', 'secret')
            ->update(['voucher_redemptions.voucher_type' => 'secret']);
    }

    public function down(): void
    {
        Schema::table('voucher_redemptions', function (Blueprint $table) {
            $table->dropColumn(['amount', 'voucher_type']);
        });
    }
};
