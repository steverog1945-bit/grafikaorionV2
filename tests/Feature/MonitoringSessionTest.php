<?php

namespace Tests\Feature;

use App\Models\MonitoringAgent;
use App\Models\MonitoringMachine;
use App\Models\Role;
use App\Models\User;
use App\Services\MonitoringCetakEtaService;
use App\Services\MonitoringCetakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sesi cetak per job_id, progres counter vs perkiraan, routing printer aman,
 * dan idempotensi event — perbaikan dari audit Monitoring Cetak.
 */
class MonitoringSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idMesinA;

    private int $idMesinB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        config()->set('monitoring_cetak.enabled', true);
        Cache::forget(MonitoringCetakEtaService::CACHE_KEY);

        $erpA = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN A', 'tipe_mesin' => 'Digital']);
        $erpB = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN B', 'tipe_mesin' => 'Digital']);

        $this->idMesinA = MonitoringMachine::create([
            'id_mesin' => $erpA, 'nama_mesin' => 'MESIN A', 'tipe_mesin' => 'Digital',
            'software' => 'other', 'printer_name' => 'PRINTER-A', 'aktif' => true,
        ])->id;
        $this->idMesinB = MonitoringMachine::create([
            'id_mesin' => $erpB, 'nama_mesin' => 'MESIN B', 'tipe_mesin' => 'Digital',
            'software' => 'other', 'printer_name' => 'PRINTER-B', 'aktif' => true,
        ])->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buatAgent(int $idMesin, string $nama, string $token, ?string $lastSeen = null): MonitoringAgent
    {
        $agent = MonitoringAgent::create([
            'monitoring_mesin_id' => $idMesin,
            'nama' => $nama,
            'token_hash' => hash('sha256', $token),
            'aktif' => true,
        ]);
        if ($lastSeen !== null) {
            $agent->forceFill(['last_seen_at' => Carbon::parse($lastSeen)])->save();
        }

        return $agent;
    }

    private function agentPost(array $body, string $token): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/monitoring-cetak/agent/event', $body, ['X-Agent-Token' => $token]);
    }

    private function ping(string $token): void
    {
        $this->postJson('/api/monitoring-cetak/agent/ping', [], ['X-Agent-Token' => $token])->assertOk();
    }

    private function stateMesinA(): array
    {
        return app(MonitoringCetakService::class)->liveStates()
            ->firstWhere('id', $this->idMesinA);
    }

    public function test_completed_job_pertama_tidak_menutup_sesi_job_kedua(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'A-1', 'doc_name' => 'Dokumen A.pdf'], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:05:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'B-1', 'doc_name' => 'Dokumen B.pdf'], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:10:00'));
        $this->agentPost(['event' => 'completed', 'job_id' => 'A-1', 'doc_name' => 'Dokumen A.pdf'], 'token-a')->assertOk();
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state'], 'job B masih berjalan walau job A selesai');
        $this->assertSame('Dokumen B.pdf', $s['current_doc']);
    }

    public function test_progress_counter_memberi_persen_dan_eta_berjangkar_ke_laporan(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'P-1', 'doc_name' => 'Buku.pdf', 'pages_total' => 10, 'pages_done' => 0], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:05:00'));
        $this->agentPost(['event' => 'progress', 'job_id' => 'P-1', 'doc_name' => 'Buku.pdf', 'pages_total' => 10, 'pages_done' => 5], 'token-a')->assertOk();

        // 4 menit sesudah laporan terakhir, agent masih ping: ETA selesai
        // harus tetap 09:10 (jangkar laporan 09:05 + sisa 300 dtk), bukan
        // bergeser maju mengikuti now().
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:09:00'));
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertSame(50, $s['progres']);
        $this->assertNull($s['progres_perkiraan']);
        $this->assertSame('09:10', $s['eta']['eta_selesai_fmt']);
    }

    public function test_tanpa_counter_progres_null_dan_perkiraan_eta_muncul(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        // Histori: 3 job @600 dtk pada mesin yang sama (median 600, basis mesin).
        foreach (['H-1', 'H-2', 'H-3'] as $i => $job) {
            $mulai = Carbon::parse('2026-12-14 0' . $i . ':00:00');
            Carbon::setTestNow($mulai);
            $this->agentPost(['event' => 'started', 'job_id' => $job, 'doc_name' => 'Histori.pdf'], 'token-a')->assertOk();
            Carbon::setTestNow($mulai->copy()->addMinutes(10));
            $this->agentPost(['event' => 'completed', 'job_id' => $job, 'doc_name' => 'Histori.pdf'], 'token-a')->assertOk();
        }

        // Job berjalan tanpa event progress sama sekali (agent lama/RIP):
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:58:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'NOW-1', 'doc_name' => 'Tanpa Counter.pdf', 'pages_total' => 1, 'pages_done' => 0], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertNull($s['progres'], 'tidak ada counter terkonfirmasi — jangan tampilkan 0%');
        $this->assertSame(120, $s['berjalan_detik']);
        $this->assertSame(20, $s['progres_perkiraan'], '120 / (120 + sisa 480) dari median 600 dtk');
        $this->assertSame('mesin', $s['eta']['eta_basis']);
        $this->assertSame('sedang', $s['eta']['eta_akurasi']);
    }

    public function test_sesi_tetap_printing_saat_agent_putus_dengan_tanda_stale(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'S-1', 'doc_name' => 'Panjang.pdf', 'pages_total' => 100], 'token-a')->assertOk();
        // Agent tidak ping lagi setelah 09:00; sekarang 09:30 (offline >2 mnt).
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:30:00'));

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertFalse($s['agent_online']);
        $this->assertTrue($s['session_stale']);
        $this->assertSame('Panjang.pdf', $s['current_doc']);
    }

    public function test_progress_tanpa_started_membuka_sesi(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'progress', 'job_id' => 'P-9', 'doc_name' => 'Hanya Progress.pdf', 'pages_total' => 10, 'pages_done' => 5], 'token-a')->assertOk();
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertSame('Hanya Progress.pdf', $s['current_doc']);
        $this->assertSame(50, $s['progres']);
    }

    public function test_routing_printer_mesin_lain_ditolak_dan_sufiks_jobid_diterima(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        // Printer terdaftar untuk MESIN B disebut oleh token MESIN A: tolak.
        $this->agentPost(['event' => 'started', 'printer' => 'PRINTER-B', 'doc_name' => 'Salah Kartu.pdf'], 'token-a')
            ->assertStatus(422);
        $this->assertDatabaseMissing('monitoring_events', ['monitoring_mesin_id' => $this->idMesinB]);

        // Bentuk WMI "NamaPrinter, JobId" dinormalisasi ke PRINTER-A (milik sendiri): diterima.
        $this->agentPost(['event' => 'started', 'job_id' => 'W-1', 'printer' => 'PRINTER-A, 42', 'doc_name' => 'Benar.pdf'], 'token-a')
            ->assertOk()
            ->assertJsonPath('job_id', 'W-1');
        $this->assertDatabaseHas('monitoring_events', [
            'monitoring_mesin_id' => $this->idMesinA,
            'job_id' => 'W-1',
        ]);
    }

    public function test_client_event_id_duplikat_tidak_menggandakan_event(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        $body = ['event' => 'completed', 'job_id' => 'D-1', 'doc_name' => 'Sekali.pdf', 'client_event_id' => 'evt-uniq-1'];
        $this->agentPost($body, 'token-a')->assertOk();
        $this->agentPost($body, 'token-a')
            ->assertOk()
            ->assertJsonPath('deduplicated', true);

        $this->assertSame(1, DB::table('monitoring_events')->where('client_event_id', 'evt-uniq-1')->count());
    }

    public function test_create_agent_menonaktifkan_agent_lama_mesin_yang_sama(): void
    {
        $lama = $this->buatAgent($this->idMesinA, 'PC-LAMA', 'token-lama');

        $this->artisan('monitoring-cetak:create-agent', ['mesin' => $this->idMesinA, '--nama' => 'PC-BARU'])
            ->assertSuccessful();

        $this->assertFalse((bool) $lama->fresh()->aktif, 'agent lama harus dinonaktifkan saat token baru dibuat');
        $this->assertTrue((bool) MonitoringAgent::where('nama', 'PC-BARU')->first()->aktif);
    }

    public function test_agent_terpilih_adalah_yang_paling_baru_terlihat(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-TUA', 'token-tua', '2026-12-15 08:00:00');
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->buatAgent($this->idMesinA, 'PC-BARU', 'token-baru', '2026-12-15 08:59:00');

        $s = $this->stateMesinA();
        $this->assertSame('PC-BARU', $s['agent_nama']);
        $this->assertTrue($s['agent_online']);
        $this->assertSame('idle', $s['state']);
    }

    public function test_payload_status_memuat_agent_api_enabled(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('monitoring-cetak.status'))
            ->assertOk()
            ->assertJsonPath('agent_api_enabled', true);
    }

    /**
     * Regresi data nyata F7270: agent lama mengirim started dengan
     * detail.job_id tetapi completed TANPA job_id/detail sama sekali.
     * Tanpa jembatan identitas, sesi itu tidak pernah tertutup dan mesin
     * tampil CETAK selama 48 jam padahal spooler kosong.
     */
    public function test_completed_legacy_tanpa_job_id_menutup_sesi_detail_job_id(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'started', 'doc_name' => 'Badur Sample.pdf', 'pages_total' => 1, 'detail' => ['job_id' => 63, 'status' => 'Printing, Retained']], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:20:00'));
        $this->agentPost(['event' => 'completed', 'doc_name' => 'Badur Sample.pdf'], 'token-a')->assertOk();
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('idle', $s['state'], 'sesi legacy sudah ditutup completed tanpa job_id');
        $this->assertNull($s['current_doc']);
    }

    /** Progress legacy tanpa job_id menempel ke sesi started detail.job_id. */
    public function test_progress_legacy_tanpa_job_id_menempel_ke_sesi(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));
        $this->agentPost(['event' => 'started', 'doc_name' => 'Legacy.pdf', 'pages_total' => 10, 'detail' => ['job_id' => 77]], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:05:00'));
        $this->agentPost(['event' => 'progress', 'doc_name' => 'Legacy.pdf', 'pages_total' => 10, 'pages_done' => 5], 'token-a')->assertOk();
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertSame(50, $s['progres']);
    }

    /** Sesi yang jauh melampaui ETA-nya ditandai stale walau agent online. */
    public function test_sesi_jauh_melampaui_eta_ditandai_stale(): void
    {
        $this->buatAgent($this->idMesinA, 'PC-A', 'token-a');

        // Histori median 600 dtk (3 job @600 dtk seperti tes perkiraan).
        foreach (['H-1', 'H-2', 'H-3'] as $i => $job) {
            $mulai = Carbon::parse('2026-12-14 0' . $i . ':00:00');
            Carbon::setTestNow($mulai);
            $this->agentPost(['event' => 'started', 'job_id' => $job, 'doc_name' => 'Histori.pdf'], 'token-a')->assertOk();
            Carbon::setTestNow($mulai->copy()->addMinutes(10));
            $this->agentPost(['event' => 'completed', 'job_id' => $job, 'doc_name' => 'Histori.pdf'], 'token-a')->assertOk();
        }

        // Job menggantung sejak 06:00, sekarang 10:00, agent tetap ping.
        Carbon::setTestNow(Carbon::parse('2026-12-15 06:00:00'));
        $this->agentPost(['event' => 'started', 'job_id' => 'GANTUNG-1', 'doc_name' => 'Retained.pdf', 'pages_total' => 1, 'pages_done' => 0], 'token-a')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));
        $this->ping('token-a');

        $s = $this->stateMesinA();
        $this->assertSame('printing', $s['state']);
        $this->assertTrue($s['agent_online']);
        $this->assertTrue($s['session_stale'], 'sesi 4 jam tanpa penyelesaian harus ditandai stale');
        $this->assertSame(99, $s['progres_perkiraan']);
    }
}
