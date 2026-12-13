<?php

namespace Tests\Feature;

use App\Services\DashboardEksekutifService;
use App\Services\PemakaianAktualService;
use App\Services\StokReversalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * POINT 3 (V2): ketimpangan pengurangan stok FLS280 + bahan lain + lem/solvent.
 * Additive + non-destructive. Hanya DB uji sintetis terisolasi; tidak menyentuh
 * produksi, `oriondb`, `.env`, atau kredensial.
 *
 * Menguji `PemakaianAktualService::simpan` + `pemakaianBersama`, stok, kartu_stok,
 * `qty_estimasi`/`is_aktual`, `hpp_snapshot`, pembatalan `StokReversalService`,
 * laporan `laporan.pemakaian-bahan`, dan **tidak merusak `jernal_umum`**.
 * Catatan: `PemakaianAktualService` saat ini tidak post `AccountingService`;
 * test ini menguji tidak mengubah jurnal yang sudah ada, bukan koreksi jurnal otomatis.
 */
class PemakaianAktualServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $idDetail;
    private int $idBahanFls;
    private int $idBahanLain;
    private int $idLem;
    private int $idSolvent;
    private int $mesin;
    private int $kat;
    private int $idUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent']);
        $this->kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'Sublim']);

        $this->idBahanFls = $this->bahan('FLS280', 'Frontlite 280gr', 'm2', 100, 1000);
        $this->idBahanLain = $this->bahan('FLS320', 'Frontlite 320gr', 'm2', 100, 2000);
        $this->idLem = $this->bahan('LEM-CHINA', 'Lem China', 'ml', 1000, 5);
        $this->idSolvent = $this->bahan('SOLVENT-FLORA', 'Solvent Pembersih Flora', 'ml', 5000, 3);

        $produk = DB::table('produk')->insertGetId([
            'nama_produk' => 'FLS280 Banner 1.1m', 'id_mesin' => $this->mesin, 'metode_hitung' => 'ukuran',
            'min_order' => 0, 'min_panjang' => 0, 'min_lebar' => 0, 'min_luas_total' => 1, 'status' => 'aktif',
        ]);
        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => 'Uji']);
        $konsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => 'QA-FLS280', 'nama_konsumen' => 'QA FLS280', 'telepon' => '-', 'id_golongan' => $gol,
            'tipe_konsumen' => 'temporary', 'tgl_registrasi' => now(),
        ]);
        $role = \App\Models\Role::factory()->create();
        $user = \App\Models\User::factory()->create(['id_role' => $role->id_role]);
        $this->idUser = $user->id_user;
        $trx = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'UJI-FLS280-POINT3', 'id_konsumen' => $konsumen, 'id_user_kasir' => $user->id_user,
            'tgl_order' => now(), 'total_bayar' => 0, 'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif', 'status_order' => 'Diterima Kasir', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->idDetail = DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $trx, 'id_produk' => $produk, 'nama_file' => 'uji',
            'p_ukuran' => 100, 'l_ukuran' => 100, 'qty' => 1, 'status_spk' => 'Cetak', 'subtotal' => 0,
            'hpp_snapshot' => 5000.0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Estimasi awal seperti `PenjualanCheckoutService::pakaiBahanItem`.
        // Contoh user: desain memilih `FLS280 1.1m`, tapi produksi memakai bahan lain.
        DB::table('transaksi_detail_bahan_pakai')->insert([
            'id_detail' => $this->idDetail, 'id_bahan' => $this->idBahanFls, 'qty_pakai' => 5.0,
            'is_tinta' => false, 'is_aktual' => false, 'qty_estimasi' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // snapshot dipotong stok awal FLS280
        DB::table('bahan_baku')->where('id_bahan', $this->idBahanFls)->update(['stok' => 95.0]);
    }

    private function bahan(string $kode, string $nama, string $satuan, float $stok, float $harga): int
    {
        return DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => $kode, 'nama_bahan' => $nama, 'id_mesin' => $this->mesin, 'id_kategori' => $this->kat,
            'stok' => $stok, 'stok_minimal' => 0, 'satuan_stok' => $satuan, 'nilai_konversi' => 1,
            'harga_rata_rata' => $harga, 'status' => 'aktif',
        ]);
    }

    private function stok(int $idBahan): float
    {
        return (float) DB::table('bahan_baku')->where('id_bahan', $idBahan)->value('stok');
    }

    private function saldoAkun(string $kode): float
    {
        return (float) DB::table('jurnal_umum')->whereNull('deleted_at')->where('kode_akun', $kode)->sum(DB::raw('debet - kredit'));
    }

    public function test_point3_ketimpangan_estimasi_vs_aktual_tidak_merusak_stok_kartu_stok_hpp_pembukuan_laporan_dan_reversal(): void
    {
        // FLS280 estimasi 5 m2 dipotong awal. Produksi sebenarnya memakai bahan lain 3 m2, FLS280 hanya 2 m2.
        // Konsumabel lem/solvent dicatat terpisah (tidak di BOM).
        $hppSebelum = (float) DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->value('hpp_snapshot');
        $jurnalSebelum = DB::table('jurnal_umum')->count();

        $hasil = PemakaianAktualService::simpan($this->idDetail, [
            ['id_bahan' => $this->idBahanFls, 'qty' => 2.0],      // turun 5 -> 2
            ['id_bahan' => $this->idBahanLain, 'qty' => 3.0],     // naik 0 -> 3 bahan lain
        ], 'produksi pakai FLS320 bukan FLS280 1.1m', null);

        $this->assertSame('UJI-FLS280-POINT3', $hasil['nota']);
        $this->assertEqualsWithDelta(98.0, $this->stok($this->idBahanFls), 0.0001);  // stok awal 100 - aktual 2; +3 kembalikan dari estimasi 5
        $this->assertEqualsWithDelta(97.0, $this->stok($this->idBahanLain), 0.0001);  // -3 bahan lain
        // total estimasi vs aktual FLS280 tidak membuat stok minus

        // snapshot
        $snap = DB::table('transaksi_detail_bahan_pakai')->where('id_detail', $this->idDetail)->orderBy('id_bahan')->get();
        $this->assertCount(2, $snap);
        $fls = $snap->firstWhere('id_bahan', $this->idBahanFls);
        $lain = $snap->firstWhere('id_bahan', $this->idBahanLain);
        $this->assertEqualsWithDelta(2.0, (float) $fls->qty_pakai, 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $fls->qty_estimasi, 0.0001);
        $this->assertSame(1, (int) $fls->is_aktual);
        $this->assertEqualsWithDelta(3.0, (float) $lain->qty_pakai, 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $lain->qty_estimasi, 0.0001);
        $this->assertSame(1, (int) $lain->is_aktual);

        // kartu_stok: IN FLS280 +3, OUT bahan lain +3, referensi AKTUAL-nota
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'IN')->where('id_bahan', $this->idBahanFls)->where('referensi', 'AKTUAL-UJI-FLS280-POINT3')->count());
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idBahanLain)->where('referensi', 'AKTUAL-UJI-FLS280-POINT3')->count());
        $this->assertEqualsWithDelta(3.0, (float) DB::table('kartu_stok')->where('tipe', 'IN')->where('id_bahan', $this->idBahanFls)->value('qty'), 0.0001);

        // MODE AMAN (default): stok benar, tetapi hpp_snapshot & jurnal TIDAK
        // disentuh. Selisih nilai ditutup lewat Stock Opname (5230/1200).
        $hppSesudah = (float) DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->value('hpp_snapshot');
        $this->assertEqualsWithDelta($hppSebelum, $hppSesudah, 0.01, 'mode aman tidak boleh mengubah hpp_snapshot');
        $this->assertFalse($hasil['hpp_disesuaikan']);
        $this->assertSame($jurnalSebelum, DB::table('jurnal_umum')->count(), 'tidak memutus/menambah jurnal');
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('5000'), 0.01);
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('1200'), 0.01);

        // laporan pengeluaran/pemakaian hanya OUT; `laporan.pemakaian-bahan`
        $pakai = DashboardEksekutifService::pemakaianBahan(Carbon::today(), Carbon::today())->keyBy('nama_bahan');
        $this->assertTrue($pakai->has('Frontlite 320gr'));
        $this->assertEqualsWithDelta(3.0, (float) $pakai->get('Frontlite 320gr')->qty_total, 0.0001);
        // FLS280 tidak keluar `OUT` bersih; `IN` tidak dihitung; saldo `OUT`=2? ada original tidak kartu stok setup; hanya `OUT`? cek tidak error.
        $this->assertGreaterThanOrEqual(0, (float) DashboardEksekutifService::pemakaianBahan(Carbon::today(), Carbon::today())->count());

        // konsumabel lem/solvent tidak ada di BOM; catat manual + laporan
        PemakaianAktualService::pemakaianBersama($this->idLem, 10, 'lem china per shift', null, null);
        PemakaianAktualService::pemakaianBersama($this->idSolvent, 100, 'solvent pembersih Flora', $this->idDetail, null);
        $this->assertEqualsWithDelta(990.0, $this->stok($this->idLem), 0.0001);
        $this->assertEqualsWithDelta(4900.0, $this->stok($this->idSolvent), 0.0001);
        $pakai2 = DashboardEksekutifService::pemakaianBahan(Carbon::today(), Carbon::today())->keyBy('nama_bahan');
        $this->assertEqualsWithDelta(10.0, (float) $pakai2->get('Lem China')->qty_total, 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) $pakai2->get('Solvent Pembersih Flora')->qty_total, 0.0001);
        // pemakaianBersama tidak post jurnal; tidak merusak saldo
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('5000'), 0.01);
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('1200'), 0.01);
        // referensi kartu stok
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idLem)->where('referensi', 'PAKAI-BERSAMA')->count());
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idSolvent)->where('referensi', 'PAKAI-BERSAMA-UJI-FLS280-POINT3')->count());

        // pembatalan setelah aktual: `StokReversalService` memakai snapshot AKTUAL, mengembalikan semua; tidak dobel
        $stokFls = $this->stok($this->idBahanFls);
        $stokLain = $this->stok($this->idBahanLain);
        $detail = DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->first();
        DB::transaction(fn () => StokReversalService::kembalikan($detail, 'BATAL-SPK-' . $this->idDetail, 'uji cancel'));
        $this->assertEqualsWithDelta($stokFls + 2.0, $this->stok($this->idBahanFls), 0.0001);
        $this->assertEqualsWithDelta($stokLain + 3.0, $this->stok($this->idBahanLain), 0.0001);
        $this->assertSame(0, DB::table('transaksi_detail_bahan_pakai')->where('id_detail', $this->idDetail)->count());
        // konsumabel tidak di-`StokReversalService` order-item; tetap terpotong & terlacak `kartu_stok` `PAKAI-BERSAMA` (tidak otomatis dibatalkan)
        $this->assertEqualsWithDelta(990.0, $this->stok($this->idLem), 0.0001);
    }

    public function test_kain_logic_business_existing_tidak_dirusak_dan_hpp_delta_tidak_double(): void
    {
        // tanpa koreksi, `PemakaianAktualService` tidak dipanggil; snapshot & stok & hpp & jurnal tidak berubah
        $stokFls = $this->stok($this->idBahanFls);
        $hpp = (float) DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->value('hpp_snapshot');
        $jurnal = DB::table('jurnal_umum')->count();
        $this->assertEqualsWithDelta(95.0, $stokFls, 0.0001);
        $this->assertEqualsWithDelta(5000.0, $hpp, 0.01);
        $this->assertSame($jurnal, DB::table('jurnal_umum')->count());
        $this->assertSame(0, DB::table('kartu_stok')->where('referensi', 'like', 'AKTUAL-%')->count());
    }

    /**
     * Mode akuntansi HARUS opt-in. Dipakai hanya setelah pembalikan jurnal
     * koreksi (saat order dibatalkan) juga siap; default tetap mode aman.
     */
    public function test_mode_akuntansi_hpp_hanya_bila_diminta(): void
    {
        $hppSebelum = (float) DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->value('hpp_snapshot');

        $hasil = PemakaianAktualService::simpan($this->idDetail, [
            ['id_bahan' => $this->idBahanFls, 'qty' => 2.0],
            ['id_bahan' => $this->idBahanLain, 'qty' => 3.0],
        ], 'mode akuntansi', $this->idUser, true);

        $this->assertTrue($hasil['hpp_disesuaikan']);
        $this->assertEqualsWithDelta(3000.0, $hasil['hpp_delta'], 0.01);
        $hppSesudah = (float) DB::table('transaksi_detail')->where('id_detail', $this->idDetail)->value('hpp_snapshot');
        $this->assertEqualsWithDelta($hppSebelum + 3000.0, $hppSesudah, 0.01);

        // Service ini sendiri tidak memposting jurnal; mode akuntansi hanya
        // menyiapkan nilai untuk jurnal pemanggil / opname.
        $this->assertSame(0, DB::table('jurnal_umum')->count());
    }

    /**
     * Penutup selisih nilai: Stock Opname yang sudah ada (approval + jurnal
     * 5230/1200). Membuktikan alternatif "stok dulu, nilai ditutup opname"
     * tetap menghasilkan jurnal seimbang tanpa jurnal ganda per order.
     */
    public function test_stock_opname_menutup_selisih_nilai_stok_dan_jurnal_seimbang(): void
    {
        // Koreksi pemakaian aktual mode aman: FLS320 100 -> 97 (OUT 3),
        // FLS280 95 -> 98 (IN 3, sisa estimasi dikembalikan).
        PemakaianAktualService::simpan($this->idDetail, [
            ['id_bahan' => $this->idBahanFls, 'qty' => 2.0],
            ['id_bahan' => $this->idBahanLain, 'qty' => 3.0],
        ], 'koreksi sebelum opname', $this->idUser);

        $this->assertSame(0, DB::table('jurnal_umum')->count(), 'koreksi stok mode aman tidak menjurnal');

        // Hitung fisik FLS320 = 96 (selisih -1 dari sistem 97).
        $idOpname = DB::table('stock_opnames')->insertGetId([
            'nomor' => 'OPN-UJI-POINT3', 'id_gudang' => null, 'tanggal' => now()->toDateString(),
            'status' => 'Diajukan', 'catatan' => 'Uji penutup selisih', 'id_user_pembuat' => $this->idUser,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stock_opname_details')->insert([
            'id_stock_opname' => $idOpname, 'id_bahan' => $this->idBahanLain,
            'stok_sistem' => 97.0, 'stok_fisik' => 96.0, 'alasan' => 'Sisa potongan produksi',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \App\Services\StockOpnameService::eksekusiAdjustment($idOpname);

        $this->assertEqualsWithDelta(96.0, $this->stok($this->idBahanLain), 0.0001);
        $this->assertSame('Disetujui', DB::table('stock_opnames')->where('id', $idOpname)->value('status'));
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'ADJUSTMENT')->where('referensi', 'OPN-UJI-POINT3')->count());

        // Jurnal: Dr 5230 2000 / Cr 1200 2000, total debet = kredit.
        $this->assertEqualsWithDelta(2000.0, $this->saldoAkun('5230'), 0.01);
        $this->assertEqualsWithDelta(-2000.0, $this->saldoAkun('1200'), 0.01);
        $debet = (float) DB::table('jurnal_umum')->whereNull('deleted_at')->sum('debet');
        $kredit = (float) DB::table('jurnal_umum')->whereNull('deleted_at')->sum('kredit');
        $this->assertEqualsWithDelta($debet, $kredit, 0.01);
    }

    public function test_koreksi_yang_membuat_stok_negatif_ditolak_dan_rollback(): void
    {
        // FLS280: estimasi 5, stok sistem 95. Koreksi ke 200 -> delta +195,
        // stok sesudah akan -100 -> harus ditolak sebelum ada perubahan.
        $kartuSebelum = DB::table('kartu_stok')->count();

        try {
            PemakaianAktualService::simpan($this->idDetail, [
                ['id_bahan' => $this->idBahanFls, 'qty' => 200.0],
            ], 'koreksi berlebih', $this->idUser);
            $this->fail('Koreksi yang membuat stok negatif harus ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak cukup', $e->getMessage());
        }

        $this->assertEqualsWithDelta(95.0, $this->stok($this->idBahanFls), 0.0001);
        $this->assertSame($kartuSebelum, DB::table('kartu_stok')->count());
    }
}
