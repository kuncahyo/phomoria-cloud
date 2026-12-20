@extends('layouts.admin')

@section('title', 'Report - Phomoria Cloud')

@section('styles')
<style>
.report-page{padding:34px 0 60px}.report-head{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:22px}.eyebrow{font-size:10px;font-weight:800;letter-spacing:2px;color:#55b49b;text-transform:uppercase}.report-head h1{margin:6px 0;color:#f4f6f8;font-size:30px}.muted{color:#aab5c0;font-size:13px;margin:0}.actions{display:flex;gap:9px;flex-wrap:wrap}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:39px;padding:0 14px;border:0;border-radius:9px;background:#167b67;color:#fff;font-size:12px;font-weight:750;cursor:pointer}.btn.secondary{background:#eaf3f1;color:#267b67}.btn.danger{background:#fff0ef;color:#b95050}.filters,.panel{background:#fff;border:1px solid #e8edf1;border-radius:15px;padding:17px;box-shadow:0 4px 18px #19344a08}.filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin-bottom:15px}.field{display:grid;gap:6px;min-width:140px;flex:1}.field label{font-size:11px;font-weight:700;color:#657582}.field input,.field select{width:100%;height:39px;padding:0 10px;border:1px solid #dfe6eb;border-radius:8px;background:#fff;color:#142b3d}.kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:15px}.kpi{background:#fff;border:1px solid #e8edf1;border-radius:14px;padding:16px;min-width:0}.kpi label{font-size:11px;color:#71808c}.kpi strong{display:block;margin-top:8px;font-size:22px;color:#142b3d;overflow-wrap:anywhere}.kpi small{display:block;margin-top:5px;color:#8a98a2;font-size:10px}.positive{color:#23856e!important}.analysis{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:15px}.panel h3{margin:0 0 5px;font-size:14px;color:#1a3448}.panel p{margin:0;color:#84919b;font-size:11px}.panel strong{display:block;margin-top:13px;font-size:20px;color:#23856e}.table-panel{padding:0;overflow:hidden}.table-head{display:flex;justify-content:space-between;align-items:center;padding:17px;border-bottom:1px solid #edf0f2}.table-scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:11px}th{text-align:left;padding:11px 10px;background:#f5f7f9;color:#72818c;white-space:nowrap}td{padding:12px 10px;border-bottom:1px solid #edf0f2;color:#334b5d;white-space:nowrap}.pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#edf5f2;color:#278269;font-weight:750;font-size:10px}.pill.off{background:#fff4e6;color:#a66b22}.row-actions{display:flex;gap:6px;align-items:center}.row-actions form{margin:0}.pagination{padding:14px}.empty{padding:28px;text-align:center;color:#91a0aa}.success{margin-bottom:14px;padding:11px 14px;background:#eaf7f2;color:#23785f;border-radius:9px;font-size:12px}
@media(max-width:900px){.kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:650px){.report-page{padding-top:22px}.report-head{display:block}.actions{margin-top:14px}.analysis{grid-template-columns:1fr}.kpi strong{font-size:18px}.filters .field{min-width:100%}}
</style>
@endsection

@section('content')
<div class="report-page">
    <div class="report-head">
        <div><div class="eyebrow">Business intelligence</div><h1>Report</h1><p class="muted">Pantau pendapatan, biaya kertas, dan performa perangkat.</p></div>
        <div class="actions">
            <a class="btn secondary" href="{{ route('admin.reports.export', request()->query()) }}">↓ Export Excel</a>
            <a class="btn" href="{{ route('admin.reports.create', request()->query()) }}">＋ Tambah Data Cetak</a>
        </div>
    </div>

    @if(session('success'))<div class="success">{{ session('success') }}</div>@endif

    <form method="GET" action="{{ route('admin.reports.index') }}" class="filters">
        @if($isSuperAdmin)
        <div class="field"><label>Bisnis / Akun</label><select name="user_id"><option value="">Semua bisnis</option>@foreach($users as $account)<option value="{{ $account->id }}" @selected((string)$selectedUserId===(string)$account->id)>{{ $account->name }}</option>@endforeach</select></div>
        @endif
        <div class="field"><label>Perangkat</label><select name="device_id"><option value="">Semua perangkat</option>@foreach($devices as $device)<option value="{{ $device->id }}" @selected((string)$deviceId===(string)$device->id)>{{ $device->computer_name }}@if(filled($device->report_alias)) (Alias: {{ $device->report_alias }})@endif</option>@endforeach</select></div>
        <div class="field"><label>Dari tanggal</label><input type="date" name="start_date" value="{{ $start->toDateString() }}"></div>
        <div class="field"><label>Sampai tanggal</label><input type="date" name="end_date" value="{{ $end->toDateString() }}"></div>
        <div class="field"><label>Jenis transaksi (detail)</label><select name="transaction_type">
            <option value="all" @selected($transactionType === 'all')>Semua transaksi</option>
            <option value="qris" @selected($transactionType === 'qris')>QRIS</option>
            <option value="voucher" @selected($transactionType === 'voucher')>Voucher</option>
            <option value="voucher_secret" @selected($transactionType === 'voucher_secret')>Voucher Secret</option>
        </select></div>
        <button class="btn" type="submit">Terapkan</button><a class="btn secondary" href="{{ route('admin.reports.index') }}">Reset</a>
    </form>

    <section class="kpis">
        <article class="kpi"><label>Total Pendapatan</label><strong>Rp {{ number_format($revenue,0,',','.') }}</strong><small>Pembayaran + voucher aktif</small></article>
        <article class="kpi"><label>Jumlah Cetak Berhasil</label><strong>{{ number_format($printCount,0,',','.') }}</strong><small>Lembar dengan status Sudah Print</small></article>
        <article class="kpi"><label>Biaya Kertas</label><strong>Rp {{ number_format($paperCost,0,',','.') }}</strong><small>Berdasarkan data cetak yang berstatus sudah print</small></article>
        <article class="kpi"><label>Pendapatan Setelah Biaya Kertas</label><strong class="positive">Rp {{ number_format($netAfterPaper,0,',','.') }}</strong><small>Bukan laba bersih usaha</small></article>
    </section>

    <section class="analysis">
        <article class="panel"><h3>Hari dengan Pendapatan Tertinggi</h3><p>Akumulasi pembayaran berhasil dalam periode terpilih.</p><strong>{{ $bestDay ? \Carbon\Carbon::parse($bestDay->day)->translatedFormat('l, d M Y') . ' · Rp ' . number_format($bestDay->total,0,',','.') : 'Belum ada data' }}</strong></article>
        <article class="panel"><h3>Jam Paling Produktif</h3><p>Jam dengan pendapatan pembayaran tertinggi.</p><strong>{{ $bestHour ? sprintf('%02d:00–%02d:59 · Rp %s', $bestHour->hour, $bestHour->hour, number_format($bestHour->total,0,',','.')) : 'Belum ada data' }}</strong></article>
    </section>

    <section class="panel table-panel" style="margin-bottom:15px">
        <div class="table-head"><div><h3 style="margin:0;color:#1a3448;font-size:14px">Performa Pendapatan per Lokasi / Perangkat</h3><p style="margin:4px 0 0;color:#84919b;font-size:11px">Perbandingan pendapatan, biaya kertas, dan sisa pendapatan setiap perangkat pada periode terpilih.</p></div></div>
        <div class="table-scroll">
            <table><thead><tr><th>Perangkat</th><th>Alias Report</th><th>Pendapatan</th><th>Jumlah Cetak</th><th>Biaya Kertas</th><th>Sisa Setelah Kertas</th></tr></thead><tbody>
            @forelse($devicePerformance as $device)
                <tr>
                    <td><strong>{{ $device->computer_name }}</strong>@if(filled($device->report_alias))<div style="font-size:10px;color:#84919b;margin-top:3px">Alias: {{ $device->report_alias }}</div>@endif</td>
                    <td>
                        <form method="POST" action="{{ route('admin.reports.devices.alias', $device) }}" style="display:flex;gap:6px;align-items:center">
                            @csrf @method('PUT')
                            <input type="hidden" name="user_id" value="{{ $selectedUserId }}"><input type="hidden" name="device_id" value="{{ $deviceId }}"><input type="hidden" name="start_date" value="{{ $start->toDateString() }}"><input type="hidden" name="end_date" value="{{ $end->toDateString() }}"><input type="hidden" name="transaction_type" value="{{ $transactionType }}">
                            <input name="report_alias" value="{{ $device->report_alias }}" placeholder="Atur alias" maxlength="100" style="width:130px;height:32px;border:1px solid #dfe6eb;border-radius:7px;padding:0 7px">
                            <button class="btn secondary" type="submit">Simpan</button>
                        </form>
                    </td><td>Rp {{ number_format($device->report_revenue,0,',','.') }}</td><td>{{ number_format($device->report_print_count,0,',','.') }}</td><td>Rp {{ number_format($device->report_paper_cost,0,',','.') }}</td><td><strong style="color:{{ $device->report_net_after_paper >= 0 ? '#23856e' : '#c04444' }}">Rp {{ number_format($device->report_net_after_paper,0,',','.') }}</strong></td></tr>
            @empty<tr><td colspan="6" class="empty">Belum ada perangkat pada filter ini.</td></tr>@endforelse
            </tbody></table>
        </div>
    </section>

    <section class="panel table-panel" style="margin-bottom:15px">
        <div class="table-head">
            <div><h3 style="margin:0;color:#1a3448;font-size:14px">Detail Transaksi Sesi</h3>
                <p style="margin:4px 0 0;color:#84919b;font-size:11px">Satu baris untuk setiap transaksi QRIS, Voucher, atau Voucher Secret. Biaya cetak dihitung terpisah berdasarkan sesi agar tidak menggandakan pendapatan.</p>
            </div>
            <span class="pill">{{ number_format($transactionRows->count()) }} transaksi</span>
        </div>
        <div class="table-scroll">
            <table><thead><tr>
                <th>Waktu Transaksi</th><th>Perangkat</th><th>Alias</th><th>Nama Sesi</th><th>Jenis Transaksi</th>
                <th>Harga Dasar</th><th>Diskon</th><th>Pendapatan</th><th>Jumlah Cetak</th><th>Biaya Cetak</th><th>Aksi</th>
            </tr></thead><tbody>
            @forelse($transactionRows as $row)
                <tr>
                    <td>{{ $row->sort_time?->format('d M Y H:i') ?? '—' }}</td>
                    <td>{{ $row->device?->computer_name ?? '—' }}@if(filled($row->device?->report_alias))<div style="font-size:10px;color:#84919b;margin-top:3px">Alias: {{ $row->device->report_alias }}</div>@endif</td>
                    <td>{{ $row->device?->report_alias ?: '—' }}</td>
                    <td title="{{ $row->session_code }}">{{ $row->session_name }}</td>
                    <td><span class="pill {{ $row->type === 'Voucher Secret' ? 'off' : '' }}">{{ $row->type }}</span></td>
                    <td>Rp {{ number_format($row->base_amount,0,',','.') }}</td>
                    <td>{{ $row->discount_percent }}%</td>
                    <td><strong>Rp {{ number_format($row->revenue,0,',','.') }}</strong></td>
                    <td>{{ number_format($row->print_quantity,0,',','.') }}</td>
                    <td>Rp {{ number_format($row->print_cost,0,',','.') }}</td>
                    <td>
                        <div class="row-actions" style="flex-wrap:wrap;min-width:190px">
                            @if($row->photo_session_id)
                                <a class="btn secondary" href="{{ route('admin.reports.create', array_filter(['user_id' => $row->device?->user_id, 'device_id' => $row->device?->id, 'photo_session_id' => $row->photo_session_id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'transaction_type' => $transactionType])) }}">＋ Catatan Cetak</a>
                            @endif
                            @if($row->voucher_redemption)
                                <details>
                                <summary style="cursor:pointer;color:#267b67;font-weight:700">Voucher</summary>
                                <form method="POST" action="{{ route('admin.reports.vouchers.discount', $row->voucher_redemption) }}" style="display:flex;gap:5px;align-items:center;padding-top:8px">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="user_id" value="{{ $selectedUserId }}">
                                    <input type="hidden" name="device_id" value="{{ $deviceId }}">
                                    <input type="hidden" name="start_date" value="{{ $start->toDateString() }}">
                                    <input type="hidden" name="end_date" value="{{ $end->toDateString() }}">
                                    <input type="hidden" name="transaction_type" value="{{ $transactionType }}">
                                    <label style="font-size:10px">Ubah rincian voucher</label>
                                    <input type="number" name="discount_percent" min="0" max="100" step="1" value="{{ $row->discount_percent }}" style="width:65px;height:30px;border:1px solid #dfe6eb;border-radius:7px;padding:0 6px">
                                    <span>%</span>
                                    <button class="btn secondary" type="submit">Simpan</button>
                                </form>
                            </details>
                        @endif
                            @if($row->print_records->isNotEmpty())
                                <details>
                                    <summary style="cursor:pointer;color:#536674;font-weight:700;margin-top:5px">Data cetak ({{ $row->print_records->count() }})</summary>
                                    <div style="min-width:230px;padding-top:7px">
                                        @foreach($row->print_records as $printRecord)
                                            <div style="border-top:1px solid #edf0f2;padding:7px 0;font-size:11px">
                                                <strong>{{ number_format($printRecord->quantity,0,',','.') }} lembar · {{ $printRecord->status === 'printed' ? 'Sudah Print' : 'Belum Print' }}</strong>
                                                <div>Rp {{ number_format($printRecord->paper_cost_per_print,0,',','.') }} / lembar</div>
                                                <div class="row-actions" style="margin-top:5px">
                                                    <a class="btn secondary" href="{{ route('admin.reports.edit', array_merge(['record' => $printRecord->id], request()->only(['user_id','device_id','start_date','end_date','transaction_type']))) }}">Edit</a>
                                                    <form method="POST" action="{{ route('admin.reports.destroy', $printRecord) }}" onsubmit="return confirm('Hapus catatan cetak ini?');">
                                                        @csrf @method('DELETE')
                                                        <input type="hidden" name="user_id" value="{{ $selectedUserId }}">
                                                        <input type="hidden" name="device_id" value="{{ $deviceId }}">
                                                        <input type="hidden" name="start_date" value="{{ $start->toDateString() }}">
                                                        <input type="hidden" name="end_date" value="{{ $end->toDateString() }}">
                                                        <button class="btn danger" type="submit">Hapus</button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            @elseif(!$row->photo_session_id)
                                <span class="muted">Sesi belum terhubung</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty">Belum ada transaksi pada periode dan filter yang dipilih.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    </section>

    <section class="panel table-panel">
        <div class="table-head"><div><h3 style="margin:0;color:#1a3448;font-size:14px">Riwayat Cetak Manual</h3><p style="margin:4px 0 0;color:#84919b;font-size:11px">Admin dapat menambah, mengubah status, atau menghapus catatan. Ringkasan dihitung dari data terbaru.</p></div></div>
        <div class="table-scroll">
            <table><thead><tr><th>Waktu Input</th><th>Perangkat</th><th>Jumlah</th><th>Biaya / Lembar</th><th>Status Cetak</th><th>Waktu Cetak</th><th>Catatan</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
            @forelse($records as $record)
                <tr>
                    <td>{{ $record->created_at->format('d M Y H:i') }}</td><td>{{ $record->device?->computer_name ?? '—' }}@if(filled($record->device?->report_alias))<div style="font-size:10px;color:#84919b;margin-top:3px">Alias: {{ $record->device->report_alias }}</div>@endif</td><td>{{ number_format($record->quantity,0,',','.') }}</td><td>Rp {{ number_format($record->paper_cost_per_print,0,',','.') }}</td>
                    <td><span class="pill {{ $record->status==='printed' ? '' : 'off' }}">{{ $record->status==='printed' ? 'Sudah Print' : 'Belum Print' }}</span></td>
                    <td>{{ $record->printed_at?->format('d M Y H:i') ?? '—' }}</td><td>{{ $record->note ?: '—' }}</td>
                    <td><div class="row-actions">
                        <a class="btn secondary" href="{{ route('admin.reports.edit', array_merge(['record' => $record->id], request()->only(['user_id','device_id','start_date','end_date','transaction_type']))) }}">Edit</a>
                        <form method="POST" action="{{ route('admin.reports.destroy', $record) }}" onsubmit="return confirm('Hapus catatan cetak ini? Ringkasan laporan akan dihitung ulang.');">@csrf @method('DELETE')<input type="hidden" name="user_id" value="{{ $selectedUserId }}"><input type="hidden" name="device_id" value="{{ $deviceId }}"><input type="hidden" name="start_date" value="{{ $start->toDateString() }}"><input type="hidden" name="end_date" value="{{ $end->toDateString() }}"><button class="btn danger" type="submit">Hapus</button></form>
                    </div></td>
                </tr>
            @empty<tr><td colspan="8" class="empty">Belum ada data cetak pada periode ini. Klik “Tambah Data Cetak” untuk memasukkan catatan manual.</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="pagination">{{ $records->links() }}</div>
    </section>
</div>
@endsection
