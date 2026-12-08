@extends('layouts.admin')
@section('title', 'Buat Tiket Servis — CODEVA TECH')
@section('content')
@include('service-tracking.assets')
<div class="service-tracking">
    <div class="header-title st-header">
        <div><h1>Buat Tiket Servis</h1><p>Catat penerimaan laptop dan berikan akses tracking kepada pelanggan.</p></div>
        <a href="{{ route('teknisi.service.index') }}" class="btn btn-secondary">← Kembali</a>
    </div>
    <div class="st-grid">
        <div class="st-panel">
            @include('service-tracking.errors')
            @if($diagnosis)
                <div class="st-notice">Dari <a href="{{ route('teknisi.riwayat.show', $diagnosis) }}">diagnosis #{{ $diagnosis->id }}</a>. Periksa kembali data penerimaan sebelum menyimpan.</div>
            @endif
            <form action="{{ route('teknisi.service.store') }}" method="POST" data-service-confirm="Buat tiket servis?">
                @csrf
                @if($diagnosis)
                    <input type="hidden" name="diagnosis_history_id" value="{{ $diagnosis->id }}">
                @endif
                <div class="form-group">
                    <label for="nama_pelanggan">Nama pelanggan <span aria-hidden="true">*</span></label>
                    <input class="form-control" id="nama_pelanggan" name="nama_pelanggan" value="{{ old('nama_pelanggan', $diagnosis?->nama_pengguna) }}" maxlength="100" autocomplete="name" required>
                </div>
                <div class="form-group">
                    <label for="informasi_laptop">Informasi laptop <span aria-hidden="true">*</span></label>
                    <input class="form-control" id="informasi_laptop" name="informasi_laptop" value="{{ old('informasi_laptop', $diagnosis?->laptop_display) }}" maxlength="150" placeholder="Contoh: ASUS VivoBook 14 A1404" required>
                    <span class="st-help">Tuliskan merek dan model laptop yang diterima.</span>
                </div>
                <div class="form-group">
                    <label for="keluhan">Keluhan pelanggan <span aria-hidden="true">*</span></label>
                    <textarea class="form-control" id="keluhan" name="keluhan" rows="4" maxlength="5000" required>{{ old('keluhan', $diagnosis?->diagnosisGejala->map(fn($item) => $item->gejala?->nama_gejala)->filter()->implode("\n")) }}</textarea>
                </div>
                <div class="form-group">
                    <label for="catatan">Catatan untuk pelanggan</label>
                    <textarea class="form-control" id="catatan" name="catatan" rows="3" maxlength="2000" placeholder="Contoh: Laptop sudah diterima dan akan diperiksa teknisi.">{{ old('catatan') }}</textarea>
                    <span class="st-help">Catatan ini tampil di halaman tracking pelanggan.</span>
                </div>
                <div class="st-actions"><button class="btn btn-primary" type="submit">Buat tiket</button><a href="{{ route('teknisi.service.index') }}" class="btn btn-secondary">Batal</a></div>
            </form>
        </div>
        <aside class="st-panel">
            <h2>Penerimaan servis</h2>
            <p class="st-muted">Tiket baru dimulai dari status <strong>Laptop diterima</strong>. Perbarui status saat pekerjaan berlanjut hingga laptop diserahkan.</p>
            <p class="st-help" style="margin-top: 1rem;">Setelah tiket dibuat, salin tautan tracking dari halaman detail untuk pelanggan.</p>
            @unless($diagnosis)
                <div class="st-notice" style="margin-top: 1.25rem; margin-bottom: 0;">Sudah ada hasil diagnosis? Buka <a href="{{ route('teknisi.riwayat.index') }}">Riwayat Diagnosis</a>, pilih detail, lalu tekan Buat tiket servis.</div>
            @endunless
        </aside>
    </div>
</div>
@endsection
