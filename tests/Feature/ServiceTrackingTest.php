<?php

namespace Tests\Feature;

use App\Models\DiagnosisGejala;
use App\Models\DiagnosisHistory;
use App\Models\Gejala;
use App\Models\ServiceTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(?User $technician = null, array $attributes = []): ServiceTicket
    {
        return ServiceTicket::create([
            'teknisi_id' => ($technician ?? User::factory()->create(['role' => 'teknisi']))->id,
            'nama_pelanggan' => 'Andi Pelanggan',
            'informasi_laptop' => 'ASUS VivoBook 14',
            'keluhan' => 'Laptop tidak menyala.',
            ...$attributes,
        ]);
    }

    private function payload(array $attributes = []): array
    {
        return [
            'nama_pelanggan' => 'Budi Pelanggan',
            'informasi_laptop' => 'Lenovo ThinkPad T14',
            'keluhan' => 'Layar berkedip saat digunakan.',
            'catatan' => 'Laptop diterima untuk pemeriksaan.',
            ...$attributes,
        ];
    }

    private function updateTicket(ServiceTicket $ticket, string $status, ?string $note = null)
    {
        return $this->from(route('teknisi.service.show', $ticket))
            ->patch(route('teknisi.service.update', $ticket), [
                'status' => $status,
                'catatan' => $note,
                'revision' => $ticket->fresh()->revision(),
            ]);
    }

    public function test_only_technicians_can_access_ticket_management(): void
    {
        $ticket = $this->ticket();
        $this->get('/teknisi/service')->assertRedirect('/admin/login');
        $this->post('/teknisi/service', $this->payload())->assertRedirect('/admin/login');
        $this->patch('/teknisi/service/'.$ticket->id, ['status' => 'pemeriksaan'])
            ->assertRedirect('/admin/login');

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/teknisi/service')->assertForbidden();
        $this->get('/teknisi/service/create')->assertForbidden();
        $this->get('/teknisi/service/'.$ticket->id)->assertForbidden();
        $this->post('/teknisi/service', $this->payload())->assertForbidden();
        $this->patch('/teknisi/service/'.$ticket->id, ['status' => 'pemeriksaan'])->assertForbidden();
        $this->assertDatabaseCount('service_tickets', 1);
    }

    public function test_technician_can_create_manual_ticket_and_copy_a_stable_private_link(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $other = User::factory()->create(['role' => 'teknisi']);
        $this->actingAs($technician);
        $this->get('/teknisi/service')->assertOk()->assertSee('Belum ada tiket servis.');
        $this->get('/teknisi/service/create')->assertOk()->assertSee('Buat Tiket Servis');

        $response = $this->post('/teknisi/service', $this->payload([
            'teknisi_id' => $other->id, 'status' => 'diserahkan', 'nomor_tiket' => 'SPOOFED',
        ]));
        $ticket = ServiceTicket::sole();
        $response->assertRedirect(route('teknisi.service.show', $ticket))->assertSessionHas('success');
        $this->assertSame($technician->id, $ticket->teknisi_id);
        $this->assertSame('diterima', $ticket->status);
        $this->assertNull($ticket->diagnosis_history_id);
        $this->assertStringStartsWith('SVC-', $ticket->nomor_tiket);
        $this->assertSame(hash('sha256', $ticket->trackingToken()), $ticket->tracking_token_hash);
        $this->assertNotSame($ticket->trackingToken(), $ticket->tracking_token_hash);
        $this->assertArrayNotHasKey('tracking_token_hash', $ticket->toArray());
        $this->assertSame($ticket->trackingUrl(), $ticket->fresh()->trackingUrl());
        $this->get(route('teknisi.service.show', $ticket))->assertOk()
            ->assertSee('Salin tautan')->assertSee($ticket->trackingUrl());
        $this->assertDatabaseHas('activity_logs', ['model_type' => ServiceTicket::class, 'model_id' => $ticket->id, 'action' => 'created']);
        $this->assertDatabaseMissing('activity_logs', ['description' => $ticket->trackingToken()]);
    }

    public function test_ticket_validation_rejects_empty_data_without_writing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'teknisi']))
            ->from('/teknisi/service/create')->post('/teknisi/service', [])
            ->assertRedirect('/teknisi/service/create')
            ->assertSessionHasErrors(['nama_pelanggan', 'informasi_laptop', 'keluhan']);
        $this->assertDatabaseCount('service_tickets', 0);
        $this->assertDatabaseCount('activity_logs', 0);
        $this->get('/teknisi/service/create')->assertOk()->assertSee('Data belum dapat disimpan.');
    }

    public function test_diagnosis_prefills_the_form_and_can_only_be_converted_once(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $diagnosis = DiagnosisHistory::create([
            'nama_pengguna' => 'Dewi Diagnosis', 'tanggal_diagnosis' => now(),
            'laptop_info_manual' => 'Acer Aspire 5',
        ]);
        $symptom = Gejala::create(['kode_gejala' => 'G99', 'nama_gejala' => 'Laptop mati mendadak']);
        DiagnosisGejala::create(['diagnosis_history_id' => $diagnosis->id, 'gejala_id' => $symptom->id]);
        $this->actingAs($technician);
        $this->get('/teknisi/riwayat/'.$diagnosis->id)->assertOk()->assertSee('Buat tiket servis');
        $this->get('/teknisi/service/create?diagnosis_history_id='.$diagnosis->id)
            ->assertOk()->assertSee('Dewi Diagnosis')->assertSee('Acer Aspire 5')->assertSee('Laptop mati mendadak');
        $this->post('/teknisi/service', $this->payload(['diagnosis_history_id' => $diagnosis->id]))
            ->assertSessionHasNoErrors();
        $ticket = ServiceTicket::sole();
        $this->assertSame($diagnosis->id, $ticket->diagnosis_history_id);
        $this->get('/teknisi/riwayat/'.$diagnosis->id)->assertOk()->assertSee('Lihat tiket servis');
        $this->get('/teknisi/service/create?diagnosis_history_id='.$diagnosis->id)
            ->assertRedirect(route('teknisi.service.show', $ticket));
        $this->post('/teknisi/service', $this->payload(['diagnosis_history_id' => $diagnosis->id]))
            ->assertSessionHasErrors('diagnosis_history_id');
        $this->assertDatabaseCount('service_tickets', 1);

        $this->actingAs(User::factory()->create(['role' => 'teknisi']));
        $this->get('/teknisi/service/create?diagnosis_history_id='.$diagnosis->id)
            ->assertRedirect(route('teknisi.riwayat.show', $diagnosis));
    }

    public function test_deleted_or_missing_diagnosis_is_rejected_and_multiple_manual_tickets_are_allowed(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $diagnosis = DiagnosisHistory::create(['tanggal_diagnosis' => now()]);
        $diagnosis->delete();
        $this->actingAs($technician);
        foreach ([$diagnosis->id, 999] as $id) {
            $this->get('/teknisi/service/create?diagnosis_history_id='.$id)->assertNotFound();
            $this->post('/teknisi/service', $this->payload(['diagnosis_history_id' => $id]))
                ->assertSessionHasErrors('diagnosis_history_id');
        }
        $this->post('/teknisi/service', $this->payload())->assertSessionHasNoErrors();
        $this->post('/teknisi/service', $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('service_tickets', 2);
    }

    public function test_technicians_only_see_and_update_their_own_tickets(): void
    {
        $owner = User::factory()->create(['role' => 'teknisi']);
        $own = $this->ticket($owner);
        $other = $this->ticket(null, ['nama_pelanggan' => 'Pelanggan Teknisi Lain']);
        $this->actingAs($owner);
        $this->get('/teknisi/service')->assertOk()->assertSee($own->nomor_tiket)->assertDontSee($other->nomor_tiket);
        $this->get('/teknisi/service/'.$other->id)->assertForbidden();
        $this->updateTicket($other, 'pemeriksaan')->assertForbidden();
        $this->assertSame('diterima', $other->fresh()->status);
        $this->get('/teknisi/service?search=tidak-ada')->assertOk()->assertDontSee($own->nomor_tiket);
        $this->get('/teknisi/service?status=quality_control')->assertOk()->assertDontSee($own->nomor_tiket);
        $this->get('/teknisi/service?search=Andi&status=diterima')->assertOk()->assertSee($own->nomor_tiket);
    }

    public function test_repair_follows_all_stages_allows_qc_rework_and_closes_after_handover(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $ticket = $this->ticket($technician);
        $this->actingAs($technician);
        foreach (['pemeriksaan', 'perbaikan', 'quality_control', 'perbaikan', 'quality_control', 'siap_diambil', 'diserahkan'] as $status) {
            $this->updateTicket($ticket, $status, 'Catatan '.$status)
                ->assertRedirect(route('teknisi.service.show', $ticket))->assertSessionHasNoErrors();
            $this->assertSame($status, $ticket->fresh()->status);
        }
        $this->get(route('teknisi.service.show', $ticket))->assertOk()
            ->assertSee('Tiket ini telah ditutup.')->assertDontSee('name="status"', false);
        $this->updateTicket($ticket, 'perbaikan', 'Buka kembali')->assertSessionHasErrors('status');
        $this->assertSame('diserahkan', $ticket->fresh()->status);
        $this->assertDatabaseCount('activity_logs', 7);
    }

    public function test_invalid_skipped_and_backward_status_changes_are_rejected(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $ticket = $this->ticket($technician);
        $this->actingAs($technician);
        foreach (['siap_diambil', 'quality_control', 'menunggu_persetujuan', 'not-a-status'] as $status) {
            $this->updateTicket($ticket, $status)->assertSessionHasErrors('status');
        }
        $this->updateTicket($ticket, 'pemeriksaan')->assertSessionHasNoErrors();
        $this->updateTicket($ticket, 'diterima')->assertSessionHasErrors('status');
        $this->assertSame('pemeriksaan', $ticket->fresh()->status);
    }

    public function test_stale_form_cannot_overwrite_a_newer_update(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $ticket = $this->ticket($technician);
        $revision = $ticket->revision();
        $this->actingAs($technician);
        $this->updateTicket($ticket, 'diterima', 'Catatan dari tab pertama')->assertSessionHasNoErrors();
        $this->patch(route('teknisi.service.update', $ticket), [
            'status' => 'pemeriksaan', 'catatan' => 'Catatan lama', 'revision' => $revision,
        ])->assertSessionHasErrors('status');
        $this->assertSame('Catatan dari tab pertama', $ticket->fresh()->catatan);
        $this->assertSame('diterima', $ticket->fresh()->status);
    }

    public function test_guest_tracking_is_private_read_only_and_returns_only_public_status_fields(): void
    {
        $ticket = $this->ticket(null, ['catatan' => '<script>alert("test")</script>']);
        $response = $this->get($ticket->trackingUrl());
        $response->assertOk()->assertSee('Tracking Servis Laptop')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("test")</script>', false)
            ->assertDontSee('tracking_token_hash')->assertDontSee($ticket->keluhan)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $url = route('tracking.status', ['token' => $ticket->trackingToken()]);
        $this->getJson($url)->assertOk()->assertExactJson([
            'status' => 'diterima', 'status_label' => 'Laptop diterima',
            'catatan' => $ticket->catatan, 'updated_at' => $ticket->updated_at->toIso8601String(),
        ])->assertHeader('Referrer-Policy', 'no-referrer');
        $this->patch($ticket->trackingUrl(), ['status' => 'diserahkan'])->assertStatus(405);
        foreach ([$ticket->id, $ticket->nomor_tiket, $ticket->tracking_token_hash, str_repeat('0', 64)] as $invalid) {
            $this->get('/tracking/'.$invalid)->assertNotFound();
            $this->getJson('/tracking/'.$invalid.'/status')->assertNotFound();
        }
    }

    public function test_polling_reads_the_latest_saved_status_and_has_a_separate_rate_limit(): void
    {
        $ticket = $this->ticket();
        $url = route('tracking.status', ['token' => $ticket->trackingToken()]);
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'diterima');
        $ticket->update(['status' => 'quality_control', 'catatan' => 'Pengujian keyboard.']);
        for ($request = 1; $request < 60; $request++) {
            $this->getJson($url)->assertOk()->assertJsonPath('status', 'quality_control');
        }
        $this->getJson($url)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_ticket_preserves_intake_data_when_source_diagnosis_is_deleted(): void
    {
        $diagnosis = DiagnosisHistory::create(['tanggal_diagnosis' => now()]);
        $ticket = $this->ticket(null, ['diagnosis_history_id' => $diagnosis->id]);
        $diagnosis->delete();
        $this->assertSame($diagnosis->id, $ticket->fresh()->diagnosisHistory->id);
        $diagnosis->forceDelete();
        $this->assertNull($ticket->fresh()->diagnosis_history_id);
        $this->assertSame('ASUS VivoBook 14', $ticket->fresh()->informasi_laptop);
        $this->get($ticket->trackingUrl())->assertOk();
    }

    public function test_admin_gets_a_clear_error_when_deleting_a_technician_with_tickets(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $ticket = $this->ticket($technician);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from('/admin/users')->delete('/admin/users/'.$technician->id)
            ->assertRedirect('/admin/users')->assertSessionHas('error');
        $this->assertModelExists($technician);
        $this->assertModelExists($ticket);
    }
}
