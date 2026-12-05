<?php

namespace Tests\Feature;

use App\Models\JerseyOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardEksekutifService;
use App\Services\JerseyAccountingService;
use App\Services\JerseyStokService;
use App\Services\JerseySublimeStokService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Additive Sublime Paper + Tinta Sublime stock reduction untuk `order jersey`,
 * diuji sampai status order `selesai`. Tidak mengubah logic kain
 * `JerseyStokService::potong()`; kalau tidak ada `jersey_sublime_usage`,
 * tidak ada perubahan. Laporan `kartu_stok OUT` +
 * `DashboardEksekutifService::pemakaianBahan`.
 */
class JerseySublimeStokTest extends TestCase
{
    use RefreshDatabase;

    private int $idOrder;
    private int $idSublimePaper;
    private int $idTintaSublime;
    private int $idKain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role]));

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'sublime']);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'Sublime']);

        $this->idKain = $this->bahan($mesin, $kat, 'KAIN-TEST', 'KAIN TEST', 'kg', 100, 2000);
        $this->idSublimePaper = $this->bahan($mesin, $kat, 'SUBLIME-PAPER', 'SUBLIME PAPER', 'lembar', 100, 500);
        $this->idTintaSublime = $this->bahan($mesin, $kat, 'TNT-SUBLIME', 'TINTA SUBLIME (CMYK)', 'ml', 10000, 20);

        $mat = DB::table('jersey_materials')->insertGetId(['name' => 'KAIN TEST', 'is_active' => 1, 'id_bahan' => $this->idKain, 'created_at' => now(), 'updated_at' => now()]);
        $this->idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-SUBLIME-1', 'order_date' => now()->toDateString(), 'customer_name' => 'Tim Uji',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('jersey_order_lines')->insert([
            'jersey_order_id' => $this->idOrder, 'jersey_material_id' => $mat, 'nama_barang' => 'Jersey',
            'thumbnail' => 'x.jpg', 'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function bahan(int $mesin, int $kat, string $kode, string $nama, string $satuan, float $stok, float $harga): int
    {
        return DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => $kode, 'nama_bahan' => $nama, 'id_mesin' => $mesin, 'id_kategori' => $kat,
            'stok' => $stok, 'harga_rata_rata' => $harga, 'nilai_konversi' => 1, 'satuan_stok' => $satuan, 'status' => 'aktif',
        ]);
    }

    private function stok(int $idBahan): float
    {
        return (float) DB::table('bahan_baku')->where('id_bahan', $idBahan)->value('stok');
    }

    private function saldoAkun(string $kode): float
    {
        return (float) DB::table('jurnal_umum')->where('kode_akun', $kode)->sum(DB::raw('debet - kredit'));
    }

    public function test_status_selesai_memotong_sublime_paper_dan_tinta_sublime_plus_laporan_pengeluaran_dan_pemakaian(): void
    {
        // Produksi mencatat pemakaian aktual (satuan stok: lembar + ml). Tidak menambah kg kain.
        JerseySublimeStokService::catatUsage($this->idOrder, $this->idSublimePaper, 2, 2, true, 'produksi', 'sublime paper test');
        JerseySublimeStokService::catatUsage($this->idOrder, $this->idTintaSublime, 100, 100, true, 'produksi', 'tinta sublime test');

        // Jersey accounting pendapatan (existing; tidak diubah).
        DB::table('jersey_orders')->where('id', $this->idOrder)->update(['total' => 100000]);
        DB::table('jersey_orders')->where('id', $this->idOrder)->update(['status' => 'selesai']);

        DB::transaction(function () {
            $order = JerseyOrder::find($this->idOrder);
            $order->update(['status' => 'selesai']); // status menunjukkan selesai
            JerseyStokService::selaraskan($order);
            JerseyAccountingService::sinkronPendapatan($order->fresh());
        });

        // status
        $this->assertSame('selesai', DB::table('jersey_orders')->where('id', $this->idOrder)->value('status'));
        $this->assertNotNull(DB::table('jersey_orders')->where('id', $this->idOrder)->value('stok_dipotong_at'));

        // stok sublime terpotong; kain tidak karena tidak ada kg kain
        $this->assertEqualsWithDelta(98.0, $this->stok($this->idSublimePaper), 0.0001);   // 100 - 2 lembar
        $this->assertEqualsWithDelta(9900.0, $this->stok($this->idTintaSublime), 0.0001);  // 10000 - 100 ml
        $this->assertEqualsWithDelta(100.0, $this->stok($this->idKain), 0.0001);

        // laporan pengeluaran: kartu_stok OUT
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idSublimePaper)->where('referensi', 'JRS-SUBLIME-1-SUBLIME')->count());
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idTintaSublime)->where('referensi', 'JRS-SUBLIME-1-SUBLIME')->count());
        $this->assertEqualsWithDelta(2.0, (float) DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idSublimePaper)->value('qty'), 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idTintaSublime)->value('qty'), 0.0001);

        // snapshot pengeluaran sublime + biaya; kain `jersey_order_potong_stok` tidak dimodifikasi oleh sublime
        $this->assertEqualsWithDelta(1000.0, (float) DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $this->idOrder)->where('id_bahan', $this->idSublimePaper)->value('biaya'), 0.01); // 2*500
        $this->assertEqualsWithDelta(2000.0, (float) DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $this->idOrder)->where('id_bahan', $this->idTintaSublime)->value('biaya'), 0.01); // 100*20
        $this->assertSame(0, DB::table('jersey_order_potong_stok')->where('id_bahan', $this->idSublimePaper)->count());
        $this->assertSame(0, DB::table('jersey_order_potong_stok')->where('id_bahan', $this->idTintaSublime)->count());

        // tidak potong dobel
        DB::transaction(fn () => JerseyStokService::selaraskan(JerseyOrder::find($this->idOrder)));
        $this->assertEqualsWithDelta(98.0, $this->stok($this->idSublimePaper), 0.0001);
        $this->assertEqualsWithDelta(9900.0, $this->stok($this->idTintaSublime), 0.0001);

        // laporan pemakaian bahan: kartu_stok OUT, qty_total tidak nol; nilai_susut (RW/WS) tetap 0
        $dari = Carbon::today();
        $sampai = Carbon::today();
        $pakai = DashboardEksekutifService::pemakaianBahan($dari, $sampai)->keyBy('nama_bahan');
        $this->assertTrue($pakai->has('SUBLIME PAPER'));
        $this->assertTrue($pakai->has('TINTA SUBLIME (CMYK)'));
        $this->assertEqualsWithDelta(2.0, (float) $pakai->get('SUBLIME PAPER')->qty_total, 0.0001);
        $this->assertEqualsWithDelta(2.0, (float) $pakai->get('SUBLIME PAPER')->qty_pemakaian, 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) $pakai->get('TINTA SUBLIME (CMYK)')->qty_total, 0.0001);
        $this->assertEqualsWithDelta(500.0, (float) $pakai->get('SUBLIME PAPER')->harga_rata_rata, 0.01);
        $this->assertEqualsWithDelta(20.0, (float) $pakai->get('TINTA SUBLIME (CMYK)')->harga_rata_rata, 0.01);

        // pembukuan: sublime Dr HPP/Cr Persediaan; jersey pendapatan Cr 4300; tidak double-count kain
        $this->assertEqualsWithDelta(3000.0, $this->saldoAkun('5000'), 0.01);   // 1000 + 2000
        $this->assertEqualsWithDelta(-3000.0, $this->saldoAkun('1200'), 0.01); // Cr persediaan
        $this->assertEqualsWithDelta(-100000.0, $this->saldoAkun('4300'), 0.01); // pendapatan jersey
        $this->assertEqualsWithDelta(100000.0, $this->saldoAkun('1100'), 0.01);  // piutang

        // kain logic existing tidak rusak
        $this->assertSame(0, DB::table('jersey_order_potong_stok')->count());
    }

    public function test_batal_dari_selesai_mengembalikan_sublime_dan_mereversal_hpp(): void
    {
        JerseySublimeStokService::catatUsage($this->idOrder, $this->idSublimePaper, 3, 3, true, 'produksi');
        JerseySublimeStokService::catatUsage($this->idOrder, $this->idTintaSublime, 50, 50, true, 'produksi');

        DB::transaction(function () {
            $order = JerseyOrder::find($this->idOrder);
            $order->update(['status' => 'selesai']);
            JerseyStokService::selaraskan($order);
        });

        $this->assertEqualsWithDelta(97.0, $this->stok($this->idSublimePaper), 0.0001);
        $this->assertEqualsWithDelta(9950.0, $this->stok($this->idTintaSublime), 0.0001);
        $this->assertEqualsWithDelta(2500.0, $this->saldoAkun('5000'), 0.01); // 1500 + 1000

        DB::transaction(fn () => JerseyStokService::kembalikan(JerseyOrder::find($this->idOrder)));

        $this->assertEqualsWithDelta(100.0, $this->stok($this->idSublimePaper), 0.0001);
        $this->assertEqualsWithDelta(10000.0, $this->stok($this->idTintaSublime), 0.0001);
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'IN')->where('id_bahan', $this->idSublimePaper)->where('referensi', 'JRS-SUBLIME-1-SUBLIME-KEMBALI')->count());
        $this->assertSame(0, DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $this->idOrder)->count());
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('5000'), 0.01);
        $this->assertEqualsWithDelta(0.0, $this->saldoAkun('1200'), 0.01);
    }

    public function test_http_kartu_pemakaian_sublime_menyimpan_dan_halaman_detail_menampilkannya(): void
    {
        $this->get(route('jersey.orders.show', $this->idOrder))
            ->assertOk()
            ->assertSee('Pemakaian Sublime Paper')
            ->assertSee('SUBLIME PAPER');

        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idSublimePaper,
            'qty' => 4,
            'qty_estimasi' => 5,
            'catatan' => 'uji form',
        ])->assertRedirect();

        $this->assertSame(1, DB::table('jersey_sublime_usage')->where('jersey_order_id', $this->idOrder)->count());
        $this->assertEqualsWithDelta(4.0, (float) DB::table('jersey_sublime_usage')->where('jersey_order_id', $this->idOrder)->value('qty'), 0.0001);

        $this->get(route('jersey.orders.show', $this->idOrder))
            ->assertOk()
            ->assertSee('uji form');

        DB::transaction(function () {
            $order = JerseyOrder::find($this->idOrder);
            $order->update(['status' => 'selesai']);
            JerseyStokService::selaraskan($order);
        });
        $this->assertEqualsWithDelta(96.0, $this->stok($this->idSublimePaper), 0.0001);
    }

    public function test_tanpa_baris_sublime_usage_tidak_mengganggu_logic_kain_yang_ada(): void
    {
        $order = JerseyOrder::find($this->idOrder);
        DB::table('jersey_order_lines')->where('jersey_order_id', $this->idOrder)->update(['qty' => 1]);
        DB::table('jersey_order_line_materials')->insert([
            'jersey_order_line_id' => DB::table('jersey_order_lines')->where('jersey_order_id', $this->idOrder)->value('id'),
            'nama_barang' => 'Body', 'penggunaan_kg' => 1.0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::transaction(function () use ($order) {
            $order->update(['status' => 'selesai']);
            JerseyStokService::selaraskan($order);
        });

        // kain existing terpotong; sublime tidak karena tidak ada usage
        $this->assertEqualsWithDelta(99.0, $this->stok($this->idKain), 0.0001);
        $this->assertEqualsWithDelta(100.0, $this->stok($this->idSublimePaper), 0.0001);
        $this->assertEqualsWithDelta(10000.0, $this->stok($this->idTintaSublime), 0.0001);
        $this->assertSame(0, DB::table('jersey_sublime_potong_stok')->count());
        $this->assertSame(1, DB::table('jersey_order_potong_stok')->where('id_bahan', $this->idKain)->count());
    }
}
