@extends('layouts.admin')
@section('title', 'Uji DOKU SNAP QRIS')
@section('content')
<div style="max-width:760px;margin:50px auto;padding:28px;border:1px solid rgba(255,255,255,.1);border-radius:16px;background:#141416">
    <h1>DOKU SNAP QRIS Test</h1>
    <p style="color:#aaa">Invoice: {{ $transaction->merchant_reference }}</p>
    <h2>Rp {{ number_format($transaction->amount, 0, ',', '.') }}</h2>
    <p><strong>Status:</strong> <span id="payment-status">{{ $transaction->status }}</span></p>
    <p style="color:#aaa">QRIS content (payload):</p>
    <textarea readonly style="width:100%;min-height:130px;box-sizing:border-box;background:#0e0e10;color:#fff;padding:12px">{{ $transaction->qr_content }}</textarea>
    <p style="color:#aaa">QRIS di atas adalah payload mentah. Aplikasi desktop Phomoria akan merender payload ini menjadi gambar QR di dalam popup.</p>
    <a href="{{ route('admin.doku.index') }}" style="color:#aaa">← Kembali ke konfigurasi</a>
</div>
@endsection
@section('scripts')
<script>
const statusNode=document.getElementById('payment-status');
const statusUrl=@json(route('admin.doku.status',$transaction->public_id));
async function refreshStatus(){
    try{
        const response=await fetch(statusUrl,{headers:{'Accept':'application/json'}});
        const data=await response.json();
        statusNode.textContent=data.status;
        if(['PAID','EXPIRED','CANCELLED','FAILED'].includes(data.status))return;
    }catch(e){}
    setTimeout(refreshStatus,10000);
}
if(@json($transaction->status)==='PENDING')setTimeout(refreshStatus,10000);
</script>
@endsection
