<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DashboardEksekutifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HPP TOTAL = bahan + listrik printing + curring + overhead tetap, di SEMUA
 * halaman yang melaporkan HPP - bukan hanya Laporan HPP, dan bukan hanya bahan.
 * Angka di sini data sintetis uji, bukan data produksi.
 */
class HppSemuaSektorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $idProduk;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);

        $idMesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'Mesin Uji Sektor', 'tipe_mesin' => 'Digital']);
        $this->idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Sektor', 'metode_hitung' => 'quantity', 'id_mesin' => $idMesin,
        ]);
        $idGol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail']);
        $idKonsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(), 'nama_konsumen' => 'Pelanggan Uji',
            'telepon' => '1', 'alamat' => '-', 'id_golongan' => $idGol,
        ]);

        $idTransaksi = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'INV-SEKTOR', 'tipe_order' => 'Reguler', 'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $this->admin->id_user, 'tgl_order' => now(), 'total_bayar' => 500000,
            'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif', 'status_collecting' => 'Belum Diambil',
        ]);

        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idTransaksi, 'id_produk' => $this->idProduk, 'nama_file' => 'uji.pdf',
            'p_ukuran' => 100, 'l_ukuran' => 100, 'qty' => 2,
            'status_urgent' => 0, 'status_urgensi' => 'Normal', 'status_finishing' => 'Standar',
            'subtotal' => 500000, 'potongan' => 0,
            'hpp_snapshot' => 150000,
            'hpp_printing' => 10000,
            'hpp_curring' => 5000,
            'hpp_overhead' => 20000,
            'harga_jual_snapshot' => 250000, 'status_spk' => 'Selesai',
            'biaya_cetak' => 500000, 'biaya_desain' => 0,
        ]);
    }

    private function periode(): array
    {
        return [now()->startOfMonth(), now()->endOfDay()];
    }

    /** HPP total yang diharapkan dari 4 sektor yang dicatat aplikasi. */
    private function hppTotal(): float
    {
        return 150000.0 + 10000.0 + 5000.0 + 20000.0; // 185.000
    }

    public function test_dashboard_eksekutif_memakai_hpp_total(): void
    {
        [$dari, $sampai] = $this->periode();

        $r = DashboardEksekutifService::ringkasan($dari, $sampai);

        $this->assertEquals(500000.0, $r['omzet']);
        $this->assertEquals($this->hppTotal(), $r['hpp'], 'HPP dashboard harus bahan + printing + curring + overhead.');
        $this->assertEquals($this->hppTotal(), $r['biaya_aktual']);
        $this->assertEquals(315000.0, $r['laba_kotor']);
        $this->assertEquals(63.0, $r['margin']);
    }

    public function test_profitabilitas_per_dimensi_memakai_hpp_total(): void
    {
        [$dari, $sampai] = $this->periode();

        foreach (['produk', 'pelanggan', 'mesin'] as $dimensi) {
            $baris = DashboardEksekutifService::profitabilitas($dimensi, $dari, $sampai)->first();
            $this->assertNotNull($baris, $dimensi);
            $this->assertEquals($this->hppTotal(), (float) $baris->hpp, $dimensi . ' harus memakai HPP total.');
            $this->assertEquals(315000.0, (float) $baris->laba, $dimensi);
            $this->assertEquals(63.0, (float) $baris->margin, $dimensi);
        }
    }

    public function test_analisis_dan_job_costing_dan_laporan_hpp_memakai_hpp_total(): void
    {
        // /analisis: margin % = (500.000 - 185.000) / 500.000 = 63,0%.
        // Bila hanya bahan (150.000) hasilnya 70,0%.
        $this->get(route('laporan.analisis'))
            ->assertOk()
            ->assertViewHas('marginPersen', 63.0);

        // Job costing: hpp per nota = HPP total (tanpa rework/waste).
        $res = $this->get(route('laporan.job-costing', ['tgl_dari' => now()->format('Y-m-d'), 'tgl_sampai' => now()->format('Y-m-d')]))
            ->assertOk();
        $total = $res->viewData('total');
        $this->assertEquals($this->hppTotal(), (float) $total['hpp']);
        $this->assertEquals($this->hppTotal(), (float) $total['aktual']);
        $this->assertEquals(315000.0, (float) $total['laba']);

        // Laporan HPP: komponen ditampilkan terpisah dan totalnya sama.
        $resHpp = $this->get(route('laporan.hpp', ['tgl_dari' => now()->format('Y-m-d'), 'tgl_sampai' => now()->format('Y-m-d')]))
            ->assertOk();
        $this->assertEquals(150000.0, (float) $resHpp->viewData('totalHpp'));
        $this->assertEquals(10000.0, (float) $resHpp->viewData('totalHppPrinting'));
        $this->assertEquals(5000.0, (float) $resHpp->viewData('totalHppCurring'));
        $this->assertEquals(20000.0, (float) $resHpp->viewData('totalHppOverhead'));
        $this->assertEquals($this->hppTotal(), (float) $resHpp->viewData('totalHppFull'));
        $this->assertEquals(315000.0, (float) $resHpp->viewData('totalMarginFull'));

        // Breakdown per divisi juga HPP total, bukan bahan saja.
        $divisi = collect($resHpp->viewData('breakdownDivisi'))->first();
        $this->assertEquals($this->hppTotal(), (float) $divisi->total_hpp);
        $this->assertEquals(315000.0, (float) $divisi->margin);
    }

    public function test_helper_hpp_total_memuat_semua_komponen_yang_ada(): void
    {
        // Helper menjumlah kolom yang ada di database; kolom yang belum ada
        // diganti 0 sehingga laporan tetap jalan sebelum migrasi.
        $this->assertContains('hpp_printing', \App\Support\HppTotal::kolomTersedia());
        $this->assertContains('hpp_overhead', \App\Support\HppTotal::kolomTersedia());
        $sql = \App\Support\HppTotal::barisSql('d');
        $this->assertStringContainsString('COALESCE(d.hpp_snapshot, 0)', $sql);
        $this->assertStringContainsString('COALESCE(d.hpp_overhead, 0)', $sql);
    }
}
