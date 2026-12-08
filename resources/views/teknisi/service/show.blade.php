@extends('layouts.admin')
@section('title', 'Detail Tiket Servis — CODEVA TECH')
@section('content')
@include('service-tracking.assets')
<div class="service-tracking">
    <div class="header-title st-header">
        <div><h1>Detail Tiket Servis</h1><p class="st-number">{{ $ticket->nomor_tiket }}</p></div>
        <a href="{{ route('teknisi.service.index') }}" class="btn btn-secondary">← Daftar tiket</a>
    </div>
    <div class="st-panel">
        <div class="st-status-summary"><h2 style="margin: 0;">Progres perbaikan</h2><span class="st-badge" data-status="{{ $ticket->status }}">{{ $ticket->statusLabel() }}</span></div>
        @include('service-tracking.steps')
        <p class="st-step-caption">Terakhir diperbarui {{ $ticket->updated_at->format('d M Y, H:i') }} WIB</p>
    </div>
    <div class="st-grid">
        <div>
            <div class="st-panel">
                <h2>Informasi penerimaan</h2>
                <dl class="st-details">
                    <div><dt>Pelanggan</dt><dd>{{ $ticket->nama_pelanggan }}</dd></div>
                    <div><dt>Laptop</dt><dd>{{ $ticket->informasi_laptop }}</dd></div>
                    <div><dt>Tanggal diterima</dt><dd>{{ $ticket->created_at->format('d M Y, H:i') }} WIB</dd></div>
                    <div><dt>Sumber tiket</dt><dd>
                        @if($ticket->diagnosisHistory && ! $ticket->diagnosisHistory->trashed())
                            <a href="{{ route('teknisi.riwayat.show', $ticket->diagnosisHistory) }}" style="color: var(--primary);">Diagnosis #{{ $ticket->diagnosis_history_id }}</a>
                        @elseif($ticket->diagnosisHistory)
                            Diagnosis #{{ $ticket->diagnosis_history_id }} (diarsipkan)
                        @else
                            Input manual
                        @endif
                    </dd></div>
                    <div class="st-wide"><dt>Keluhan</dt><dd class="st-text">{{ $ticket->keluhan }}</dd></div>
                    <div class="st-wide"><dt>Catatan untuk pelanggan</dt><dd class="st-text">{{ $ticket->catatan ?: 'Belum ada catatan tambahan.' }}</dd></div>
                </dl>
            </div>
            <div class="st-panel">
                <h2>Bagikan tracking</h2>
                <label for="tracking-url" class="st-help" style="margin-bottom: .6rem;">Salin tautan ini dan berikan hanya kepada pelanggan pemilik perangkat.</label>
                <div class="st-copy-row">
                    <input id="tracking-url" class="form-control" type="text" value="{{ $ticket->trackingUrl() }}" readonly spellcheck="false" autocomplete="off">
                    <button class="btn btn-primary" type="button" data-copy-tracking>Salin tautan</button>
                    <a href="{{ $ticket->trackingUrl() }}" class="btn btn-secondary" target="_blank" rel="noopener noreferrer">Buka ↗</a>
                </div>
            </div>
        </div>
        <div class="st-panel">
            <h2>Update pengerjaan</h2>
            @include('service-tracking.errors')
            @if($ticket->status === 'diserahkan')
                <div class="st-notice" style="margin-bottom: 0;">Laptop sudah diserahkan kepada pelanggan. Tiket ini telah ditutup.</div>
            @else
                <form action="{{ route('teknisi.service.update', $ticket) }}" method="POST" data-service-confirm="Simpan pengerjaan?">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $ticket->revision() }}">
                    <div class="form-group">
                        <label for="status">Status pengerjaan</label>
                        <select id="status" name="status" class="form-control" required>
                            @foreach($ticket->availableStatuses() as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $ticket->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="st-help">Status mengikuti tahapan pengerjaan. QC yang belum lolos dapat kembali ke Dalam perbaikan.</span>
                    </div>
                    <div class="form-group">
                        <label for="catatan">Catatan untuk pelanggan</label>
                        <textarea id="catatan" name="catatan" class="form-control" rows="5" maxlength="2000">{{ old('catatan', $ticket->catatan) }}</textarea>
                        <span class="st-help">Tulis penjelasan singkat yang dapat dibaca pelanggan.</span>
                    </div>
                    <button class="btn btn-primary" type="submit">Simpan pengerjaan</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
