@extends('layouts.admin')
@section('title', 'Service Tracking — CODEVA TECH')
@section('content')
@include('service-tracking.assets')
<div class="service-tracking">
    <div class="header-title st-header">
        <div>
            <h1>Kelola Service Tracking</h1>
            <p>Kelola tiket dan progres perbaikan pelanggan yang Anda tangani.</p>
        </div>
        <a href="{{ route('teknisi.service.create') }}" class="btn btn-primary">＋ Buat tiket</a>
    </div>

    <div class="st-stats">
        <div class="st-stat"><span>Servis berjalan</span><strong>{{ $counts->except(['siap_diambil', 'diserahkan'])->sum() }}</strong></div>
        <div class="st-stat"><span>Siap diambil</span><strong>{{ $counts->get('siap_diambil', 0) }}</strong></div>
        <div class="st-stat"><span>Sudah diserahkan</span><strong>{{ $counts->get('diserahkan', 0) }}</strong></div>
    </div>

    @include('service-tracking.errors')
    <div class="st-panel">
        <form action="{{ route('teknisi.service.index') }}" method="GET" class="st-filters" role="search">
            <input class="form-control" type="search" name="search" maxlength="150" value="{{ request('search') }}" placeholder="Cari nomor tiket, pelanggan, atau laptop…" aria-label="Cari tiket servis">
            <select class="form-control" name="status" aria-label="Filter status servis">
                <option value="">Semua status</option>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn btn-secondary" type="submit">Cari & Filter</button>
            @if(request()->filled('search') || request()->filled('status'))
                <a href="{{ route('teknisi.service.index') }}" class="btn btn-secondary">Reset</a>
            @endif
        </form>
        <div class="table-responsive">
            <table class="st-ticket-table">
                <thead><tr><th>Tiket / Diterima</th><th>Pelanggan</th><th>Laptop</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td data-label="Tiket"><div><div class="st-number">{{ $ticket->nomor_tiket }}</div><span class="st-help">{{ $ticket->created_at->format('d M Y, H:i') }} WIB</span></div></td>
                            <td data-label="Pelanggan">{{ $ticket->nama_pelanggan }}</td>
                            <td data-label="Laptop">{{ $ticket->informasi_laptop }}</td>
                            <td data-label="Status"><span class="st-badge" data-status="{{ $ticket->status }}">{{ $ticket->statusLabel() }}</span></td>
                            <td data-label="Aksi"><a href="{{ route('teknisi.service.show', $ticket) }}" class="btn btn-secondary" style="padding: .35rem .75rem; font-size: .8rem;">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="st-empty">
                            <strong>{{ request()->filled('search') || request()->filled('status') ? 'Tidak ada tiket yang cocok.' : 'Belum ada tiket servis.' }}</strong>
                            <p>{{ request()->filled('search') || request()->filled('status') ? 'Coba ubah kata pencarian atau filter status.' : 'Buat tiket pertama saat menerima laptop pelanggan.' }}</p>
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $tickets->links() }}
    </div>
</div>
@endsection
