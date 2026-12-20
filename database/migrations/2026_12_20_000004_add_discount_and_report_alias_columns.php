<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_codes', function (Blueprint $table) {
            $table->unsignedTinyInteger('discount_percent')->default(0)->after('status');
        });

        Schema::table('voucher_redemptions', function (Blueprint $table) {
            $table->unsignedTinyInteger('discount_percent')->default(0)->after('voucher_type');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->string('report_alias', 100)->nullable()->after('computer_name');
        });

        // Existing secret vouchers are always free.
        \\Illuminate\\Support\\Facades\\DB::table('voucher_codes')
            ->where('status', 'secret')
            ->update(['discount_percent' => 100]);

    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('report_alias');
        });

        Schema::table('voucher_redemptions', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });

        Schema::table('voucher_codes', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
    }
};
