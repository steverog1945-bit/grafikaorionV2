<?php

namespace Tests\Unit;

use App\Services\HargaService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regresi 2026-11-24: Potong Manual (LINEAR_GRID) dulu hanya menghitung satu
 * orientasi keping. Lembar 32x48 cm dengan keping 21x29,7 cm dibaca 1 keping
 * (0 garis potong -> minimum charge Rp 2.000) padahal secara fisik muat 2
 * keping. Rumus sekarang menguji dua orientasi dan memakai yang kepingnya
 * paling banyak.
 *
 * Murni aritmetika: tidak menyentuh database maupun container Laravel.
 */
class PotongManualGridTest extends TestCase
{
    /**
     * Lembar 32x48 selalu muat 2 keping 21x29,7 apa pun urutan inputnya.
     */
    #[DataProvider('kombinasiDuaUp')]
    public function test_lembar_32x48_selalu_muat_dua_keping_21x29_7(
        float $lebarMedia,
        float $tinggiMedia,
        float $lebarPotong,
        float $tinggiPotong
    ): void {
        $grid = HargaService::gridLinearTerbaik($lebarMedia, $tinggiMedia, $lebarPotong, $tinggiPotong);

        $this->assertNotNull($grid);
        $this->assertSame(2, $grid['keping'], 'Lembar 32x48 harus muat 2 keping 21x29,7.');
        $this->assertEqualsWithDelta(0.32, $grid['meter_per_media'], 0.0001, 'Satu garis potong 32 cm = 0,32 m.');
    }

    public static function kombinasiDuaUp(): array
    {
        return [
            'media 32x48, keping 21x29,7 (urutan sesuai laporan)' => [32.0, 48.0, 21.0, 29.7],
            'media 32x48, keping diputar 29,7x21' => [32.0, 48.0, 29.7, 21.0],
            'media 48x32, keping 21x29,7' => [48.0, 32.0, 21.0, 29.7],
            'media 48x32, keping diputar 29,7x21' => [48.0, 32.0, 29.7, 21.0],
        ];
    }

    public function test_biaya_55_lembar_ac210_dua_up_adalah_7920(): void
    {
        // Tarif master Potong Manual A3 & minimum charge default.
        $biaya = HargaService::biayaFinishingLinearGrid(32, 48, 21, 29.7, 55, 450, 2000);

        $this->assertEqualsWithDelta(7920.0, $biaya, 0.001);
    }

    public function test_lembar_yang_hanya_muat_satu_keping_kena_minimum_charge(): void
    {
        // 20x20 di lembar 30x30 hanya muat 1 keping (1 kolom x 1 baris).
        // 1 keping -> 0 garis potong.
        $grid = HargaService::gridLinearTerbaik(30, 30, 20, 20);

        $this->assertNotNull($grid);
        $this->assertSame(1, $grid['keping']);
        $this->assertSame(0.0, $grid['meter_per_media']);
        $this->assertSame(2000.0, HargaService::biayaFinishingLinearGrid(30, 30, 20, 20, 55, 450, 2000));
    }

    public function test_potong_lebih_besar_dari_media_bernilai_nol_bukan_minimum(): void
    {
        $this->assertNull(HargaService::gridLinearTerbaik(10, 10, 21, 29.7));
        $this->assertSame(0.0, HargaService::biayaFinishingLinearGrid(10, 10, 21, 29.7, 55, 450, 2000));
    }

    public function test_keping_persegi_tidak_berubah_dari_rumus_lama(): void
    {
        // Acuan lama: media 150x40, keping 10x10 -> 10,10 m per media.
        $grid = HargaService::gridLinearTerbaik(150, 40, 10, 10);

        $this->assertNotNull($grid);
        $this->assertSame(60, $grid['keping']);
        $this->assertEqualsWithDelta(10.10, $grid['meter_per_media'], 0.0001);
        $this->assertEqualsWithDelta(13635.0, HargaService::biayaFinishingLinearGrid(150, 40, 10, 10, 3, 450, 5000), 0.001);
    }

    public function test_orientasi_dipilih_karena_keping_lebih_banyak_bukan_meter_lebih_pendek(): void
    {
        // 32x48 dengan keping 20x30: orientasi input 1x2 = 2 keping (0,32 m),
        // diputar 1x1 = 1 keping (0 m). Yang dipakai harus yang 2 keping.
        $grid = HargaService::gridLinearTerbaik(32, 48, 20, 30);

        $this->assertNotNull($grid);
        $this->assertSame(2, $grid['keping']);
        $this->assertEqualsWithDelta(0.32, $grid['meter_per_media'], 0.0001);
    }
}
