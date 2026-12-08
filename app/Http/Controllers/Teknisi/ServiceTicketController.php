<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Models\DiagnosisHistory;
use App\Models\ServiceTicket;
use App\Traits\LogsActivity;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceTicketController extends Controller
{
    use LogsActivity;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(array_keys(ServiceTicket::STATUSES))],
        ]);

        $query = $request->user()->serviceTickets();
        if (! empty($filters['search'])) {
            $query->where(function ($query) use ($filters) {
                foreach (['nomor_tiket', 'nama_pelanggan', 'informasi_laptop'] as $column) {
                    $query->orWhere($column, 'like', '%'.$filters['search'].'%');
                }
            });
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $tickets = $query->latest('id')->paginate(15)->withQueryString();
        $counts = $request->user()->serviceTickets()
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('teknisi.service.index', [
            'tickets' => $tickets, 'counts' => $counts, 'statuses' => ServiceTicket::STATUSES,
        ]);
    }

    public function create(Request $request)
    {
        $validated = $request->validate(['diagnosis_history_id' => ['nullable', 'integer']]);
        $diagnosis = null;

        if (! empty($validated['diagnosis_history_id'])) {
            $diagnosis = DiagnosisHistory::with(['brand', 'laptopModel', 'diagnosisGejala.gejala', 'serviceTicket'])
                ->findOrFail($validated['diagnosis_history_id']);

            if ($diagnosis->serviceTicket) {
                if ($diagnosis->serviceTicket->teknisi_id === $request->user()->id) {
                    return redirect()->route('teknisi.service.show', $diagnosis->serviceTicket)
                        ->with('error', 'Diagnosis ini sudah memiliki tiket servis.');
                }

                return redirect()->route('teknisi.riwayat.show', $diagnosis)
                    ->with('error', 'Diagnosis ini sudah dibuatkan tiket oleh teknisi lain.');
            }
        }

        return view('teknisi.service.create', compact('diagnosis'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'diagnosis_history_id' => [
                'nullable', 'integer',
                Rule::exists('diagnosis_histories', 'id')->whereNull('deleted_at'),
                Rule::unique('service_tickets', 'diagnosis_history_id'),
            ],
            'nama_pelanggan' => ['required', 'string', 'max:100'],
            'informasi_laptop' => ['required', 'string', 'max:150'],
            'keluhan' => ['required', 'string', 'max:5000'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'diagnosis_history_id.unique' => 'Diagnosis ini sudah memiliki tiket servis.',
            'diagnosis_history_id.exists' => 'Diagnosis tidak ditemukan atau sudah dihapus.',
        ]);

        try {
            $ticket = DB::transaction(function () use ($validated, $request) {
                $ticket = ServiceTicket::create([
                    ...$validated,
                    'teknisi_id' => $request->user()->id,
                ]);
                $this->logActivity('created', $ticket, 'Membuat tiket servis '.$ticket->nomor_tiket);

                return $ticket;
            });
        } catch (QueryException $exception) {
            // The unique FK also covers two simultaneous conversions of one diagnosis.
            if (! empty($validated['diagnosis_history_id']) && ServiceTicket::where(
                'diagnosis_history_id', $validated['diagnosis_history_id']
            )->exists()) {
                throw ValidationException::withMessages([
                    'diagnosis_history_id' => 'Diagnosis ini sudah memiliki tiket servis.',
                ]);
            }
            throw $exception;
        }

        return redirect()->route('teknisi.service.show', $ticket)
            ->with('success', 'Tiket berhasil dibuat. Salin tautan tracking untuk pelanggan.');
    }

    public function show(Request $request, ServiceTicket $ticket)
    {
        abort_unless($ticket->teknisi_id === $request->user()->id, 403);
        $ticket->load('diagnosisHistory');

        return view('teknisi.service.show', [
            'ticket' => $ticket, 'statuses' => ServiceTicket::STATUSES,
        ]);
    }

    public function update(Request $request, ServiceTicket $ticket)
    {
        abort_unless($ticket->teknisi_id === $request->user()->id, 403);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(ServiceTicket::STATUSES))],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'revision' => ['required', 'string', 'size:64'],
        ]);

        DB::transaction(function () use ($ticket, $validated) {
            $locked = ServiceTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! hash_equals($locked->revision(), $validated['revision'])) {
                throw ValidationException::withMessages([
                    'status' => 'Tiket sudah diperbarui dari halaman lain. Muat ulang halaman sebelum menyimpan.',
                ]);
            }
            if ($locked->status === 'diserahkan') {
                throw ValidationException::withMessages(['status' => 'Tiket sudah ditutup karena laptop telah diserahkan.']);
            }
            if (! $locked->canTransitionTo($validated['status'])) {
                throw ValidationException::withMessages([
                    'status' => 'Ikuti urutan pengerjaan. Dari Quality Control, tiket dapat kembali ke Dalam perbaikan.',
                ]);
            }

            $before = $locked->only(['status', 'catatan']);
            $locked->fill(['status' => $validated['status'], 'catatan' => $validated['catatan'] ?? null]);
            if ($locked->isDirty()) {
                $locked->save();
                $this->logActivity('updated', $locked, 'Memperbarui pengerjaan '.$locked->nomor_tiket, [
                    'before' => $before, 'after' => $locked->only(['status', 'catatan']),
                ]);
            }
        });

        return redirect()->route('teknisi.service.show', $ticket)
            ->with('success', 'Pengerjaan servis berhasil diperbarui.');
    }
}
