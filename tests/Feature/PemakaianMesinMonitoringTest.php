<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\PemakaianMesinMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pemakaian bahan & tinta mesin lain (CENTURY STAR, dst) dari Monitoring Cetak.
 *
 * Pola sama seperti Sublime: event completed per mesin, luas dari ukuran di
 * nama berkas, tinta dari pemakaian_tinta milik mesin ERP, media roll dari
 * bahan_baku roll terikat mesin. Hasil usulan — tidak memotong stok otomatis.
 */
class PemakaianMesinMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private int $idMesinCentury;

    private int $idMonCentury;

    private int $idMonSublime;

    private int $idTc;

    private int $idTintaCentury;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        $this->idMesinCentury = DB::table('mesin')->insertGetId([
            'nama_mesin' => 'CENTURY STAR', 'tipe_mesin' => 'Direct Print',
        ]);
        $idMesinSublime = DB::table('mesin')->insertGetId([
            'nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'Sublime',
        ]);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'CENTURY STAR']);

        $this->idTc = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'TC110', 'nama_bahan' => 'TC Textile Import 110cm', 'id_mesin' => $this->idMesinCentury,
            'id_kategori' => $kat, 'stok' => 2, 'harga_rata_rata' => 500,
            'nilai_konversi' => 242, 'satuan_stok' => 'roll', 'status' => 'aktif',
        ]);
        $this->idTintaCentury = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'TNT-CENTURY', 'nama_bahan' => 'TINTA DIRECT PRINT CENTURY STAR', 'id_mesin' => $this->idMesinCentury,
            'id_kategori' => $kat, 'stok' => 10, 'harga_rata_rata' => 20000,
            'nilai_konversi' => 1000, 'satuan_stok' => 'liter', 'status' => 'aktif',
        ]);

        DB::table('pemakaian_tinta')->insert([
            'id_mesin' => $this->idMesinCentury, 'id_bahan' => $this->idTintaCentury, 'dasar' => 'm2',
            'pemakaian' => 18, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->idMonCentury = DB::table('monitoring_mesins')->insertGetId([
            'id_mesin' => $this->idMesinCentury, 'nama_mesin' => 'CENTURY STAR', 'tipe_mesin' => 'Direct Print',
            'software' => 'other', 'aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->idMonSublime = DB::table('monitoring_mesins')->insertGetId([
            'id_mesin' => $idMesinSublime, 'nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'Sublime',
            'software' => 'edgeprint', 'aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(int $idMon, string $docName, string $event = 'completed', string $jam = '09:00:00'): void
    {
        DB::table('monitoring_events')->insert([
            'monitoring_mesin_id' => $idMon,
            'event' => $event,
            'doc_name' => $docName,
            'created_at' => '2026-12-15 ' . $jam,
        ]);
    }

    public function test_ringkasan_century_menghitung_luas_roll_tc_dan_tinta(): void
    {
        $this->event($this->idMonCentury, 'desain kaos 150 x 200.pdf', 'completed', '09:00:00'); // cm: 3,00 m2
        $this->event($this->idMonCentury, 'spanduk 1000 x 500.pdf', 'completed', '09:05:00'); // mm: 0,50 m2
        $this->event($this->idMonCentury, 'tanpa ukuran.pdf', 'completed', '09:10:00');
        $this->event($this->idMonCentury, 'abaikan 100 x 100.pdf', 'started', '09:15:00');

        $r = app(PemakaianMesinMonitoringService::class)->ringkasanMesin(
            $this->idMonCentury,
            Carbon::parse('2026-12-15 00:00:00'),
            Carbon::parse('2026-12-15 23:59:59')
        );

        $this->assertTrue($r['tersedia']);
        $this->assertSame('CENTURY STAR', $r['mesin']['nama']);
        $this->assertSame($this->idMesinCentury, $r['mesin']['id_mesin']);
        $this->assertSame(3, $r['job']);
        $this->assertSame(2, $r['job_terhitung']);
        $this->assertSame(1, $r['tanpa_dimensi']);
        $this->assertEqualsWithDelta(3.5, $r['luas_m2'], 0.001);

        // Media: 3,5 m2 / 242 m2 per roll TC110.
        $this->assertCount(1, $r['kertas']);
        $this->assertSame($this->idTc, $r['kertas'][0]['id_bahan']);
        $this->assertEqualsWithDelta(0.0145, $r['kertas'][0]['qty'], 0.0001);

        // Tinta: 3,5 m2 x 18 ml/m2 = 63 ml = 0,063 liter.
        $this->assertCount(1, $r['tinta']);
        $this->assertSame($this->idTintaCentury, $r['tinta'][0]['id_bahan']);
        $this->assertEqualsWithDelta(63.0, $r['tinta'][0]['ml'], 0.001);
        $this->assertEqualsWithDelta(0.063, $r['tinta'][0]['qty'], 0.0001);
    }

    public function test_semua_hari_ini_memuat_century_dan_mengecualikan_sublime(): void
    {
        $this->event($this->idMonCentury, 'desain kaos 150 x 200.pdf');
        $this->event($this->idMonSublime, 'Tim Garuda 150 x 90.pdf');

        $semua = app(PemakaianMesinMonitoringService::class)->semuaHariIni();

        $ids = array_column(array_column($semua, 'mesin'), 'id');
        $this->assertContains($this->idMonCentury, $ids);
        $this->assertNotContains($this->idMonSublime, $ids, 'mesin Sublime punya kartu khusus, tidak diduplikasi');
    }

    public function test_halaman_monitoring_menampilkan_kartu_pemakaian_century(): void
    {
        $this->event($this->idMonCentury, 'desain kaos 150 x 200.pdf');

        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get(route('monitoring-cetak.index'))
            ->assertOk()
            ->assertSee('Pemakaian Bahan &amp; Tinta per Mesin Hari Ini', false)
            ->assertSee('CENTURY STAR')
            ->assertSee('TC Textile Import 110cm')
            ->assertSee('TINTA DIRECT PRINT CENTURY STAR');
    }

    public function test_halaman_monitoring_menandai_mesin_tanpa_job_hari_ini(): void
    {
        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get(route('monitoring-cetak.index'))
            ->assertOk()
            ->assertSee('Pemakaian Bahan &amp; Tinta per Mesin Hari Ini', false)
            ->assertSee('Belum ada job selesai hari ini pada mesin ini');
    }
}
