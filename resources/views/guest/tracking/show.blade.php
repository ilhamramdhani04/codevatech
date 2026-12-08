@extends('layouts.app')
@section('title', 'Tracking Servis — CODEVA TECH')
@section('content')
@include('service-tracking.assets')
<div class="service-tracking st-customer">
    <div class="st-header">
        <div><h1>Tracking Servis Laptop</h1><p class="st-muted">Pantau progres perbaikan perangkat Anda.</p></div>
        <button type="button" class="btn btn-secondary" data-refresh-tracking>↻ Perbarui sekarang</button>
    </div>
    <div class="st-panel" data-tracking-endpoint="{{ route('tracking.status', ['token' => request()->route('token')]) }}" data-status="{{ $ticket->status }}">
        <div class="st-status-summary">
            <div><span class="st-help">Nomor tiket</span><strong class="st-number">{{ $ticket->nomor_tiket }}</strong></div>
            <span class="st-badge" data-status="{{ $ticket->status }}" data-tracking-status>{{ $ticket->statusLabel() }}</span>
        </div>
        @include('service-tracking.steps')
        <p class="st-step-caption">Tahapan menunjukkan posisi pengerjaan saat ini.</p>
    </div>
    <div class="st-panel">
        <h2>Informasi servis</h2>
        <dl class="st-details">
            <div><dt>Pelanggan</dt><dd>{{ $ticket->nama_pelanggan }}</dd></div>
            <div><dt>Laptop</dt><dd>{{ $ticket->informasi_laptop }}</dd></div>
            <div><dt>Tanggal diterima</dt><dd>{{ $ticket->created_at->format('d M Y, H:i') }} WIB</dd></div>
            <div><dt>Terakhir diperbarui teknisi</dt><dd><time datetime="{{ $ticket->updated_at->toIso8601String() }}" data-tracking-updated>{{ $ticket->updated_at->format('d M Y, H:i') }} WIB</time></dd></div>
            <div class="st-wide"><dt>Catatan pengerjaan terbaru</dt><dd class="st-text" aria-live="polite" data-tracking-note>{{ $ticket->catatan ?: 'Belum ada catatan tambahan dari teknisi.' }}</dd></div>
        </dl>
    </div>
    <p class="st-sync" role="status" aria-live="polite" data-tracking-sync>Pembaruan otomatis setiap 5 detik saat halaman aktif.</p>
    <noscript><p class="st-notice">Aktifkan JavaScript untuk pembaruan otomatis, atau muat ulang halaman untuk melihat status terbaru.</p></noscript>
</div>
@endsection
