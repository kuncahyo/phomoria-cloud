<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Frame;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DeviceController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'computer_name' => 'required',
            'windows_user' => 'required',
            'operating_system' => 'required',
            'java_version' => 'required',
            'app_version' => 'required'
        ]);

        $device = Device::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'device_uuid' => $request->device_uuid,
            ],
            [
                'user_id' => $request->user()->id,
                'computer_name' => $request->computer_name,
                'windows_user' => $request->windows_user,
                'operating_system' => $request->operating_system,
                'java_version' => $request->java_version,
                'app_version' => $request->app_version,
                'last_online' => now(),
                'status' => 'ACTIVE'
            ]
        );

        return response()->json([
            'success' => true,
            'device_id' => $device->id
        ]);
    }

    /** Refresh the authenticated device presence without re-registering its metadata. */
    public function heartbeat(Request $request)
    {
        $data = $request->validate([
            'device_uuid' => ['required', 'uuid'],
        ]);

        $device = $request->user()->devices()
            ->where('device_uuid', $data['device_uuid'])
            ->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Device tidak ditemukan atau bukan milik akun ini.',
            ], 404);
        }

        $device->forceFill([
            'last_online' => now(),
            'status' => 'ACTIVE',
        ])->save();

        return response()->json([
            'success' => true,
            'last_online' => $device->last_online?->toISOString(),
        ]);
    }

    /** Update a session price only for a device owned by the authenticated account. */
    public function updatePrice(Request $request)
    {
        $data = $request->validate([
            'device_uuid' => ['required', 'string'],
            'session_price' => ['present', 'nullable', 'integer', 'min:1'],
        ]);

        $device = $request->user()->devices()
            ->where('device_uuid', $data['device_uuid'])->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Device tidak ditemukan atau bukan milik akun ini.',
            ], 404);
        }

        $device->session_price = $data['session_price'] ?? null;
        $device->save();

        return response()->json([
            'success' => true,
            'message' => 'Harga sesi perangkat berhasil diperbarui.',
            'data' => [
                'device_uuid' => $device->device_uuid,
                'session_price' => $device->session_price,
            ],
        ]);
    }

    public function config(Request $request)
    {
        $request->validate(['device_uuid' => 'required|string']);

        $device = $request->user()->devices()
            ->where('device_uuid', $request->device_uuid)->first();

        if (!$device) {
            return response()->json(['success' => false, 'message' => 'Device tidak ditemukan'], 404);
        }

        $frames = $device->frames()->where('frames.status', 'ACTIVE')
            ->with('placements')->orderBy('frames.name')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'payment_provider' => $request->user()->payment_provider ?: 'midtrans',
                ],
                'device' => [
                    'id' => $device->id,
                    'device_uuid' => $device->device_uuid,
                    'name' => $device->computer_name,
                    'status' => $device->status,
                    'session_price' => $device->session_price,
                    'password_hash' => $device->password_hash,
                ],
                'frames' => $frames,
            ],
        ]);
    }

    public function frames(Request $request)
    {
        $request->validate(['device_uuid' => 'required|string']);

        $device = $request->user()->devices()
            ->where('device_uuid', $request->device_uuid)->first();

        if (!$device) {
            return response()->json(['success' => false, 'message' => 'Device tidak ditemukan'], 404);
        }

        $frames = $device->frames()->where('frames.status', 'ACTIVE')
            ->with('placements')->orderBy('frames.name')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'device' => [
                    'id' => $device->id,
                    'device_uuid' => $device->device_uuid,
                    'name' => $device->computer_name,
                    'status' => $device->status,
                    'session_price' => $device->session_price,
                ],
                'frames' => $frames,
            ],
        ]);
    }

    public function attachFrame(Request $request, Frame $frame)
    {
        $request->validate(['device_id' => 'required|integer']);

        $device = Device::where('id', $request->device_id)
            ->where('user_id', $request->user()->id)->first();

        if (!$device) return response()->json(['success' => false, 'message' => 'Device tidak ditemukan'], 404);

        if ((int) $frame->user_id !== (int) $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Frame bukan milik user ini'], 403);
        }

        if ($frame->status !== 'ACTIVE') {
            return response()->json(['success' => false, 'message' => 'Frame tidak aktif'], 422);
        }

        $device->frames()->syncWithoutDetaching([$frame->id]);

        return response()->json(['success' => true, 'message' => 'Frame berhasil dipasang ke device']);
    }

    public function detachFrame(Request $request, Frame $frame)
    {
        $request->validate(['device_id' => 'required|integer']);

        $device = Device::where('id', $request->device_id)
            ->where('user_id', $request->user()->id)->first();

        if (!$device) return response()->json(['success' => false, 'message' => 'Device tidak ditemukan'], 404);

        if ((int) $frame->user_id !== (int) $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Frame bukan milik user ini'], 403);
        }

        $device->frames()->detach($frame->id);

        return response()->json(['success' => true, 'message' => 'Frame berhasil dilepas dari device']);
    }

    public function downloadFrame(Request $request, Frame $frame)
    {
        $request->validate(['device_uuid' => 'required|string']);

        $device = $request->user()->devices()
            ->where('device_uuid', $request->device_uuid)->first();

        if (!$device) {
            return response()->json(['success' => false, 'message' => 'Device tidak ditemukan'], 404);
        }

        if ((int) $frame->user_id !== (int) $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Frame bukan milik user ini'], 403);
        }

        if (!$device->frames()->where('frames.id', $frame->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Frame tidak diizinkan untuk device ini'], 403);
        }

        if ($frame->status !== 'ACTIVE') {
            return response()->json(['success' => false, 'message' => 'Frame tidak aktif'], 422);
        }

        if (!Storage::disk('public')->exists($frame->image_path)) {
            return response()->json(['success' => false, 'message' => 'File frame tidak ditemukan'], 404);
        }

        return Storage::disk('public')->download(
            $frame->image_path,
            $frame->id . '.png',
            [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'private, max-age=0',
            ]
        );
    }
}
