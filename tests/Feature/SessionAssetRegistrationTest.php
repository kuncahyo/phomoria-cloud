<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\PhotoSession;
use App\Models\PhotoSessionAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SessionAssetRegistrationTest extends TestCase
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

    private function createSession(User $user, string $uuid, string $clientSessionId): PhotoSession
    {
        $device = Device::create([
            'user_id' => $user->id,
            'device_uuid' => $uuid,
            'computer_name' => 'TEST-PC',
            'windows_user' => 'operator',
            'operating_system' => 'Windows 11',
            'java_version' => '21',
            'app_version' => 'test',
            'status' => 'ACTIVE',
        ]);

        return PhotoSession::create([
            'user_id' => $user->id,
            'device_id' => $device->id,
            'client_session_id' => $clientSessionId,
            'session_code' => 'test-' . substr($clientSessionId, 0, 8),
            'frame_name' => 'Test Frame',
            'photo_count' => 1,
            'status' => 'UPLOADING',
            'expired_at' => now()->addDays(30),
        ]);
    }

    private function payload(string $uuid, string $clientSessionId, array $overrides = []): array
    {
        return array_merge([
            'device_uuid' => $uuid,
            'client_session_id' => $clientSessionId,
            'asset_key' => 'gif',
            'asset_type' => 'gif',
            'filename' => 'animation.gif',
            'sort_order' => 9000,
            'size' => 4096,
        ], $overrides);
    }

    public function test_registers_incremental_asset_and_retries_idempotently(): void
    {
        $user = $this->createUser('asset-owner@example.test');
        $uuid = '123e4567-e89b-12d3-a456-426614174000';
        $clientSessionId = '123e4567-e89b-12d3-a456-426614174010';
        $session = $this->createSession($user, $uuid, $clientSessionId);
        Sanctum::actingAs($user);

        $this->postJson('/api/session/asset/register', $this->payload($uuid, $clientSessionId))
            ->assertOk()
            ->assertJson(['success' => true, 'already_uploaded' => false]);

        $this->assertDatabaseHas('photo_session_assets', [
            'photo_session_id' => $session->id,
            'asset_key' => 'gif',
            'asset_type' => 'gif',
            'filename' => 'animation.gif',
            'expected_size' => 4096,
            'status' => 'PENDING',
        ]);

        $this->postJson('/api/session/asset/register', $this->payload($uuid, $clientSessionId))
            ->assertOk()
            ->assertJson(['success' => true, 'already_uploaded' => false]);

        $this->assertSame(
            1,
            PhotoSessionAsset::where('photo_session_id', $session->id)
                ->where('asset_key', 'gif')->count()
        );
    }

    public function test_registration_does_not_reset_uploaded_asset_and_rejects_conflicting_metadata(): void
    {
        $user = $this->createUser('asset-retry@example.test');
        $uuid = '123e4567-e89b-12d3-a456-426614174001';
        $clientSessionId = '123e4567-e89b-12d3-a456-426614174011';
        $session = $this->createSession($user, $uuid, $clientSessionId);
        PhotoSessionAsset::create([
            'photo_session_id' => $session->id,
            'asset_key' => 'gif',
            'asset_type' => 'gif',
            'filename' => 'animation.gif',
            'sort_order' => 9000,
            'expected_size' => 4096,
            'file_size' => 4096,
            'status' => 'UPLOADED',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/session/asset/register', $this->payload($uuid, $clientSessionId))
            ->assertOk()
            ->assertJson(['success' => true, 'already_uploaded' => true]);

        $this->postJson('/api/session/asset/register', $this->payload(
            $uuid,
            $clientSessionId,
            ['filename' => 'different.gif']
        ))->assertStatus(409);

        $this->assertDatabaseHas('photo_session_assets', [
            'photo_session_id' => $session->id,
            'asset_key' => 'gif',
            'filename' => 'animation.gif',
            'status' => 'UPLOADED',
        ]);
    }

    public function test_registration_cannot_access_another_accounts_session(): void
    {
        $owner = $this->createUser('session-owner@example.test');
        $other = $this->createUser('other-user@example.test');
        $uuid = '123e4567-e89b-12d3-a456-426614174002';
        $clientSessionId = '123e4567-e89b-12d3-a456-426614174012';
        $this->createSession($owner, $uuid, $clientSessionId);
        Sanctum::actingAs($other);

        $this->postJson('/api/session/asset/register', $this->payload($uuid, $clientSessionId))
            ->assertNotFound();
    }

    public function test_registration_rejects_a_filename_that_contains_a_path(): void
    {
        $user = $this->createUser('asset-path@example.test');
        $uuid = '123e4567-e89b-12d3-a456-426614174003';
        $clientSessionId = '123e4567-e89b-12d3-a456-426614174013';
        $this->createSession($user, $uuid, $clientSessionId);
        Sanctum::actingAs($user);

        $this->postJson('/api/session/asset/register', $this->payload(
            $uuid,
            $clientSessionId,
            ['filename' => '../animation.gif']
        ))->assertStatus(422);
    }
}
