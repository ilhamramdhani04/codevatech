<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceTicket extends Model
{
    public const STATUSES = [
        'diterima' => 'Laptop diterima',
        'pemeriksaan' => 'Dalam pemeriksaan',
        'perbaikan' => 'Dalam perbaikan',
        'quality_control' => 'Quality Control',
        'siap_diambil' => 'Siap diambil',
        'diserahkan' => 'Diserahkan',
    ];

    private const TRANSITIONS = [
        'diterima' => ['pemeriksaan'],
        'pemeriksaan' => ['perbaikan'],
        'perbaikan' => ['quality_control'],
        'quality_control' => ['perbaikan', 'siap_diambil'],
        'siap_diambil' => ['diserahkan'],
        'diserahkan' => [],
    ];

    protected $fillable = [
        'teknisi_id', 'diagnosis_history_id', 'nama_pelanggan',
        'informasi_laptop', 'keluhan', 'status', 'catatan',
    ];

    protected $hidden = ['tracking_token_hash'];

    protected function casts(): array
    {
        return ['teknisi_id' => 'integer', 'diagnosis_history_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $ticket) {
            $ticket->nomor_tiket = 'SVC-'.Str::ulid();
            $ticket->status = 'diterima';
            $ticket->tracking_token_hash = hash('sha256', $ticket->trackingToken());
        });
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teknisi_id');
    }

    public function diagnosisHistory(): BelongsTo
    {
        return $this->belongsTo(DiagnosisHistory::class)->withTrashed();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status];
    }

    public function availableStatuses(): array
    {
        return array_intersect_key(self::STATUSES, array_flip([
            $this->status, ...self::TRANSITIONS[$this->status],
        ]));
    }

    public function canTransitionTo(string $status): bool
    {
        return $status === $this->status || in_array($status, self::TRANSITIONS[$this->status], true);
    }

    public function revision(): string
    {
        return hash('sha256', json_encode([
            $this->status, $this->catatan, $this->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    public function trackingToken(): string
    {
        // Keyed derivation lets the technician copy the same link again;
        // only its hash is stored, without adding an encrypted-token column.
        return hash_hmac('sha256', 'service-tracking:'.$this->nomor_tiket, config('app.key'));
    }

    public function trackingUrl(): string
    {
        return route('tracking.show', ['token' => $this->trackingToken()]);
    }
}
