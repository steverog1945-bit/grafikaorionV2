<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\FinishingItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Detail transaksi & SPK harus menampilkan seluruh inputan finishing operator
 * (dimensi potong/media, ukuran & jumlah keping jahit, satuan quantity), bukan
 * hanya total qty_pakai.
 */
class FinishingRincianTampilanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $idDetail;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        DB::table('roles')->where('nama_role', 'Administrator')->update(['boleh_lihat_harga' => true]);

        $idKaryawan = DB::table('karyawan')->insertGetId([
            'nama_karyawan' => 'Desainer Uji Rincian', 'bagian' => 'Desain', 'telepon' => '0812',
            'status_aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $desainer = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Operator Desain'])->id_role,
            'id_karyawan' => $idKaryawan,
        ]);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'CENTURY UJI', 'tipe_mesin' => 'Direct Print']);
        $produk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Rincian', 'metode_hitung' => 'ukuran', 'status' => 'Aktif',
            'id_mesin' => $mesin, 'spk_lengkap' => 1,
        ]);

        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $konsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(), 'nama_konsumen' => 'Konsumen Uji Rincian',
            'telepon' => '0811999', 'alamat' => '-', 'id_golongan' => $gol,
        ]);
        $idTransaksi = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'N-RINCIAN-1', 'tipe_order' => 'Reguler', 'id_konsumen' => $konsumen,
            'id_user_kasir' => $this->admin->id_user, 'tgl_order' => now(), 'total_bayar' => 1,
            'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif', 'status_order' => 'Diterima Kasir',
        ]);
        $this->idDetail = DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $idTransaksi, 'id_produk' => $produk, 'nama_file' => 'rincian.jpg',
            'p_ukuran' => 120, 'l_ukuran' => 200, 'qty' => 2, 'qty_cetak' => 7, 'subtotal' => 1,
            'status_spk' => 'Antre', 'id_desainer' => $desainer->id_user, 'biaya_desain' => 25000,
            'catatan_produksi' => "Jahit tepi\nLipat rapi",
        ]);

        $satuanPcs = DB::table('satuan')->insertGetId(['nama_satuan' => 'pcs', 'nilai_konversi' => 1]);

        $finKeping = DB::table('finishing')->insertGetId([
            'nama_finishing' => 'Jahit Keping Uji', 'harga_default' => 5000, 'metode_hitung' => 'KEPING_ROLL',
        ]);
        // keliling keping 2 x (30 + 40) / 100 = 1,4 m ; 5 keping = 7 m jahit.
        DB::table('transaksi_detail_finishing')->insert([
            'id_detail' => $this->idDetail, 'id_finishing' => $finKeping, 'status_finishing' => 'Standar',
            'qty_pakai' => 7, 'lebar_potong' => 30, 'tinggi_potong' => 40, 'biaya' => 35000,
            'catatan' => 'Benang hitam', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $finPotong = DB::table('finishing')->insertGetId([
            'nama_finishing' => 'Potong Manual A3 Uji', 'harga_default' => 450, 'metode_hitung' => 'LINEAR_GRID',
        ]);
        DB::table('transaksi_detail_finishing')->insert([
            'id_detail' => $this->idDetail, 'id_finishing' => $finPotong, 'status_finishing' => 'Standar',
            'qty_pakai' => 2.5, 'lebar_potong' => 21, 'tinggi_potong' => 29.7,
            'lebar_media' => 33, 'tinggi_media' => 48.3, 'biaya' => 10000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $finQty = DB::table('finishing')->insertGetId([
            'nama_finishing' => 'Mata Ayam Uji', 'harga_default' => 50, 'metode_hitung' => 'quantity',
            'id_satuan' => $satuanPcs,
        ]);
        DB::table('transaksi_detail_finishing')->insert([
            'id_detail' => $this->idDetail, 'id_finishing' => $finQty, 'status_finishing' => 'Standar',
            'qty_pakai' => 100, 'biaya' => 5000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_detail_transaksi_menampilkan_rincian_semua_inputan_finishing(): void
    {
        $idTransaksi = DB::table('transaksi')->value('id_transaksi');

        $this->actingAs($this->admin)->get("/penjualan/{$idTransaksi}")->assertOk()
            ->assertSee('Qty cetak: 7')
            ->assertSee('Desainer: Desainer Uji Rincian')
            ->assertSee('Biaya desain: Rp 25.000')
            ->assertSee('Catatan Produksi:')
            ->assertSee('Jahit tepi')
            ->assertSee('Jahit Keping Uji')
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping')
            ->assertSee('Jahit 7 m')
            ->assertSee('Benang hitam')
            ->assertSee('Potong Manual A3 Uji')
            ->assertSee('Potong 21 × 29,7 cm')
            ->assertSee('Media 33 × 48,3 cm')
            ->assertSee('Mata Ayam Uji')
            ->assertSee('Jumlah 100 pcs');
    }

    public function test_spk_thermal_dan_lengkap_menampilkan_rincian_finishing(): void
    {
        $this->actingAs($this->admin)->get("/spk/{$this->idDetail}/print/thermal")->assertOk()
            ->assertSee('Jahit Keping Uji')
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping')
            ->assertSee('Jahit 7 m');

        $this->actingAs($this->admin)->get("/spk/{$this->idDetail}/print/lengkap")->assertOk()
            ->assertSee('Rincian Inputan')
            ->assertSee('Jumlah Pakai')
            ->assertSee('Jahit Keping Uji')
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping')
            ->assertSee('7 m')
            ->assertSee('Potong 21 × 29,7 cm')
            ->assertSee('Media 33 × 48,3 cm')
            ->assertSee('Jumlah 100 pcs');

        $this->actingAs($this->admin)->get("/spk-desain/{$this->idDetail}")->assertOk()
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping');
    }

    public function test_laporan_order_dan_form_pembayaran_menampilkan_rincian_finishing(): void
    {
        $idTransaksi = DB::table('transaksi')->value('id_transaksi');

        $this->actingAs($this->admin)->get('/laporan/order?tgl_dari=' . now()->format('Y-m-d') . '&tgl_sampai=' . now()->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Jahit Keping Uji')
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping')
            ->assertSee('Jahit 7 m')
            ->assertSee('Benang hitam')
            ->assertSee('Potong 21 × 29,7 cm')
            ->assertSee('Media 33 × 48,3 cm')
            ->assertSee('Jumlah 100 pcs');

        $this->actingAs($this->admin)->get("/kasir/bayar-form/{$idTransaksi}")
            ->assertOk()
            ->assertSee('Jahit Keping Uji')
            ->assertSee('Keping 30 × 40 cm')
            ->assertSee('5 keping')
            ->assertSee('Jahit 7 m')
            ->assertSee('Potong 21 × 29,7 cm')
            ->assertSee('Media 33 × 48,3 cm')
            ->assertSee('Jumlah 100 pcs');
    }

    public function test_service_rincian_tahan_nilai_kosong_dan_metode_lain(): void
    {
        $keping = (object) [
            'metode_hitung' => 'KEPING_ROLL', 'qty_pakai' => 7,
            'lebar_potong' => 30, 'tinggi_potong' => 40,
        ];
        $this->assertSame(5, FinishingItemService::jumlahKeping($keping));
        $this->assertSame('Keping 30 × 40 cm · 5 keping · Jahit 7 m', FinishingItemService::rincianTeks($keping));

        // Dimensi kosong: tidak mengarang angka.
        $kosong = (object) ['metode_hitung' => 'KEPING_ROLL', 'qty_pakai' => null];
        $this->assertNull(FinishingItemService::jumlahKeping($kosong));
        $this->assertSame('', FinishingItemService::rincianTeks($kosong));

        // Metode lain tetap memakai satuan masing-masing.
        $luas = (object) ['metode_hitung' => 'luas', 'qty_pakai' => 2.5];
        $this->assertSame('Qty 2,5 m²', FinishingItemService::rincianTeks($luas));
        $keliling = (object) ['metode_hitung' => 'keliling', 'qty_pakai' => 3];
        $this->assertSame('Qty 3 m', FinishingItemService::rincianTeks($keliling));
        $quantity = (object) ['metode_hitung' => 'quantity', 'qty_pakai' => 12.5, 'nama_satuan' => null];
        $this->assertSame('Jumlah 12,5 pcs', FinishingItemService::rincianTeks($quantity));
        $this->assertNull(FinishingItemService::jumlahKeping($luas));
    }
}
