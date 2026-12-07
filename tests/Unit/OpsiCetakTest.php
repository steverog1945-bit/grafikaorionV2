<?php

namespace Tests\Unit;

use App\Support\OpsiCetak;
use PHPUnit\Framework\TestCase;

/**
 * Pilihan kertas cetak SPK.
 *
 * Nilai datang dari query string yang bisa diubah siapa pun yang membuka
 * halaman cetak, jadi satu-satunya hal yang penting di sini: nilai asing
 * TIDAK PERNAH diteruskan ke CSS. Yang tidak dikenal jatuh ke default (A4,
 * portrait, margin 10mm, skala 100%), dan angka skala dijepit ke 70-100%.
 */
class OpsiCetakTest extends TestCase
{
    public function test_ukuran_kertas_dikenal_dipetakan_ke_css(): void
    {
        $this->assertSame('A4', OpsiCetak::ukuranKertas('a4'));
        $this->assertSame('A5', OpsiCetak::ukuranKertas('A5'));
        $this->assertSame('215mm 330mm', OpsiCetak::ukuranKertas('f4'));
        $this->assertSame('Letter', OpsiCetak::ukuranKertas('letter'));
    }

    public function test_nilai_asing_jatuh_ke_default_bukan_diteruskan(): void
    {
        foreach (['', 'A3', '../../etc/passwd', 'a4; color: red', '<script>'] as $asing) {
            $this->assertSame('a4', OpsiCetak::kodeKertas($asing), "Kertas asing '{$asing}' harus jadi a4");
        }

        foreach (['', 'diagonal', 'portrait; x', '1'] as $asing) {
            $this->assertSame('portrait', OpsiCetak::orientasi($asing));
        }

        foreach (['', 'nihil', 'tebal', '0mm'] as $asing) {
            $this->assertSame('normal', OpsiCetak::marginKode($asing));
            $this->assertSame('10mm', OpsiCetak::margin($asing));
        }

        // Nilai CSS yang sudah jadi dipakai apa adanya - bukan dianggap kode.
        $this->assertSame('12mm', OpsiCetak::margin('12mm'));
        $this->assertSame(
            '@page { size: A4 portrait; margin: 12mm; }',
            OpsiCetak::aturanHalaman('a4', 'portrait', '12mm')
        );
    }

    public function test_skala_dijepit_ke_rentang_70_sampai_100(): void
    {
        $this->assertSame(100, OpsiCetak::skala(null));
        $this->assertSame(100, OpsiCetak::skala(''));
        $this->assertSame(100, OpsiCetak::skala('0'));
        $this->assertSame(70, OpsiCetak::skala('10'));
        $this->assertSame(70, OpsiCetak::skala('-50'));
        $this->assertSame(100, OpsiCetak::skala('999'));
        $this->assertSame(85, OpsiCetak::skala('85'));
        // Bukan angka -> dianggap tidak diisi -> 100%.
        $this->assertSame(100, OpsiCetak::skala('delapan puluh'));
    }

    public function test_aturan_halaman_a4_dan_a5(): void
    {
        $this->assertSame(
            '@page { size: A4 portrait; margin: 10mm; }',
            OpsiCetak::aturanHalaman('a4', 'portrait', 'normal')
        );
        $this->assertSame(
            '@page { size: A5 landscape; margin: 6mm; }',
            OpsiCetak::aturanHalaman('a5', 'landscape', 'sempit')
        );
    }

    /**
     * Ukuran khusus tidak menerima kata kunci orientation di CSS - kalau
     * ditulis "215mm 330mm landscape" seluruh aturan @page diabaikan peramban.
     */
    public function test_aturan_halaman_f4_menukar_dimensi_bukan_menambah_kata_kunci(): void
    {
        $this->assertSame(
            '@page { size: 215mm 330mm; margin: 10mm; }',
            OpsiCetak::aturanHalaman('f4', 'portrait', 'normal')
        );
        $this->assertSame(
            '@page { size: 330mm 215mm; margin: 16mm; }',
            OpsiCetak::aturanHalaman('f4', 'landscape', 'lebar')
        );
    }

    public function test_hemat_tinta_hanya_untuk_nilai_benar(): void
    {
        foreach (['1', 'true', 'ya', 'on', 'ON'] as $benar) {
            $this->assertTrue(OpsiCetak::hemat($benar), "'{$benar}' harus dianggap aktif");
        }

        foreach ([null, '', '0', 'tidak', 'false'] as $salah) {
            $this->assertFalse(OpsiCetak::hemat($salah));
        }
    }
}
