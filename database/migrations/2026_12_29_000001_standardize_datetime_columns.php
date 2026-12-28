<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    /**
     * Convert application date/time columns from TIMESTAMP to DATETIME.
     *
     * All application datetimes are stored as UTC. The migration pins the
     * MySQL session to UTC so converting TIMESTAMP values preserves the
     * represented instant instead of applying the server's local timezone.
     */
    private const COLUMNS = [
        'users' => [
            'email_verified_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'password_reset_tokens' => [
            'created_at' => true,
        ],
        'failed_jobs' => [
            'failed_at' => false,
        ],
        'personal_access_tokens' => [
            'last_used_at' => true,
            'expires_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'devices' => [
            'last_online' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'photo_sessions' => [
            'expired_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'photos' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'frames' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'frame_placements' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'device_frames' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'payment_accounts' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'payment_transactions' => [
            'expires_at' => true,
            'paid_at' => true,
            'cancelled_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'payment_transaction_events' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'payment_webhook_logs' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'payment_fulfillments' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'photo_session_assets' => [
            'created_at' => true,
            'updated_at' => true,
        ],
        'voucher_codes' => [
            'expires_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'voucher_redemptions' => [
            'expires_at' => false,
            'completed_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
        'print_records' => [
            'printed_at' => true,
            'created_at' => true,
            'updated_at' => true,
        ],
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->withUtcSession(function (): void {
            foreach (self::COLUMNS as $table => $columns) {
                foreach ($columns as $column => $nullable) {
                    $nullability = $nullable ? 'NULL' : 'NOT NULL';
                    $default = $table === 'failed_jobs' && $column === 'failed_at'
                        ? ' DEFAULT CURRENT_TIMESTAMP'
                        : '';

                    DB::statement(
                        "ALTER TABLE `{$table}` MODIFY `{$column}` DATETIME {$nullability}{$default}"
                    );
                }
            }
        });
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->withUtcSession(function (): void {
            foreach (self::COLUMNS as $table => $columns) {
                foreach ($columns as $column => $nullable) {
                    $nullability = $nullable ? 'NULL' : 'NOT NULL';
                    $default = $table === 'failed_jobs' && $column === 'failed_at'
                        ? ' DEFAULT CURRENT_TIMESTAMP'
                        : '';

                    DB::statement(
                        "ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP {$nullability}{$default}"
                    );
                }
            }
        });
    }

    private function withUtcSession(Closure $callback): void
    {
        $connection = DB::connection();
        $previousTimezone = $connection->selectOne('SELECT @@session.time_zone AS timezone')->timezone;

        $connection->statement("SET time_zone = '+00:00'");

        try {
            $callback();
        } finally {
            $quotedTimezone = $connection->getPdo()->quote($previousTimezone);
            $connection->statement("SET time_zone = {$quotedTimezone}");
        }
    }
};
