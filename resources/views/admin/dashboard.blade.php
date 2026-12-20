@extends('layouts.admin')

@section('title', 'Dashboard - Phomoria Cloud')

@section('styles')
<style>
:root{--ink:#142b3d;--muted:#71808c;--green:#39977f;--blue:#397fa2;--line:#e8edf1;--panel:#fff}
body{background:#050609;color:#eef2f6}.admin-content{width:min(1440px,calc(100% - 56px));padding:34px 0 60px}
.dashboard-head{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:22px}.eyebrow{font-size:11px;font-weight:800;letter-spacing:2px;color:var(--green);text-transform:uppercase}.dashboard-head h1{margin:6px 0 4px;font-size:30px;letter-spacing:-.8px;color:#f4f6f8}.subtitle{margin:0;color:#aab5c0;font-size:13px}.profile{font-size:12px;color:#c0cad3;text-align:right}
.filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;padding:16px 18px;background:#fff;border:1px solid var(--line);border-radius:15px;margin-bottom:16px;box-shadow:0 4px 18px #19344a08}.filter-field{display:grid;gap:6px;min-width:150px}.filter-field label{font-size:11px;font-weight:700;color:#657582}.filter-field select{height:40px;padding:0 12px;border:1px solid #dfe6eb;border-radius:9px;background:#fff;color:#142b3d;min-width:150px;color-scheme:light}.filter-field select option{background:#fff!important;color:#142b3d!important;opacity:1}.filter-button{height:40px;padding:0 16px;border:0;border-radius:9px;background:#e6f3ef;color:#267b67;font-weight:700;cursor:pointer}.updated{margin-left:auto;color:#80909b;font-size:11px;align-self:center}
.kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:16px}.kpi{background:#fff;border:1px solid var(--line);border-radius:14px;padding:17px 18px;box-shadow:0 4px 18px #19344a08;min-width:0}.kpi-top{display:flex;justify-content:space-between;align-items:center;color:#6d7c87;font-size:12px}.kpi-icon{width:32px;height:32px;display:grid;place-items:center;border-radius:10px;background:#edf5f3;color:var(--green);font-size:16px}.kpi-value{margin:10px 0 5px;font-size:25px;font-weight:800;letter-spacing:-.7px;color:#142b3d}.kpi-note{font-size:11px;color:#8a98a2}.positive{color:#299273}.negative{color:#c05c5c}
.panels{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(290px,1fr);gap:14px;margin-bottom:14px;align-items:start}.panel{background:#fff;border:1px solid var(--line);border-radius:15px;padding:18px;box-shadow:0 4px 18px #19344a08;min-width:0}.panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px}.panel-title{font-size:14px;font-weight:800;color:#1a3448}.panel-sub{font-size:11px;color:#84919b;margin-top:4px}.chart-wrap{height:clamp(260px,25vw,340px);min-height:260px;position:relative;flex:1 1 auto}.panels>.panel{height:440px;box-sizing:border-box;min-height:0;overflow:hidden}.panels>.panel:first-child{display:flex;flex-direction:column}.panels>.panel:first-child .chart-wrap{height:auto;min-height:0;flex:1 1 auto}.panels>.panel:first-child canvas{display:block;width:100%!important;height:100%!important}.panels>.panel:nth-child(2){display:flex;flex-direction:column}.panels>.panel:nth-child(2) .panel-head{flex:0 0 auto;margin-bottom:8px}.panels>.panel:nth-child(2) .chart-wrap{height:155px!important;min-height:155px!important;flex:0 0 155px;margin-bottom:8px!important}.panels>.panel:nth-child(2) .device-list{flex:1 1 auto;min-height:0;gap:6px;overflow:hidden}.panels>.panel:nth-child(2) .device-row{gap:3px 10px}.panels>.panel:nth-child(2) .bar-track{height:6px}.panels>.panel:nth-child(2) .device-name{font-size:11px}.panels>.panel:nth-child(2) .device-meta{font-size:9px}.device-list{display:grid;gap:14px}.device-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:5px 12px;align-items:center}.device-name{font-size:12px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.device-value{font-size:11px;color:#61727e;font-weight:700}.bar-track{grid-column:1/-1;height:8px;background:#edf1f4;border-radius:99px;overflow:hidden}.bar-fill{height:100%;background:linear-gradient(90deg,#398d79,#65b49b);border-radius:99px}.device-meta{font-size:10px;color:#8a98a2}
.lower-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.status-line{display:flex;justify-content:space-between;align-items:center;padding:9px 0;border-bottom:1px solid #f0f2f4;font-size:12px}.status-dot{display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:7px;background:#35a17e}.status-dot.offline{background:#d18a56}.table-scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:11px}th{text-align:left;padding:10px 8px;background:#f5f7f9;color:#72818c;font-weight:700;white-space:nowrap}td{padding:11px 8px;border-bottom:1px solid #edf0f2;color:#334b5d;white-space:nowrap}.money{font-weight:750;color:#23856e}.status-pill{display:inline-block;padding:4px 8px;border-radius:99px;font-size:10px;font-weight:750;background:#edf5f2;color:#278269}.status-pill.pending{background:#fff4e6;color:#a66b22}.status-pill.secret{background:#f1effa;color:#7262a7}.status-pill.failed{background:#fff0ef;color:#b95050}.empty{padding:22px;text-align:center;color:#91a0aa;font-size:12px}
@media(max-width:1050px){.kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.panels{grid-template-columns:1fr}.lower-grid{grid-template-columns:1fr}}
@media(max-width:700px){.admin-content{width:calc(100% - 28px);padding-top:24px}.dashboard-head{display:block}.profile{margin-top:12px;text-align:left}.kpis{gap:9px}.kpi{padding:13px}.kpi-value{font-size:20px}.filters{align-items:stretch}.filter-field,.filter-field select{width:100%}.updated{margin:0;width:100%}.chart-wrap{height:260px;min-height:260px}.panels>.panel{height:410px;min-height:0}.panels>.panel:first-child .chart-wrap{height:auto;min-height:0;flex:1 1 auto}.panels>.panel:nth-child(2) .chart-wrap{height:145px!important;min-height:145px!important;flex-basis:145px}}
</style>
@endsection

@section('content')
@php
    $money = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
    $growthLabel = $growth === null ? 'Belum ada data pembanding' : (($growth >= 0 ? '+' : '') . number_format($growth, 1, ',', '.') . '% dibanding periode sebelumnya');
@endphp
<div class="dashboard-head">
    <div><div class="eyebrow">Business Performance</div><h1>Dashboard</h1><p class="subtitle">Ringkasan performa bisnis photobooth Phomoria.</p></div>
    <div class="profile"><strong>{{ auth()->user()->name }}</strong><br>{{ $isSuperAdmin ? 'Super Administrator' : 'Business Administrator' }}</div>
</div>

<form method="GET" action="{{ route('admin') }}" class="filters">
    <div class="filter-field"><label for="period">Periode</label><select id="period" name="period"><option value="today" @selected($period==='today')>Hari ini</option><option value="7d" @selected($period==='7d')>7 hari terakhir</option><option value="30d" @selected($period==='30d')>30 hari terakhir</option><option value="year" @selected($period==='year')>Tahun ini</option></select></div>
    @if($isSuperAdmin)
    <div class="filter-field"><label for="user_id">Bisnis / Akun</label><select id="user_id" name="user_id"><option value="">Semua bisnis</option>@foreach($users as $account)<option value="{{ $account->id }}" @selected((string)$selectedUserId===(string)$account->id)>{{ $account->name }}</option>@endforeach</select></div>
    @endif
    <div class="filter-field"><label for="device_id">Perangkat (Transaksi Terbaru)</label><select id="device_id" name="device_id"><option value="">Semua perangkat</option>@foreach($availableDevices as $device)<option value="{{ $device->id }}" @selected((string)$selectedDeviceId===(string)$device->id)>{{ $device->computer_name }}@if(filled($device->report_alias)) ({{ $device->report_alias }})@endif</option>@endforeach</select></div>
    <button class="filter-button" type="submit">Terapkan Filter</button>
    <a class="filter-button" href="{{ route('admin') }}" style="display:inline-flex;align-items:center;text-decoration:none">Reset</a>
    <div class="updated">Data diperbarui {{ now()->format('d M Y, H:i') }}</div>
</form>

<section class="kpis">
    <article class="kpi"><div class="kpi-top">Total Pendapatan <span class="kpi-icon">↗</span></div><div class="kpi-value">{{ $money($revenue) }}</div><div class="kpi-note">{{ $growthLabel }}</div></article>
    <article class="kpi"><div class="kpi-top">Total Sesi <span class="kpi-icon">▣</span></div><div class="kpi-value">{{ number_format($sessionCount,0,',','.') }}</div><div class="kpi-note">{{ number_format($previousSessions,0,',','.') }} sesi pada periode sebelumnya · {{ number_format($secretVoucherCount,0,',','.') }} voucher secret</div></article>
    <article class="kpi"><div class="kpi-top">Perangkat Aktif <span class="kpi-icon">⌘</span></div><div class="kpi-value">{{ $onlineCount }} / {{ $deviceCount }}</div><div class="kpi-note">Online dalam 10 menit terakhir</div></article>
    <article class="kpi"><div class="kpi-top">Foto Dihasilkan <span class="kpi-icon">▧</span></div><div class="kpi-value">{{ number_format($photoCount,0,',','.') }}</div><div class="kpi-note">Foto pada periode terpilih</div></article>
</section>

<section class="panels">
    <article class="panel">
        <div class="panel-head"><div><div class="panel-title">Aktivitas & Pendapatan</div><div class="panel-sub">Tren sesi foto dan pembayaran berhasil</div></div></div>
        <div class="chart-wrap"><canvas id="activityChart"></canvas></div>
    </article>
    <article class="panel">
        <div class="panel-head"><div><div class="panel-title">Kontribusi Perangkat</div><div class="panel-sub">Peringkat berdasarkan pendapatan periode ini</div></div></div>
        @if($topDevices->isEmpty())<div class="empty">Belum ada data perangkat.</div>@else
        @if($revenueDevices->isNotEmpty())<div class="chart-wrap" style="height:250px;min-height:250px;margin-bottom:18px;display:flex;align-items:center;justify-content:center"><canvas id="deviceContributionChart" style="max-width:280px;max-height:240px"></canvas></div>@else<div class="empty">Belum ada pendapatan pada periode ini.</div>@endif<div class="device-list">
            @php $maxRevenue = max(1, (int) $topDevices->max('period_revenue')); @endphp
            @foreach($topDevices as $device)
            <div class="device-row"><div class="device-name">{{ $device->computer_name }}@if(filled($device->report_alias))<div class="device-meta">{{ $device->report_alias }}</div>@endif</div><div class="device-value">{{ $money($device->period_revenue) }}</div><div class="bar-track"><div class="bar-fill" style="width:{{ min(100, $device->period_revenue / $maxRevenue * 100) }}%"></div></div><div class="device-meta">{{ number_format($device->period_sessions,0,',','.') }} sesi</div><div class="device-meta" style="text-align:right">{{ $device->is_online ? 'Online' : 'Offline' }}</div></div>
            @endforeach
        </div>@endif
    </article>
</section>

<section class="lower-grid">
    <article class="panel">
        <div class="panel-head"><div><div class="panel-title">Status Perangkat</div><div class="panel-sub">Kondisi koneksi terakhir</div></div></div>
        <div class="status-line"><span><i class="status-dot"></i>Online</span><strong>{{ $onlineCount }}</strong></div>
        <div class="status-line"><span><i class="status-dot offline"></i>Offline / tidak aktif</span><strong>{{ max(0,$deviceCount-$onlineCount) }}</strong></div>
        @if($topDevices->isNotEmpty())
        <div class="table-scroll"><table><thead><tr><th>Perangkat</th><th>Aktivitas terakhir</th><th>Status</th></tr></thead><tbody>
        @foreach($topDevices as $device)<tr><td>{{ $device->computer_name }}@if(filled($device->report_alias))<div class="device-meta">{{ $device->report_alias }}</div>@endif</td><td>{{ $device->last_online ? $device->last_online->diffForHumans() : 'Belum pernah online' }}</td><td><span class="status-pill {{ $device->is_online ? '' : 'failed' }}">{{ $device->is_online ? 'Online' : 'Offline' }}</span></td></tr>@endforeach
        </tbody></table></div>@endif
    </article>
    <article class="panel">
        <div class="panel-head"><div><div class="panel-title">Transaksi Terbaru</div><div class="panel-sub">Pembayaran pada periode terpilih</div></div></div>
        @if($recentTransactions->isEmpty())<div class="empty">Belum ada transaksi pada periode ini.</div>@else
        <div class="table-scroll"><table><thead><tr><th>Perangkat</th><th>Nominal</th><th>Status</th><th>Waktu</th></tr></thead><tbody>
        @foreach($recentTransactions as $transaction)
        <tr><td>{{ $transaction->device?->computer_name ?? '—' }}@if(filled($transaction->device?->report_alias))<div class="device-meta">{{ $transaction->device->report_alias }}</div>@endif</td><td class="{{ ($transaction->status==='PAID' || $transaction->status==='VOUCHER') ? 'money' : '' }}">{{ $money($transaction->amount) }}</td><td><span class="status-pill {{ in_array($transaction->status,['PAID','VOUCHER']) ? '' : ($transaction->status==='SECRET' ? 'secret' : (in_array($transaction->status,['PENDING','CREATING','CREATION_UNKNOWN']) ? 'pending' : 'failed')) }}">{{ $transaction->status }}</span></td><td>{{ $transaction->created_at->format('d M H:i') }}</td></tr>
        @endforeach
        </tbody></table></div>@endif
    </article>
</section>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('activityChart');
    if (!canvas || typeof Chart === 'undefined') return;
    const labels = @json($chartLabels);
    new Chart(canvas, {
        data: {
            labels,
            datasets: [
                {type:'bar',label:'Sesi foto',data:@json($sessionSeries),backgroundColor:'rgba(57,127,162,.18)',borderColor:'#397fa2',borderWidth:1,borderRadius:5,yAxisID:'sessions'},
                {type:'line',label:'Pendapatan',data:@json($revenueSeries),borderColor:'#39977f',backgroundColor:'rgba(57,151,127,.10)',fill:true,tension:.35,pointRadius:2,pointHoverRadius:5,yAxisID:'revenue'}
            ]
        },
        options: {
            responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
            plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,color:'#71808c',font:{size:11}}},tooltip:{callbacks:{label:function(ctx){return ctx.dataset.label+': '+(ctx.dataset.yAxisID==='revenue'?'Rp '+new Intl.NumberFormat('id-ID').format(ctx.raw):ctx.raw+' sesi')}}}},
            scales:{x:{grid:{display:false},ticks:{color:'#82909a',maxTicksLimit:10}},sessions:{beginAtZero:true,position:'left',grid:{color:'#edf1f4'},ticks:{color:'#82909a',precision:0}},revenue:{beginAtZero:true,position:'right',grid:{display:false},ticks:{color:'#82909a',callback:v=>'Rp '+new Intl.NumberFormat('id-ID',{notation:'compact'}).format(v)}}}
        }
    });
    const deviceCanvas = document.getElementById('deviceContributionChart');
    if (deviceCanvas) {
        new Chart(deviceCanvas, {
            type:'doughnut',
            data:{
                labels:@json($revenueDevices->map(fn ($device) => filled($device->report_alias) ? $device->computer_name . ' (' . $device->report_alias . ')' : $device->computer_name)->values()),
                datasets:[{data:@json($revenueDevices->pluck('period_revenue')->values()),backgroundColor:['#39977f','#397fa2','#e39a54','#8274b8','#59a7a0','#d36f72','#7b91a2','#b6a16c'],borderWidth:3,borderColor:'#fff',hoverOffset:7}]
            },
            options:{responsive:true,maintainAspectRatio:false,cutout:'68%',aspectRatio:1,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,padding:12,color:'#71808c',font:{size:10}}},tooltip:{callbacks:{label:function(ctx){return ctx.label+': Rp '+new Intl.NumberFormat('id-ID').format(ctx.raw)}}}}}
        });
    }
});
</script>
@endsection
