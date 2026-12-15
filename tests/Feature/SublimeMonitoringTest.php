<?php

namespace Tests\Feature;

use App\Models\JerseyOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\SublimeMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pemakaian Sublime dari Monitoring Cetak.
 *
 * Angka diambil dari event "completed" mesin Sublime, luas dihitung dari
 * ukuran yang tertulis di nama berkas cetak, lalu tinta (ml/m2) dan kertas
 * (m2/roll) diturunkan dari master. Semua nilai bersifat usulan untuk
 * operator - tidak ada pemotongan stok otomatis dari sini.
 */
class SublimeMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private int $idMesinErp;

    private int $idMonitoringMesin;

    private int $idPaper;

    private int $idTinta;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        $this->idMesinErp = DB::table('mesin')->insertGetId([
            'nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'Sublime',
        ]);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'Sublime']);

        $this->idPaper = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'SUBLIME-PAPER', 'nama_bahan' => 'SUBLIME PAPER', 'id_mesin' => $this->idMesinErp,
            'id_kategori' => $kat, 'stok' => 100, 'harga_rata_rata' => 500,
            'nilai_konversi' => 160, 'satuan_stok' => 'roll', 'status' => 'aktif',
        ]);
        $this->idTinta = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'TNT-SUBLIME', 'nama_bahan' => 'TINTA SUBLIME (CMYK)', 'id_mesin' => $this->idMesinErp,
            'id_kategori' => $kat, 'stok' => 10, 'harga_rata_rata' => 20000,
            'nilai_konversi' => 1000, 'satuan_stok' => 'liter', 'status' => 'aktif',
        ]);

        DB::table('pemakaian_tinta')->insert([
            'id_mesin' => $this->idMesinErp, 'id_bahan' => $this->idTinta, 'dasar' => 'm2',
            'pemakaian' => 2.25, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->idMonitoringMesin = DB::table('monitoring_mesins')->insertGetId([
            'id_mesin' => $this->idMesinErp, 'nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'Sublime',
            'software' => 'other', 'aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(string $docName, string $event = 'completed', string $jam = '09:30:00'): void
    {
        DB::table('monitoring_events')->insert([
            'monitoring_mesin_id' => $this->idMonitoringMesin,
            'event' => $event,
            'doc_name' => $docName,
            'created_at' => '2026-12-15 ' . $jam,
        ]);
    }

    public function test_luas_dibaca_dari_ukuran_di_nama_berkas(): void
    {
        $s = app(SublimeMonitoringService::class);

        // cm tanpa satuan eksplisit (kebiasaan operator: 150 x 90 = cm).
        $this->assertEqualsWithDelta(1.35, $s->luasDariNama('madura koveksi 150 x 90 paper sublime.pdf'), 0.0001);
        // mm: angka besar.
        $this->assertEqualsWithDelta(2.98, $s->luasDariNama('badur sample 1490 x 2000.pdf'), 0.0001);
        // satuan eksplisit.
        $this->assertEqualsWithDelta(6.0, $s->luasDariNama('spanduk 200x300 cm.pdf'), 0.0001);
        $this->assertEqualsWithDelta(0.96, $s->luasDariNama('kaos 1,2 x 0,8 m.pdf'), 0.0001);
        $this->assertEqualsWithDelta(1.35, $s->luasDariNama('Tim A 1500 x 900mm.pdf'), 0.0001);

        // Tidak ada ukuran / ukuran tidak masuk akal -> null (tidak menebak).
        $this->assertNull($s->luasDariNama('tanpa ukuran.pdf'));
        $this->assertNull($s->luasDariNama('Job 12 x 3 versi 2.pdf'));
        $this->assertNull($s->luasDariNama(''));
        $this->assertNull($s->luasDariNama(null));

        // Pasangan kecil polos ambigu (versi/jumlah) TIDAK lagi dianggap
        // meter: dulu "3 x 2" terbaca 6 m2 dan "10 x 10" menjadi 100 m2.
        $this->assertNull($s->luasDariNama('desain 3 x 2.pdf'));
        $this->assertNull($s->luasDariNama('stiker 10 x 10.pdf'));
        $this->assertNull($s->luasDariNama('ukuran 5 x 4.pdf'));

        // Satuan campuran dipakai per sisi (dulu satu faktor untuk keduanya).
        $this->assertEqualsWithDelta(0.135, $s->luasDariNama('campur 150cm x 90mm.pdf'), 0.0001);
        $this->assertEqualsWithDelta(1.35, $s->luasDariNama('campur 1500mm x 90cm.pdf'), 0.0001);

        // Kata satuan penuh diterima sebagai satuan eksplisitnya.
        $this->assertEqualsWithDelta(0.0135, $s->luasDariNama('kecil 150 x 90 millimeter.pdf'), 0.0001);
        $this->assertEqualsWithDelta(6.0, $s->luasDariNama('banner 2 x 3 meter.pdf'), 0.0001);
    }

    public function test_ringkasan_menghitung_job_luas_kertas_dan_tinta(): void
    {
        $this->event('Tim Garuda 150 x 90 paper sublime.pdf');
        $this->event('1490 x 2000.pdf');
        $this->event('tanpa ukuran.pdf');
        // Event selain completed diabaikan.
        $this->event('abaikan 100 x 100.pdf', 'started');

        $r = app(SublimeMonitoringService::class)->ringkasan(
            Carbon::parse('2026-12-15 00:00:00'),
            Carbon::parse('2026-12-15 23:59:59')
        );

        $this->assertTrue($r['tersedia']);
        $this->assertSame('ESPON F7270', $r['mesin']['nama']);
        $this->assertSame(3, $r['job']);
        $this->assertSame(2, $r['job_terhitung']);
        $this->assertSame(1, $r['tanpa_dimensi']);
        $this->assertEqualsWithDelta(4.33, $r['luas_m2'], 0.001); // 1,35 + 2,98

        // Kertas: 4,33 m2 / 160 m2 per roll.
        $this->assertCount(1, $r['kertas']);
        $this->assertSame($this->idPaper, $r['kertas'][0]['id_bahan']);
        $this->assertEqualsWithDelta(0.0271, $r['kertas'][0]['qty'], 0.0001);

        // Tinta: 4,33 m2 x 2,25 ml/m2 = 9,7425 ml = 0,0097425 liter.
        $this->assertCount(1, $r['tinta']);
        $this->assertSame($this->idTinta, $r['tinta'][0]['id_bahan']);
        $this->assertEqualsWithDelta(9.7425, $r['tinta'][0]['ml'], 0.001);
        $this->assertEqualsWithDelta(0.0097, $r['tinta'][0]['qty'], 0.0001);
    }

    public function test_ringkasan_kosong_bila_periode_tidak_punya_job(): void
    {
        $this->event('Tim Garuda 150 x 90.pdf', 'completed', '08:00:00');

        $r = app(SublimeMonitoringService::class)->ringkasan(
            Carbon::parse('2026-12-15 09:00:00'),
            Carbon::parse('2026-12-15 10:00:00')
        );

        $this->assertSame(0, $r['job']);
        $this->assertEqualsWithDelta(0, $r['luas_m2'], 0.0001);
        $this->assertSame([], $r['kertas']);
        $this->assertSame([], $r['tinta']);
    }

    public function test_untuk_order_menyaring_job_atas_nama_konsumen_dan_mengirim_pembanding(): void
    {
        $this->event('Tim Garuda 150 x 90.pdf');
        $this->event('Tim Lain 200 x 100.pdf');

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-1', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Garuda', 'team_name' => 'Garuda FC',
            'status' => 'proses', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 08:00:00', 'updated_at' => '2026-12-15 08:00:00',
        ]);

        $r = app(SublimeMonitoringService::class)->untukOrder(JerseyOrder::findOrFail($idOrder));

        $this->assertTrue($r['cocok_nama']);
        $this->assertSame(1, $r['job']);
        $this->assertEqualsWithDelta(1.35, $r['luas_m2'], 0.001);
        $this->assertSame(2, $r['semua']['job']);
        $this->assertEqualsWithDelta(3.35, $r['semua']['luas_m2'], 0.001);
    }

    public function test_untuk_order_tanpa_kecocokan_nama_field_utama_tetap_kosong(): void
    {
        $this->event('Tim Lain 200 x 100.pdf');

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-2', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Tanpa Berkas',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 08:00:00', 'updated_at' => '2026-12-15 08:00:00',
        ]);

        $r = app(SublimeMonitoringService::class)->untukOrder(JerseyOrder::findOrFail($idOrder));

        $this->assertFalse($r['cocok_nama']);
        // Field utama order TIDAK PERNAH diisi total mesin: dulu total mesin
        // menimpa field utama sehingga tombol isi bisa mencatat pemakaian
        // order lain ke order ini. Total mesin hanya ada di `semua`.
        $this->assertSame(0, $r['job']);
        $this->assertEqualsWithDelta(0, $r['luas_m2'], 0.001);
        $this->assertSame([], $r['tinta']);
        $this->assertSame(1, $r['semua']['job']);
        $this->assertEqualsWithDelta(2.0, $r['semua']['luas_m2'], 0.001);
    }

    /** Token tanggal bersama dan substring kata tidak boleh false-match. */
    public function test_token_tanggal_dan_substring_tidak_false_match(): void
    {
        // Berkas berisi tanggal order lain + kata "start" (mengandung "star").
        $this->event('banner20261214_start_150 x 90.pdf');

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JO-20261215-001', 'order_date' => '2026-12-15',
            'customer_name' => 'Star Sport',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 08:00:00', 'updated_at' => '2026-12-15 08:00:00',
        ]);

        $r = app(SublimeMonitoringService::class)->untukOrder(JerseyOrder::findOrFail($idOrder));

        $this->assertFalse($r['cocok_nama'], 'token tanggal lain + substring "star" di "start" tidak boleh cocok');
        $this->assertSame(0, $r['job']);
        $this->assertSame(1, $r['semua']['job']);
        $this->assertNotContains('20261215', $r['token'], 'pecahan tanggal nomor order bukan token nama');
    }

    public function test_endpoint_monitoring_order_mengembalikan_json_segar(): void
    {
        $this->event('Tim Garuda 150 x 90.pdf');

        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-3', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Garuda',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 08:00:00', 'updated_at' => '2026-12-15 08:00:00',
        ]);

        $res = $this->actingAs($admin)
            ->getJson(route('jersey.orders.sublime-monitoring', $idOrder))
            ->assertOk()
            ->assertJsonPath('mesin.nama', 'ESPON F7270')
            ->assertJsonPath('job', 1);

        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_halaman_detail_menampilkan_panel_monitoring_sublime(): void
    {
        $this->event('Tim Garuda 150 x 90.pdf');

        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-4', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Garuda',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 08:00:00', 'updated_at' => '2026-12-15 08:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('jersey.orders.show', $idOrder))
            ->assertOk()
            ->assertSee('Monitoring Cetak')
            ->assertSee('Job atas nama order ini')
            ->assertSee('Isi dari Monitoring')
            // URL polling relatif terhadap base path (route() absolut tanpa
            // subpath folder menghasilkan 404 di LAN produksi).
            ->assertSee('/jersey/' . $idOrder . '/sublime-monitoring', false)
            // Label komponen tidak boleh dobel-escape: entitas di atribut
            // x-form.group label akan tampil apa adanya sebagai "m&sup2;".
            ->assertDontSee('m&amp;sup2;', false);
    }

    /** Order baru yang mesinnya belum mencetak: panel tidak boleh tampak "mati". */
    public function test_jendela_order_kosong_mengirim_pembanding_tujuh_hari(): void
    {
        // Job selesai kemarin - di luar jendela order yang dibuat hari ini 10:00.
        DB::table('monitoring_events')->insert([
            'monitoring_mesin_id' => $this->idMonitoringMesin,
            'event' => 'completed',
            'doc_name' => 'Tim Garuda 150 x 90.pdf',
            'created_at' => '2026-12-14 09:00:00',
        ]);

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-5', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Garuda',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 10:00:00', 'updated_at' => '2026-12-15 10:00:00',
        ]);

        $r = app(SublimeMonitoringService::class)->untukOrder(JerseyOrder::findOrFail($idOrder));

        $this->assertSame(0, $r['job'], 'jendela order belum berisi job');
        $this->assertFalse($r['cocok_nama']);
        $this->assertSame(1, $r['pembanding_7hari']['job']);
        $this->assertEqualsWithDelta(1.35, $r['pembanding_7hari']['luas_m2'], 0.001);
    }

    /** Halaman detail saat jendela order kosong menampilkan label "Belum ada cetak". */
    public function test_halaman_detail_menandai_belum_ada_cetak_pada_jendela_kosong(): void
    {
        DB::table('monitoring_events')->insert([
            'monitoring_mesin_id' => $this->idMonitoringMesin,
            'event' => 'completed',
            'doc_name' => 'Tim Garuda 150 x 90.pdf',
            'created_at' => '2026-12-14 09:00:00',
        ]);

        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-6', 'order_date' => now()->toDateString(),
            'customer_name' => 'Tim Garuda',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-15 10:00:00', 'updated_at' => '2026-12-15 10:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('jersey.orders.show', $idOrder))
            ->assertOk()
            ->assertSee('Belum ada cetak')
            ->assertSee('Mesin 7 hari terakhir');
    }

    /** Kartu monitoring saat hari ini belum ada job: jangan klaim "semua terbaca". */
    public function test_kartu_monitoring_menandai_belum_ada_job_hari_ini(): void
    {
        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get(route('monitoring-cetak.index'))
            ->assertOk()
            ->assertSee('Pemakaian Sublime Hari Ini')
            ->assertSee('Belum ada job selesai hari ini pada mesin ini');
    }

    /** Jendela produksi memakai siklus proses TERAKHIR, bukan yang pertama. */
    public function test_jendela_produksi_memakai_siklus_proses_terakhir(): void
    {
        $idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-MON-7', 'order_date' => '2026-12-01',
            'customer_name' => 'Tim Garuda',
            'status' => 'proses', 'total' => 0, 'total_terjurnal' => 0,
            'created_at' => '2026-12-01 08:00:00', 'updated_at' => '2026-12-01 08:00:00',
        ]);

        $logStatus = function (string $status, string $jam) use ($idOrder): void {
            DB::table('audit_logs')->insert([
                'event' => 'updated',
                'auditable_type' => JerseyOrder::class,
                'auditable_id' => $idOrder,
                'new_values' => json_encode(['status' => $status]),
                'created_at' => $jam,
            ]);
        };
        $logStatus('proses', '2026-12-01 09:00:00'); // siklus 1
        $logStatus('baru', '2026-12-05 09:00:00');   // keluar proses
        $logStatus('proses', '2026-12-10 09:00:00'); // siklus 2 (berjalan)

        // Job di siklus 1 dan di antara siklus tidak boleh masuk jendela;
        // hanya job sejak 10 Des 09:00 yang atas nama order ini.
        DB::table('monitoring_events')->insert([
            ['monitoring_mesin_id' => $this->idMonitoringMesin, 'event' => 'completed', 'doc_name' => 'Tim Garuda 150 x 90.pdf', 'created_at' => '2026-12-02 10:00:00'],
            ['monitoring_mesin_id' => $this->idMonitoringMesin, 'event' => 'completed', 'doc_name' => 'Tim Garuda 150 x 90.pdf', 'created_at' => '2026-12-07 10:00:00'],
            ['monitoring_mesin_id' => $this->idMonitoringMesin, 'event' => 'completed', 'doc_name' => 'Tim Garuda 150 x 90.pdf', 'created_at' => '2026-12-11 10:00:00'],
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));
        $r = app(SublimeMonitoringService::class)->untukOrder(JerseyOrder::findOrFail($idOrder));

        $this->assertTrue($r['cocok_nama']);
        $this->assertSame(1, $r['job'], 'hanya job siklus proses terakhir yang masuk jendela');
        $this->assertEqualsWithDelta(1.35, $r['luas_m2'], 0.001);
    }
}
