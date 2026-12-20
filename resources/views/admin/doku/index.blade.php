@extends('layouts.admin')
@section('title', 'DOKU SNAP QRIS')
@section('content')
<style>
.doku-page{padding:42px 0 80px}.doku-muted{color:#92929b;line-height:1.6}.doku-card{background:#141416;border:1px solid rgba(255,255,255,.09);border-radius:16px;padding:24px;margin:18px 0}.doku-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.doku-field{display:flex;flex-direction:column;gap:7px;margin-bottom:15px}.doku-field label{font-size:11px;color:#aaaab2;font-weight:700;letter-spacing:.5px}.doku-field input,.doku-field select,.doku-field textarea{width:100%;box-sizing:border-box;background:#0e0e10;border:1px solid #303036;border-radius:9px;color:#fff;padding:12px}.doku-field textarea{min-height:150px;font-family:monospace}.doku-button{border:0;border-radius:9px;background:#fff;color:#111;padding:12px 18px;font-weight:700;cursor:pointer}.doku-alert{padding:13px 16px;border-radius:10px;margin:14px 0}.doku-ok{background:#12351f;color:#c2f0d0}.doku-error{background:#3b1717;color:#ffd0d0}@media(max-width:700px){.doku-grid{grid-template-columns:1fr}}
</style>
<div class="doku-page">
    <h1>DOKU SNAP QRIS</h1>
    <p class="doku-muted"><strong>Konfigurasi yang sedang diedit: {{ strtoupper($environment) }}</strong></p>
    <p class="doku-muted">Konfigurasi Direct API SNAP QRIS. Website ini dapat menguji koneksi menggunakan Sandbox maupun Production. Aplikasi desktop pelanggan hanya menggunakan DOKU Production dengan layanan QRIS yang sudah aktif; konfigurasi Sandbox tidak akan menampilkan QRIS di desktop.</p>
    @if(session('success'))<div class="doku-alert doku-ok">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="doku-alert doku-error">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('admin.doku.index') }}" class="doku-card">
        <div class="doku-field">
            <label>Pilih Environment yang akan dikonfigurasi</label>
            <select name="environment" onchange="this.form.submit()">
                <option value="sandbox" @selected($environment === 'sandbox')>Sandbox</option>
                <option value="production" @selected($environment === 'production')>Production</option>
            </select>
            <small class="doku-muted">Setiap environment menyimpan kredensial dan Merchant RSA Key sendiri. Mengganti pilihan tidak menimpa konfigurasi environment lainnya.</small>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.doku.save') }}" class="doku-card">
        @csrf
        <div class="doku-grid">
            <div class="doku-field"><label>Nama Konfigurasi</label><input name="name" value="{{ old('name', $account->name ?? 'DOKU SNAP QRIS') }}" required></div>
            <input type="hidden" name="environment" value="{{ $environment }}">
            <div class="doku-field"><label>Client ID / Client Key</label><input name="client_id" value="{{ old('client_id', $account->client_id ?? '') }}" required autocomplete="off"></div>
            <div class="doku-field"><label>Active Secret Key</label><input type="password" name="client_secret" value="" placeholder="{{ $account && $account->client_secret ? 'Tersimpan — kosongkan untuk mempertahankan' : 'Masukkan Active Secret Key dari DOKU' }}" autocomplete="new-password" {{ !$account || !$account->client_secret ? 'required' : '' }}><small class="doku-muted">Ambil dari Settings → API Keys → Active Secret Key. Bukan API Key yang diawali doku_key_.</small></div>
            <div class="doku-field"><label>Merchant ID</label><input name="merchant_id" value="{{ old('merchant_id', $account->merchant_id ?? '') }}" required></div>
            <div class="doku-field"><label>Terminal ID</label><input name="terminal_id" value="{{ old('terminal_id', $account->terminal_id ?? 'A01') }}" maxlength="16" pattern="[A-Za-z0-9]+" title="Maksimal 16 karakter alfanumerik, tanpa spasi." placeholder="Contoh: A01" required><small class="doku-muted">Diisi manual untuk percobaan awal. Contoh pada dokumentasi API DOKU: A01. Maksimal 16 karakter huruf/angka, tanpa spasi. Jika DOKU memberikan Terminal ID khusus untuk akun Anda, gunakan nilai tersebut.</small></div>
            <div class="doku-field"><label>Postal Code</label><input name="postal_code" value="{{ old('postal_code', $account->postal_code ?? '') }}" required></div>

        </div>
        <div class="doku-field">
            <label>Merchant Public Key (PEM)</label>
            <textarea id="merchant-public-key" readonly spellcheck="false" placeholder="Public Key akan dibuat otomatis setelah konfigurasi pertama disimpan">{{ $account->merchant_public_key ?? '' }}</textarea>
            @if($account && $account->merchant_public_key)
                <button class="doku-button" type="button" onclick="navigator.clipboard.writeText(document.getElementById('merchant-public-key').value).then(()=>alert('Merchant Public Key disalin.'))">Salin Public Key</button>
                <small class="doku-muted">Salin seluruh isi PEM ini, lalu buka DOKU → Settings → API Keys → Edit Merchant Public Key dan daftarkan di sana. Private Key dibuat otomatis dan disimpan terenkripsi di server Phomoria; jangan dibagikan.</small>
            @else
                <small class="doku-muted">Pasangan RSA 2048-bit akan dibuat otomatis saat konfigurasi pertama disimpan. Private Key tidak ditampilkan.</small>
            @endif
        </div>
        <button class="doku-button" type="submit">Simpan Konfigurasi SNAP</button>
        <p class="doku-muted" style="font-size:12px;margin-top:12px">Active Secret Key dan Merchant Private Key disimpan terenkripsi. Merchant RSA key pair dibuat otomatis; hanya Public Key yang ditampilkan untuk didaftarkan ke DOKU. Saat mengubah konfigurasi, kolom secret yang dikosongkan akan mempertahankan nilai tersimpan. Environment di sini menentukan endpoint yang dipakai saat pengujian dari website. Sandbox untuk pengujian; Production untuk transaksi nyata. Aplikasi desktop hanya menerima konfigurasi Production.</p>
    </form>

    <div class="doku-card">
        <h2>Uji Generate QRIS</h2>
        <p class="doku-muted">Membuat transaksi QRIS dinamis melalui environment {{ strtoupper($environment) }} yang sedang dipilih di atas. Sandbox digunakan untuk simulasi. Jika memilih Production, QRIS yang dibuat adalah transaksi nyata dan dapat melibatkan dana/biaya sesuai ketentuan DOKU. Pastikan layanan QRIS Production merchant sudah aktif sebelum melakukan tes.</p>
        <form method="POST" action="{{ route('admin.doku.test.generate') }}">
            @csrf
            <input type="hidden" name="environment" value="{{ $environment }}">
            <div class="doku-field"><label>Perangkat</label><select name="device_id" required><option value="">Pilih perangkat</option>@foreach($devices as $device)<option value="{{ $device->id }}">{{ $device->computer_name }}@if(filled($device->report_alias)) (Alias: {{ $device->report_alias }})@endif — Rp {{ number_format($device->session_price ?? 0, 0, ',', '.') }}</option>@endforeach</select></div>
            <button class="doku-button" type="submit">Buat QRIS Test</button>
        </form>
    </div>
</div>
@endsection
