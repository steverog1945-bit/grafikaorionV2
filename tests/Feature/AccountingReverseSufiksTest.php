<?php

namespace Tests\Feature;

use App\Services\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K1: reversePenjualan() harus ikut membalik jurnal nota yang referensinya
 * memakai sufiks "-susulan" (PenjualanCheckoutService) dan
 * "-dari-penawaran" (QuotationController), tetapi TIDAK jurnal pembayaran
 * "-BYR-<urut>" (uang yang benar-benar diterima).
 */
class AccountingReverseSufiksTest extends TestCase
{
    use RefreshDatabase;

    private function saldoAkun(string $kode): float
    {
        $r = DB::table('jurnal_umum')->where('kode_akun', $kode)
            ->selectRaw('COALESCE(SUM(debet),0) d, COALESCE(SUM(kredit),0) k')->first();

        return round((float) $r->d - (float) $r->k, 2);
    }

    private function buatJurnal(): void
    {
        AccountingService::postPenjualan('INV-K1-1', 100000, 10000);
        AccountingService::postPenjualan('INV-K1-1-susulan', 50000, 5000);
        AccountingService::postPenjualan('INV-K1-1-dari-penawaran', 25000, 2500);
        AccountingService::postPembayaran('INV-K1-1', 40000, 'Tunai'); // ref INV-K1-1-BYR-1
    }

    public function test_reverse_penjualan_membalik_semua_sufiks_kecuali_pembayaran(): void
    {
        $this->buatJurnal();

        AccountingService::reversePenjualan('INV-K1-1');

        // Pendapatan & HPP dari base+susulan+penawaran habis dibalik.
        $this->assertEquals(0.0, $this->saldoAkun('4000'), 'Pendapatan penjualan');
        $this->assertEquals(0.0, $this->saldoAkun('5000'), 'HPP');
        $this->assertEquals(0.0, $this->saldoAkun('1200'), 'Persediaan bahan');

        // Piutang tersisa kredit sebesar pembayaran (uang diterima, jurnalnya
        // sengaja tidak dibalik oleh reversePenjualan).
        $this->assertEquals(-40000.0, $this->saldoAkun('1100'), 'Piutang usaha');
        $this->assertEquals(40000.0, $this->saldoAkun('1000'), 'Kas');
    }

    public function test_reverse_tanpa_hpp_tetap_membalik_sufiks_tanpa_menyentuh_hpp(): void
    {
        $this->buatJurnal();

        AccountingService::reversePenjualan('INV-K1-1', false);

        $this->assertEquals(0.0, $this->saldoAkun('4000'), 'Pendapatan penjualan');
        $this->assertEquals(-40000.0, $this->saldoAkun('1100'), 'Piutang usaha');
        $this->assertEquals(17500.0, $this->saldoAkun('5000'), 'HPP dibiarkan');
        $this->assertEquals(-17500.0, $this->saldoAkun('1200'), 'Persediaan dibiarkan');
    }
}
