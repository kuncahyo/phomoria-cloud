<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_accounts', function (Blueprint $table) {
            // Preserve existing rows while allowing independent credentials per environment.
            $table->index(
                ['user_id', 'provider', 'environment'],
                'payment_accounts_user_provider_environment_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->dropIndex('payment_accounts_user_provider_environment_index');
        });
    }
};
