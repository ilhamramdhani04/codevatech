<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket', 30)->unique();
            $table->foreignId('teknisi_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('diagnosis_history_id')->nullable()->unique()
                ->constrained('diagnosis_histories')->nullOnDelete();
            $table->string('nama_pelanggan', 100);
            $table->string('informasi_laptop', 150);
            $table->text('keluhan');
            $table->enum('status', [
                'diterima', 'pemeriksaan', 'perbaikan',
                'quality_control', 'siap_diambil', 'diserahkan',
            ])->default('diterima');
            $table->text('catatan')->nullable();
            $table->char('tracking_token_hash', 64)->unique();
            $table->timestamps();
            $table->index(['teknisi_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_tickets');
    }
};
