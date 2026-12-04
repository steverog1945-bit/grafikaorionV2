<?php

namespace Tests\Feature;

use App\Services\RekonsiliasiNotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FLS280 "lebihan": deskripsi berkas pendek ("100x50 lebihan") harus dikenali
 * sebagai finishing "Lebihan 2,5 cm" oleh rekonsiliasi, supaya prefill form
 * Penjualan dan hard block nama berkas memakai kamus yang sama.
 * Lihat migrasi 2026_12_04_090000_fls280_finishing_alias_lebihan.
 */
class LebihanAliasRekonsiliasiTest extends TestCase
{
    use RefreshDatabase;

    private int $idLebihan;
    private int $idLaminasi;

    /** Properti cache kamus di-set ulang - kamus() men-cache statis per proses. */
    private function resetKamusCache(): void
    {
        $prop = new \ReflectionProperty(RekonsiliasiNotaService::class, 'kamusCache');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->idLebihan = DB::table('finishing')->insertGetId([
            'nama_finishing' => 'Lebihan 2,5 cm',
            'metode_hitung' => 'sisi',
            'harga_default' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->idLaminasi = DB::table('finishing')->insertGetId([
            'nama_finishing' => 'Laminasi',
            'metode_hitung' => 'luas',
            'harga_default' => 10000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pasang alias lewat migrasi sungguhan pada baris master yang baru dibuat.
        (require database_path('migrations/2026_12_04_090000_fls280_finishing_alias_lebihan.php'))->up();

        $this->resetKamusCache();
    }

    public function test_deskripsi_berkas_lebihan_dikenali_sebagai_finishing_lebihan(): void
    {
        $temuan = RekonsiliasiNotaService::temuan('100x50 lebihan', []);

        $this->assertNotSame([], $temuan);
        $this->assertSame('lebihan', $temuan[0]['alias']);
        $this->assertSame([$this->idLebihan], $temuan[0]['id_kandidat']);
    }

    public function test_deskripsi_pendek_lebihan_tidak_bentrok_dengan_nama_resmi(): void
    {
        // Batas kata: "lebihan" pendek TIDAK boleh menyalakan temuan bila tidak
        // ada sebutan lebihan di teks.
        $this->assertSame([], RekonsiliasiNotaService::temuan('cetak 100x50', []));
    }

    public function test_lebihan_yang_sudah_tertagih_tidak_lagi_temuan(): void
    {
        $this->assertSame([], RekonsiliasiNotaService::temuan('100x50 lebihan', [$this->idLebihan]));
    }

    public function test_negasi_tanpa_lebihan_tidak_dianggap_finishing(): void
    {
        $this->assertSame([], RekonsiliasiNotaService::temuan('cetak 100x50 tanpa lebihan', []));
    }

    public function test_lebihan_tidak_menutup_finishing_lain_yang_disebut(): void
    {
        // PENJAGA subsumsi: teks menyebut dua pekerjaan berbeda -> dua temuan.
        $temuan = RekonsiliasiNotaService::temuan('100x50 lebihan laminasi', []);
        $id = array_merge(...array_map(fn ($t) => $t['id_kandidat'], $temuan));

        $this->assertContains($this->idLebihan, $id);
        $this->assertContains($this->idLaminasi, $id);
    }

    public function test_migrasi_alias_idempoten_saat_dijalankan_ulang(): void
    {
        (require database_path('migrations/2026_12_04_090000_fls280_finishing_alias_lebihan.php'))->up();

        $this->assertSame(1, DB::table('finishing_alias')->where('alias', 'lebihan')->count());
    }

    public function test_migrasi_alias_tidak_gagal_tanpa_master_finishing(): void
    {
        DB::table('finishing')->where('id_finishing', $this->idLebihan)->delete();
        DB::table('finishing_alias')->where('id_finishing', $this->idLebihan)->delete();

        (require database_path('migrations/2026_12_04_090000_fls280_finishing_alias_lebihan.php'))->up();

        $this->assertSame(0, DB::table('finishing_alias')->where('alias', 'lebihan')->count());
    }
}
