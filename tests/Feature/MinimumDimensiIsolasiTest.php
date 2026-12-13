<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Isolasi minimum order per produk (kasus nyata STIKER EXILO 153):
 *  - Produk indoor dengan min_panjang/min_lebar (153x20): ukuran di bawah
 *    lantai dimensi DITOLAK server saat simpan (T4), walaupun luasnya
 *    (100x48 = 0,48 m2) sudah di atas min_order luasnya (0,31 m2).
 *  - Produk FLS280 (min_panjang = min_lebar = 0, minimum berbasis
 *    min_luas_total + kelompok): jalur dimensi tidak pernah memblokir —
 *    ukuran 100x48 tetap tersimpan via mekanisme luas kelompoknya sendiri.
 *
 * Pasangan sisi layar ada di tests/e2e/minimum-order.spec.js.
 */
class MinimumDimensiIsolasiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $gol;
    private int $kons;
    private int $bahanA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        $this->actingAs($this->admin);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'M1', 'tipe_mesin' => 'Cetak']);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'K']);
        $m2 = DB::table('satuan')->insertGetId(['nama_satuan' => 'm2', 'nilai_konversi' => 1]);
        $this->bahanA = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'BA', 'nama_bahan' => 'Bahan A', 'id_mesin' => $mesin, 'id_kategori' => $kat,
            'stok' => 1000, 'nilai_konversi' => 1, 'lebar_roll' => 1.53, 'satuan_stok' => 'm2',
            'id_satuan_hitung' => $m2, 'id_satuan_stok' => $m2, 'status' => 'aktif', 'harga_rata_rata' => 1000,
        ]);
        $this->gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $this->kons = DB::table('konsumen')->insertGetId([
            'nama_konsumen' => 'Kons Uji', 'telepon' => '1', 'alamat' => '-', 'id_golongan' => $this->gol,
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        DB::table('kas_harian')->insert(['tgl_kas' => now()->toDateString(), 'id_user' => $this->admin->id_user, 'saldo_awal' => 0, 'status_lock' => 'open', 'created_at' => now()->subMinute()]);
    }

    private function produkIndoorMinimumDimensi(): int
    {
        // Persis STIKER EXILO 153 asli: min 153x20, min_order luas 0,31.
        $id = DB::table('produk')->insertGetId([
            'nama_produk' => 'STIKER EXILO 153 UJI', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
            'min_panjang' => 153, 'min_lebar' => 20, 'min_order' => 0.31, 'min_luas_total' => 0, 'kelompok_minimum' => null,
        ]);
        DB::table('bom_detail')->insert(['id_produk' => $id, 'id_bahan' => $this->bahanA, 'cara_hitung_pemakaian' => '(P*L)/10000', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('setting_harga')->insert(['id_produk' => $id, 'id_golongan' => $this->gol, 'range_min' => 0.01, 'harga_jual' => 50000]);

        return $id;
    }

    private function produkFls280(): int
    {
        // Persis FLS280 asli: tanpa lantai dimensi, minimum berbasis luas kelompok.
        $id = DB::table('produk')->insertGetId([
            'nama_produk' => 'FLS280 UJI', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
            'min_panjang' => 0, 'min_lebar' => 0, 'min_order' => 0, 'min_luas_total' => 1, 'kelompok_minimum' => 'FLS280',
        ]);
        DB::table('bom_detail')->insert(['id_produk' => $id, 'id_bahan' => $this->bahanA, 'cara_hitung_pemakaian' => '(P*L)/10000', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('setting_harga')->insert(['id_produk' => $id, 'id_golongan' => $this->gol, 'range_min' => 0.01, 'harga_jual' => 50000]);

        return $id;
    }

    private function item(int $idProduk, float $p, float $l): array
    {
        return [
            'id_produk' => $idProduk, 'nama_file' => 'uji.pdf', 'p' => $p, 'l' => $l, 'qty_input' => 1,
            'biaya_cetak' => round(50000 * (($p * $l / 10000) * 1), 2), 'biaya_desain' => 0, 'siap_cetak' => false,
        ];
    }

    private function store(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/penjualan/store', [
            'id_konsumen' => $this->kons, 'id_golongan' => $this->gol, 'submit_id' => 'iso-' . uniqid(),
            'items' => $items,
        ]);
    }

    public function test_exilo_100x48_ditolak_karena_panjang_di_bawah_minimum(): void
    {
        $id = $this->produkIndoorMinimumDimensi();

        // Luas 0,48 m2 > min_order 0,31 m2 — tetap ditolak karena lantai
        // dimensi per baris (bukan luas) yang berlaku untuk produk ini.
        $resp = $this->store([$this->item($id, 100, 48)]);
        $resp->assertStatus(422);
        $this->assertStringContainsString('panjang 100 cm di bawah minimum (153 cm)', (string) $resp->json('msg'));
        $this->assertSame(0, DB::table('transaksi')->count());
    }

    public function test_exilo_persis_minimum_dan_di_atasnya_diterima(): void
    {
        $id = $this->produkIndoorMinimumDimensi();

        $this->store([$this->item($id, 153, 48)])->assertOk();
        $this->assertSame(1, DB::table('transaksi')->count());
    }

    public function test_fls280_tanpa_minimum_dimensi_tidak_diblokir_jalur_dimensi(): void
    {
        $id = $this->produkFls280();

        // Ukuran yang sama persis (100x48) pada produk FLS280: jalur dimensi
        // tidak berlaku (min 0), penyimpanan mengikuti mekanisme luas
        // kelompok FLS280 sendiri — tidak ikut tertolak seperti EXILO.
        $this->store([$this->item($id, 100, 48)])->assertOk();
        $this->assertSame(1, DB::table('transaksi')->count());
        $this->assertSame(1, DB::table('transaksi_detail')->where('id_produk', $id)->count());
    }
}
