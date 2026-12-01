<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $email): User
    {
        return User::create([
            'name' => $email,
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
    }

    public function test_existing_accounts_default_to_midtrans(): void
    {
        $user = $this->createUser('midtrans@example.test');
        Sanctum::actingAs($user);

        $this->getJson('/api/account/payment-provider')
            ->assertOk()
            ->assertJsonPath('data.provider', 'midtrans');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'payment_provider' => 'midtrans',
        ]);
    }

    public function test_account_can_switch_to_doku_only_when_active_doku_account_exists(): void
    {
        $user = $this->createUser('doku@example.test');
        Sanctum::actingAs($user);

        $this->putJson('/api/account/payment-provider', ['provider' => 'doku'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        PaymentAccount::create([
            'user_id' => $user->id,
            'provider' => 'doku',
            'name' => 'DOKU Merchant',
            'environment' => 'sandbox',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'is_active' => true,
            'currency' => 'IDR',
        ]);

        $this->putJson('/api/account/payment-provider', ['provider' => 'doku'])
            ->assertOk()
            ->assertJsonPath('data.provider', 'doku');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'payment_provider' => 'doku',
        ]);
    }

    public function test_account_can_switch_back_to_midtrans_without_doku_configuration(): void
    {
        $user = $this->createUser('switch-back@example.test');
        $user->payment_provider = 'doku';
        $user->save();

        Sanctum::actingAs($user);

        $this->putJson('/api/account/payment-provider', ['provider' => 'midtrans'])
            ->assertOk()
            ->assertJsonPath('data.provider', 'midtrans');
    }


    public function test_doku_payment_api_rejects_requests_when_account_provider_is_midtrans(): void
    {
        $user = $this->createUser('midtrans-payment@example.test');
        Sanctum::actingAs($user);

        $this->postJson('/api/payments', [
            'device_uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'client_session_id' => '123e4567-e89b-12d3-a456-426614174001',
        ])->assertStatus(409)
            ->assertJsonPath('success', false);
    }


    public function test_doku_account_cannot_reserve_a_photo_session_without_paid_transaction(): void
    {
        $user = $this->createUser('doku-session@example.test');
        $user->payment_provider = 'doku';
        $user->save();

        $device = Device::create([
            'user_id' => $user->id,
            'device_uuid' => '123e4567-e89b-12d3-a456-426614174010',
            'computer_name' => 'DOKU-DEVICE',
            'windows_user' => 'operator',
            'operating_system' => 'Windows 11',
            'java_version' => '21',
            'app_version' => 'test',
            'status' => 'ACTIVE',
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/session/reserve', [
            'device_uuid' => $device->device_uuid,
            'client_session_id' => '123e4567-e89b-12d3-a456-426614174011',
            'frame_name' => 'Test Frame',
            'assets' => [[
                'asset_key' => 'result',
                'asset_type' => 'result',
                'filename' => 'result.png',
                'size' => 1024,
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertDatabaseCount('photo_sessions', 0);
    }

    public function test_unknown_payment_provider_is_rejected(): void
    {
        $user = $this->createUser('invalid@example.test');
        Sanctum::actingAs($user);

        $this->putJson('/api/account/payment-provider', ['provider' => 'unknown'])
            ->assertUnprocessable();
    }
}
