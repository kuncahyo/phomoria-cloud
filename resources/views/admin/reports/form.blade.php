@extends('layouts.admin')

@section('title', ($editing ? 'Edit' : 'Tambah') . ' Data Cetak - Phomoria Cloud')

@section('styles')
<style>
.form-page{padding:34px 0 60px;max-width:760px}.form-page h1{color:#f4f6f8;font-size:28px;margin:6px 0}.muted{color:#aab5c0;font-size:13px}.form-card{background:#fff;border:1px solid #e8edf1;border-radius:15px;padding:22px;box-shadow:0 4px 18px #19344a08}.grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.field{display:grid;gap:7px;margin-bottom:15px}.field label{font-size:12px;font-weight:750;color:#526574}.field input,.field select,.field textarea{width:100%;min-height:42px;padding:10px 12px;border:1px solid #dfe6eb;border-radius:9px;background:#fff;color:#142b3d}.field textarea{min-height:90px;resize:vertical}.hint{font-size:10px;color:#8997a1}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 16px;border:0;border-radius:9px;background:#167b67;color:#fff;font-size:12px;font-weight:750;cursor:pointer}.btn.secondary{background:#edf2f4;color:#536674}.error{color:#c04444;font-size:11px}.actions{display:flex;gap:9px;margin-top:6px}@media(max-width:600px){.form-page{padding-top:22px}.grid{grid-template-columns:1fr}}
</style>
@endsection

@section('content')
<div class="form-page">
    <div class="eyebrow" style="color:#55b49b;font-size:10px;font-weight:800;letter-spacing:2px;text-transform:uppercase">Manajemen data cetak</div>
    <h1>{{ $editing ? 'Edit Data Cetak' : 'Tambah Data Cetak' }}</h1>
    <p class="muted">Data ini digunakan untuk menghitung jumlah cetak dan biaya kertas pada laporan.</p>
    <form method="POST" action="{{ $editing ? route('admin.reports.update', $record) : route('admin.reports.store') }}" class="form-card">
        @csrf @if($editing) @method('PUT') @endif
        <input type="hidden" name="start_date" value="{{ request('start_date') }}">
        <input type="hidden" name="end_date" value="{{ request('end_date') }}">
        <input type="hidden" name="transaction_type" value="{{ request('transaction_type', 'all') }}">
        @if($isSuperAdmin && !$editing)
        <div class="field"><label>Bisnis / Akun</label><select name="user_id" required><option value="">Pilih bisnis</option>@foreach($users as $account)<option value="{{ $account->id }}" @selected((string)old('user_id', $selectedUserId)===(string)$account->id)>{{ $account->name }}</option>@endforeach</select>@error('user_id')<span class="error">{{ $message }}</span>@enderror</div>
        @endif
        <div class="grid">
            <div class="field"><label>Perangkat</label><select name="device_id"><option value="">Tidak dikaitkan ke perangkat</option>@foreach($devices as $device)<option value="{{ $device->id }}" @selected((string)old('device_id', $record->device_id)===(string)$device->id)>{{ $device->computer_name }}@if(filled($device->report_alias)) (Alias: {{ $device->report_alias }})@endif</option>@endforeach</select>@error('device_id')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label>ID Sesi Foto (opsional)</label><input type="number" min="1" name="photo_session_id" value="{{ old('photo_session_id', $record->photo_session_id) }}" placeholder="ID Photo Session">@error('photo_session_id')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label>Jumlah Lembar Cetak</label><input type="number" min="1" max="100000" name="quantity" required value="{{ old('quantity', $record->quantity ?? 1) }}">@error('quantity')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label>Biaya Kertas per Lembar (Rp)</label><input type="number" min="0" name="paper_cost_per_print" required value="{{ old('paper_cost_per_print', $record->paper_cost_per_print ?? 1000) }}"><span class="hint">Biaya ini disimpan pada catatan, sehingga perubahan tidak mengubah catatan lama.</span>@error('paper_cost_per_print')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label>Status Cetak</label><select name="status" id="print-status"><option value="printed" @selected(old('status', $record->status)==='printed')>Sudah Print</option><option value="unprinted" @selected(old('status', $record->status)==='unprinted')>Belum Print</option></select>@error('status')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label>Waktu Cetak</label><input type="datetime-local" name="printed_at" id="printed-at" value="{{ old('printed_at', $record->printed_at?->format('Y-m-d\TH:i')) }}"><span class="hint">Kosongkan jika belum dicetak.</span>@error('printed_at')<span class="error">{{ $message }}</span>@enderror</div>
        </div>
        <div class="field"><label>Catatan (opsional)</label><textarea name="note" maxlength="500" placeholder="Contoh: cetak ulang, input manual, koreksi data">{{ old('note', $record->note) }}</textarea>@error('note')<span class="error">{{ $message }}</span>@enderror</div>
        <div class="actions"><button class="btn" type="submit">{{ $editing ? 'Simpan Perubahan' : 'Tambah Data' }}</button><a class="btn secondary" href="{{ route('admin.reports.index', request()->only(['user_id','device_id','start_date','end_date','transaction_type'])) }}">Kembali</a></div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const status = document.getElementById('print-status');
    const printedAt = document.getElementById('printed-at');
    const sync = () => { printedAt.disabled = status.value === 'unprinted'; if (printedAt.disabled) printedAt.value = ''; };
    status.addEventListener('change', sync);
    sync();
});
</script>
@endsection
