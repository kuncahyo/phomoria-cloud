<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\PhotoSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IncrementalSessionUploadTest extends TestCase
{
    use RefreshDatabase;

    private function createUserAndDevice(): array
    {
        $user = User::create([
            'name' => 'Upload Test',
            'email' => 'upload@example.test',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $device = Device::create([
            'user_id' => $user->id,
            'device_uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'computer_name' => 'TEST-PC',
            'windows_user' => 'tester',
            'operating_system' => 'Windows',
            'java_version' => '21',
            'app_version' => 'test',
            'status' => 'ACTIVE',
        ]);

        return [$user, $device];
    }

    public function test_incremental_reservation_accepts_missing_frame_name_and_finalize_waits_for_all_assets(): void
    {
        Storage::fake('public');
        [$user, $device] = $this->createUserAndDevice();
        $clientSessionId = '123e4567-e89b-12d3-a456-426614174001';

        $this->actingAs($user)->postJson('/api/session/reserve', [
            'device_uuid' => $device->device_uuid,
            'client_session_id' => $clientSessionId,
            'assets' => [
                [
                    'asset_key' => 'result',
                    'asset_type' => 'result',
                    'filename' => 'result.png',
                    'sort_order' => 0,
                ],
                [
                    'asset_key' => 'photo1',
                    'asset_type' => 'photo',
                    'filename' => 'photo1.jpg',
                    'sort_order' => 1,
                ],
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('photo_sessions', [
            'client_session_id' => $clientSessionId,
            'frame_name' => 'Unknown Frame',
            'status' => 'UPLOADING',
        ]);

        $finalizePayload = [
            'device_uuid' => $device->device_uuid,
            'client_session_id' => $clientSessionId,
        ];

        $this->actingAs($user)->postJson('/api/session/finalize', $finalizePayload)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonCount(2, 'pending_assets');

        $this->actingAs($user)->post('/api/session/asset', [
            'device_uuid' => $device->device_uuid,
            'client_session_id' => $clientSessionId,
            'asset_key' => 'result',
            'file' => UploadedFile::fake()->image('result.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($user)->post('/api/session/asset', [
            'device_uuid' => $device->device_uuid,
            'client_session_id' => $clientSessionId,
            'asset_key' => 'photo1',
            'file' => UploadedFile::fake()->image('photo1.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($user)->postJson('/api/session/finalize', $finalizePayload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['session' => ['id', 'session_code', 'gallery_url']]);

        // Repeating finalize must return the same completed session without duplicating photos.
        $this->actingAs($user)->postJson('/api/session/finalize', $finalizePayload)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('photo_sessions', [
            'client_session_id' => $clientSessionId,
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseCount('photos', 2);
        $this->assertSame(1, PhotoSession::where('client_session_id', $clientSessionId)->count());
    }

    public function test_legacy_single_request_upload_still_completes_normally(): void
    {
        Storage::fake('public');
        [$user, $device] = $this->createUserAndDevice();

        $this->actingAs($user)->post('/api/session/upload', [
            'device_uuid' => $device->device_uuid,
            'frame_name' => 'Normal Preview Frame',
            'result' => UploadedFile::fake()->image('result.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('photo_sessions', [
            'device_id' => $device->id,
            'frame_name' => 'Normal Preview Frame',
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseCount('photos', 1);
    }
}
