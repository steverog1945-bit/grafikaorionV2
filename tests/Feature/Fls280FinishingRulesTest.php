<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\StokReversalService;
use Database\Seeders\Fls280FinishingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ATURAN FINISHING FLS280.
 *
 * Membuktikan aturan banner FLS280 di jalur checkout nyata:
 *  1. Mata ayam pojok TIDAK disuntik otomatis; harus dipilih manual dan
 *     stok baru terpotong bila dipilih.
 *  2. Slobokan mengubah ukuran pesanan (100x50 -> 100x62) dan harga ikut tier
 *     ukuran baru, tanpa biaya finishing tambahan.
 *  3. Lebihan 2,5 cm keliling menambah bahan tanpa mengubah luas tagihan.
 *  4. Mata ayam tambahan dipilih manual, qty dan stok terpotong sesuai input.
 *  5. Reversal mengembalikan bahan tambahan + mata ayam yang dipilih manual.
 *
 * Jalankan dengan database sintetis terpisah:
 *   DB_DATABASE=percetakan_erp_finishing_v2_testing php artisan test --filter=Fls280FinishingRulesTest
 */
class Fls280FinishingRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $gol;
    private int $kons;
    private int $mesin;
    private int $kat;
    private int $satuanM2;
    private int $satuanPcs;
    private int $bahanCetak;
    private int $bahanMataAyam;
    private int $produk;

    private int $slobokanAtasBawah;
    private int $lebihan;
    private int $mataPojok;
    private int $mataTambahan;
    private int $potongPress;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        DB::table('roles')->where('nama_role', 'Administrator')->update(['boleh_lihat_harga' => true]);
        $this->actingAs($this->admin);

        $this->mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'M1', 'tipe_mesin' => 'Cetak']);
        $this->kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'K']);
        $this->satuanM2 = DB::table('satuan')->insertGetId(['nama_satuan' => 'm2', 'nilai_konversi' => 1]);
        $this->satuanPcs = DB::table('satuan')->insertGetId(['nama_satuan' => 'pcs', 'nilai_konversi' => 1]);

        $this->bahanCetak = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'FLS280', 'nama_bahan' => 'Frontlite 280', 'id_mesin' => $this->mesin, 'id_kategori' => $this->kat,
            'stok' => 100, 'nilai_konversi' => 1, 'lebar_roll' => 3.2, 'satuan_stok' => 'm2',
            'id_satuan_hitung' => $this->satuanM2, 'id_satuan_stok' => $this->satuanM2, 'status' => 'aktif', 'harga_rata_rata' => 1000,
        ]);
        $this->bahanMataAyam = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'MATA-AYAM', 'nama_bahan' => 'Mata Ayam', 'id_mesin' => $this->mesin, 'id_kategori' => $this->kat,
            'stok' => 1000, 'nilai_konversi' => 1, 'satuan_stok' => 'pcs',
            'id_satuan_hitung' => $this->satuanPcs, 'id_satuan_stok' => $this->satuanPcs, 'status' => 'aktif', 'harga_rata_rata' => 500,
        ]);

        $this->gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $this->kons = DB::table('konsumen')->insertGetId([
            'nama_konsumen' => 'Konsumen Uji FLS280', 'telepon' => '1', 'alamat' => '-', 'id_golongan' => $this->gol,
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        DB::table('kas_harian')->insert([
            'tgl_kas' => now()->toDateString(), 'id_user' => $this->admin->id_user,
            'saldo_awal' => 0, 'status_lock' => 'open', 'created_at' => now()->subMinute(),
        ]);
        DB::table('jam_kerja')->where('hari', now()->dayOfWeekIso)->update(['buka' => true]);

        $this->produk = DB::table('produk')->insertGetId([
            'nama_produk' => 'FLS280 3.2m', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
            'min_luas_total' => 0, 'kelompok_minimum' => 'FLS280',
        ]);
        DB::table('bom_detail')->insert([
            'id_produk' => $this->produk, 'id_bahan' => $this->bahanCetak,
            'cara_hitung_pemakaian' => '(P*L)/10000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('setting_harga')->insert([
            'id_produk' => $this->produk, 'id_golongan' => $this->gol, 'range_min' => 0.01, 'harga_jual' => 20000,
        ]);

        $this->slobokanAtasBawah = $this->finishing([
            'nama_finishing' => 'Slobokan Atas-Bawah', 'harga_default' => 0, 'metode_hitung' => 'sisi',
            'sisi_panjang' => 1, 'sisi_lebar' => 0, 'tambah_panjang_cm' => 0, 'tambah_lebar_cm' => 12,
            'ubah_ukuran' => 1,
        ]);
        $this->lebihan = $this->finishing([
            'nama_finishing' => 'Lebihan 2,5 cm', 'harga_default' => 0, 'metode_hitung' => 'sisi',
            'sisi_panjang' => 1, 'sisi_lebar' => 1, 'tambah_panjang_cm' => 5, 'tambah_lebar_cm' => 5,
            'ubah_ukuran' => 0,
        ]);
        $this->mataPojok = $this->finishing([
            'nama_finishing' => 'Mata Ayam Pojok (Standar)', 'harga_default' => 0, 'metode_hitung' => 'quantity',
            'id_bahan' => $this->bahanMataAyam, 'qty_bahan_per_satuan' => 1,
        ]);
        $this->mataTambahan = $this->finishing([
            'nama_finishing' => 'Mata Ayam Tambahan', 'harga_default' => 700, 'metode_hitung' => 'quantity',
            'id_bahan' => $this->bahanMataAyam, 'qty_bahan_per_satuan' => 1,
        ]);
        $this->potongPress = $this->finishing([
            'nama_finishing' => 'Potong Press Gambar', 'harga_default' => 450, 'minimum_charge' => 2000,
            'metode_hitung' => 'LINEAR_GRID',
        ]);
    }

    private function finishing(array $data): int
    {
        return DB::table('finishing')->insertGetId($data + [
            'id_satuan' => null,
            'id_bahan' => null,
            'qty_bahan_per_satuan' => null,
            'minimum_charge' => 0,
            'otomatis_kelompok' => null,
            'qty_otomatis_per_unit' => 0,
            'sisi_panjang' => 0,
            'sisi_lebar' => 0,
            'tambah_panjang_cm' => 0,
            'tambah_lebar_cm' => 0,
            'ubah_ukuran' => 0,
        ]);
    }

    private function item(float $p, float $l, array $finishing = [], float $qty = 1, ?float $biayaCetak = null): array
    {
        $item = [
            'id_produk' => $this->produk, 'nama_file' => 'fls280.pdf', 'p' => $p, 'l' => $l, 'qty_input' => $qty,
            'biaya_cetak' => $biayaCetak ?? round(20000 * (($p * $l / 10000) * $qty), 2), 'siap_cetak' => false,
        ];
        if ($finishing) {
            $item['finishing'] = $finishing;
        }

        return $item;
    }

    private function store(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/penjualan/store', [
            'id_konsumen' => $this->kons, 'id_golongan' => $this->gol, 'submit_id' => 'fls-' . uniqid(),
            'items' => $items,
        ]);
    }

    private function detail(): object
    {
        return DB::table('transaksi_detail')->orderBy('id_detail')->first();
    }

    private function stok(int $idBahan): float
    {
        return (float) DB::table('bahan_baku')->where('id_bahan', $idBahan)->value('stok');
    }

    /** 1a. Mata ayam pojok TIDAK otomatis masuk nota dan stok tidak terpotong. */
    public function test_mata_ayam_pojok_tidak_otomatis_masuk_nota(): void
    {
        $this->store([$this->item(100, 50)])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')->where('id_detail', $detail->id_detail)->get();

        $this->assertCount(0, $fin, 'tanpa memilih finishing, nota tidak boleh berisi mata ayam pojok');
        // 100 x 50 cm = 0,5 m2 -> stok bahan cetak 99,5; mata ayam tetap 1000.
        $this->assertEquals(99.5, $this->stok($this->bahanCetak), 0.0001);
        $this->assertEquals(1000, $this->stok($this->bahanMataAyam), 0.0001);
    }

    /** 1b. Mata ayam pojok sebagai pilihan manual: qty diisi operator, stok terpotong sesuai qty. */
    public function test_mata_ayam_pojok_dipilih_manual_memotong_stok_sesuai_qty(): void
    {
        $this->store([$this->item(100, 50, [[
            'id_finishing' => $this->mataPojok, 'status_finishing' => 'Standar',
            'biaya' => 0, 'qty_pakai' => 4, 'catatan' => 'Pilih manual',
        ]])])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')->where('id_detail', $detail->id_detail)->get();

        $this->assertCount(1, $fin, 'mata ayam pojok hanya masuk bila dipilih manual');
        $this->assertSame($this->mataPojok, (int) $fin[0]->id_finishing);
        $this->assertEquals(4, (float) $fin[0]->qty_pakai);
        $this->assertEquals(0, (float) $fin[0]->biaya, 0.01, 'mata ayam standar tanpa biaya tambahan');
        $this->assertEquals(0, (float) $detail->biaya_finishing, 0.01);

        // 4 mata ayam manual -> 1000 - 4.
        $this->assertEquals(996, $this->stok($this->bahanMataAyam), 0.0001);

        $snapshot = DB::table('transaksi_detail_bahan_pakai')->where('id_detail', $detail->id_detail)->get();
        $this->assertEquals(4, (float) $snapshot->firstWhere('id_bahan', $this->bahanMataAyam)->qty_pakai, 0.0001);
    }

    /** 2. Slobokan atas-bawah: ukuran otomatis 100x62, harga ikut ukuran baru. */
    public function test_slobokan_atas_bawah_mengubah_ukuran_dan_harga_ikut_tier(): void
    {
        // 100 x 62 = 0,62 m2 x Rp20.000 = Rp12.400 (harga tier ukuran baru).
        $this->store([$this->item(100, 50, [[
            'id_finishing' => $this->slobokanAtasBawah, 'status_finishing' => 'Standar',
            'biaya' => 0, 'qty_pakai' => null, 'catatan' => null,
        ]], 1, 12400)])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')
            ->where('id_detail', $detail->id_detail)->where('id_finishing', $this->slobokanAtasBawah)->first();

        $this->assertNotNull($fin, 'baris slobokan harus tersimpan');
        // Ukuran pesanan otomatis berubah: 100 x (50+12) = 100 x 62.
        $this->assertEquals(100, (float) $detail->p_ukuran, 0.0001);
        $this->assertEquals(62, (float) $detail->l_ukuran, 0.0001);
        // Slobokan tidak menagih jasa tambahan; biaya datang dari ukuran baru.
        $this->assertEquals(0, (float) $fin->biaya, 0.01);
        $this->assertEquals(12400, (float) $detail->subtotal, 0.01);

        // Bahan dipotong (100 x 62) / 10000 = 0,62 m2.
        $this->assertEquals(99.38, $this->stok($this->bahanCetak), 0.0001);
        $snapshot = DB::table('transaksi_detail_bahan_pakai')->where('id_detail', $detail->id_detail)->get();
        $this->assertEquals(0.62, (float) $snapshot->firstWhere('id_bahan', $this->bahanCetak)->qty_pakai, 0.0001);
    }

    /** 3. Lebihan 2,5 cm keliling: bahan bertambah, tagihan tidak berubah. */
    public function test_lebihan_2_5cm_keliling_menambah_bahan_tanpa_mengubah_tagihan(): void
    {
        $this->store([$this->item(100, 50, [[
            'id_finishing' => $this->lebihan, 'status_finishing' => 'Standar',
            'biaya' => 0, 'qty_pakai' => null, 'catatan' => null,
        ]])])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')
            ->where('id_detail', $detail->id_detail)->where('id_finishing', $this->lebihan)->first();

        $this->assertNotNull($fin);
        $this->assertEquals(3, (float) $fin->qty_pakai, 0.0001, 'keliling 100x50 = 3 meter');
        $this->assertEquals(0, (float) $fin->biaya, 0.01, 'lebihan tidak menagih jasa');

        // Bahan dipotong (105 x 55) / 10000 = 0,5775 m2.
        $this->assertEquals(99.4225, $this->stok($this->bahanCetak), 0.0001);

        // Tagihan tetap dari ukuran bersih: cetak 10.000 (tanpa finishing berbayar).
        $this->assertEquals(10000, (float) $detail->subtotal, 0.01);
    }

    /** 4. Mata ayam tambahan dipilih manual: qty dan stok terpotong sesuai input. */
    public function test_mata_ayam_tambahan_menambah_qty_dan_memotong_stok(): void
    {
        $this->store([$this->item(100, 50, [[
            'id_finishing' => $this->mataTambahan, 'status_finishing' => 'Standar',
            'biaya' => 0, 'qty_pakai' => 6, 'catatan' => 'Permintaan konsumen',
        ]])])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')->where('id_detail', $detail->id_detail)->get();

        $this->assertCount(1, $fin, 'hanya baris mata ayam tambahan yang dipilih manual yang tersimpan');
        $this->assertSame($this->mataTambahan, (int) $fin[0]->id_finishing);
        $this->assertEquals(6, (float) $fin[0]->qty_pakai);
        $this->assertNull($fin->firstWhere('id_finishing', $this->mataPojok));

        // 6 mata ayam tambahan -> 1000 - 6; tidak ada tambahan 4 pojok otomatis.
        $this->assertEquals(994, $this->stok($this->bahanMataAyam), 0.0001);
        // 6 tambahan x Rp700 = Rp4.200.
        $this->assertEquals(4200, (float) $detail->biaya_finishing, 0.01);
    }

    /** 5. Reversal mengembalikan bahan tambahan dan mata ayam yang dipilih manual. */
    public function test_reversal_mengembalikan_bahan_tambahan_dan_mata_ayam(): void
    {
        $this->store([$this->item(100, 50, [
            ['id_finishing' => $this->slobokanAtasBawah, 'status_finishing' => 'Standar',
                'biaya' => 0, 'qty_pakai' => null, 'catatan' => null],
            ['id_finishing' => $this->mataPojok, 'status_finishing' => 'Standar',
                'biaya' => 0, 'qty_pakai' => 4, 'catatan' => null],
        ])])->assertOk();

        $detail = $this->detail();
        $this->assertEquals(99.38, $this->stok($this->bahanCetak), 0.0001);
        $this->assertEquals(996, $this->stok($this->bahanMataAyam), 0.0001);

        $ringkasan = StokReversalService::kembalikan($detail, 'UJI-FLS280', 'Uji reversal FLS280');

        $this->assertNotEmpty($ringkasan);
        $this->assertEquals(100, $this->stok($this->bahanCetak), 0.0001, 'bahan cetak termasuk bleed/hem harus kembali');
        $this->assertEquals(1000, $this->stok($this->bahanMataAyam), 0.0001, 'mata ayam yang dipilih manual harus kembali');
        $this->assertSame(0, DB::table('transaksi_detail_bahan_pakai')->where('id_detail', $detail->id_detail)->count());
    }

    /**
     * 6. Seeder menempatkan seluruh finishing FLS280 di divisi FLORA OUTDOOR
     *    dengan mencari NAMA mesin, bukan id numerik. Mesin sengaja diberi id
     *    yang bukan 2 supaya test gagal bila ada hardcode id.
     */
    public function test_seeder_menetapkan_divisi_flora_outdoor_tanpa_hardcode_id(): void
    {
        DB::table('mesin')->insert(['nama_mesin' => 'MESIN PENGGANGGU', 'tipe_mesin' => 'Lain']);
        $flora = DB::table('mesin')->insertGetId([
            'nama_mesin' => 'flora outdoor', 'tipe_mesin' => 'Solvent', 'tampil_divisi' => 1,
        ]);
        $this->assertNotSame(2, $flora, 'id mesin uji sengaja bukan 2 agar hardcode id ketahuan');

        (new Fls280FinishingSeeder())->run();

        $nama = [
            'Potong Press Gambar', 'Slobokan Atas-Bawah', 'Slobokan Kiri-Kanan',
            'Slobokan 4 Sisi', 'Lebihan 2,5 cm', 'Mata Ayam Pojok (Standar)',
            'Mata Ayam Tambahan',
        ];
        $rows = DB::table('finishing')->whereIn('nama_finishing', $nama)->get();

        $this->assertCount(7, $rows);
        foreach ($rows as $row) {
            $this->assertSame(
                $flora,
                (int) $row->id_mesin,
                'finishing "' . $row->nama_finishing . '" harus masuk divisi FLORA OUTDOOR'
            );
        }

        $mataPojok = $rows->firstWhere('nama_finishing', 'Mata Ayam Pojok (Standar)');
        $this->assertNull($mataPojok->otomatis_kelompok, 'Mata Ayam Pojok harus pilihan manual, bukan otomatis');
        $this->assertEquals(0, (float) $mataPojok->qty_otomatis_per_unit);
    }

    /**
     * 7. Baris finishing 'sisi' (slobokan) bisa diperbaiki divisinya lewat
     *    halaman master. Sebelumnya validasi menolak metode 'sisi', sehingga
     *    satu-satunya jalan adalah SQL - persis kondisi yang membuat data
     *    tanpa divisi tertinggal.
     */
    public function test_finishing_metode_sisi_bisa_diubah_divisinya_lewat_master(): void
    {
        $flora = DB::table('mesin')->insertGetId([
            'nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent', 'tampil_divisi' => 1,
        ]);

        $res = $this->put('/finishing/' . $this->slobokanAtasBawah, [
            'nama_finishing' => 'Slobokan Atas-Bawah',
            'harga_default' => 0,
            'metode_hitung' => 'sisi',
            'id_mesin' => $flora,
            'minimum_charge' => 0,
        ]);

        $res->assertRedirect();
        $res->assertSessionHasNoErrors();
        $row = DB::table('finishing')->where('id_finishing', $this->slobokanAtasBawah)->first();
        $this->assertSame($flora, (int) $row->id_mesin);
        $this->assertSame('sisi', $row->metode_hitung);
        // Sifat slobokan (ubah ukuran + tambahan cm) tidak boleh hilang saat
        // operator hanya mengganti divisi.
        $this->assertSame(1, (int) $row->ubah_ukuran);
        $this->assertEquals(12, (float) $row->tambah_lebar_cm);
    }

    /**
     * 8. Finishing `sisi` berbayar ditagih dari ukuran SETELAH slobokan,
     *    bukan ukuran bersih yang diketik operator. Ini pasangan server dari
     *    perbaikan layar kasir (qtySisiDariEntri): dengan 100x50 + slobokan
     *    atas-bawah + kiri-kanan ukuran tagihan jadi 112x62, jadi keliling
     *    sisinya 3,48 m - bukan 3,00 m.
     */
    public function test_finishing_sisi_berbayar_memakai_ukuran_setelah_slobokan(): void
    {
        $jahitSisi = $this->finishing([
            'nama_finishing' => 'Jahit Sisi Berbayar', 'harga_default' => 2500, 'metode_hitung' => 'sisi',
            'sisi_panjang' => 1, 'sisi_lebar' => 1,
        ]);
        $slobokanKiriKanan = $this->finishing([
            'nama_finishing' => 'Slobokan Kiri-Kanan', 'harga_default' => 0, 'metode_hitung' => 'sisi',
            'sisi_panjang' => 1, 'sisi_lebar' => 0, 'tambah_panjang_cm' => 12, 'ubah_ukuran' => 1,
        ]);

        $this->store([$this->item(100, 50, [
            ['id_finishing' => $slobokanKiriKanan, 'status_finishing' => 'Standar', 'biaya' => 0, 'qty_pakai' => null],
            ['id_finishing' => $this->slobokanAtasBawah, 'status_finishing' => 'Standar', 'biaya' => 0, 'qty_pakai' => null],
            ['id_finishing' => $jahitSisi, 'status_finishing' => 'Standar', 'biaya' => 0, 'qty_pakai' => null],
        ], 1, 13888)])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')
            ->where('id_detail', $detail->id_detail)->where('id_finishing', $jahitSisi)->first();

        $this->assertNotNull($fin);
        // (100 + 12) x (50 + 12) = 112 x 62 -> keliling 3,48 m.
        $this->assertEquals(112, (float) $detail->p_ukuran, 0.0001);
        $this->assertEquals(62, (float) $detail->l_ukuran, 0.0001);
        $this->assertEquals(3.48, (float) $fin->qty_pakai, 0.0001);
        $this->assertEquals(8700, (float) $fin->biaya, 0.01, '3,48 m x Rp2.500');
    }

    /**
     * 9. Finishing `luas` berbayar juga memakai ukuran setelah slobokan, dan
     *    hasilnya tidak bergantung urutan finishing di payload.
     */
    public function test_finishing_luas_berbayar_memakai_luas_setelah_slobokan(): void
    {
        $laminasi = $this->finishing([
            'nama_finishing' => 'Laminasi Luas', 'harga_default' => 30000, 'metode_hitung' => 'luas',
        ]);

        // Slobokan ditaruh SETELAH laminasi: server tetap menghitung ukuran
        // final lebih dulu, jadi luas yang ditagih tetap 0,62 m2.
        $this->store([$this->item(100, 50, [
            ['id_finishing' => $laminasi, 'status_finishing' => 'Standar', 'biaya' => 0, 'qty_pakai' => null],
            ['id_finishing' => $this->slobokanAtasBawah, 'status_finishing' => 'Standar', 'biaya' => 0, 'qty_pakai' => null],
        ], 1, 12400)])->assertOk();

        $detail = $this->detail();
        $fin = DB::table('transaksi_detail_finishing')
            ->where('id_detail', $detail->id_detail)->where('id_finishing', $laminasi)->first();

        $this->assertNotNull($fin);
        $this->assertEquals(0.62, (float) $fin->qty_pakai, 0.0001, '100 x 62 = 0,62 m2');
        $this->assertEquals(18600, (float) $fin->biaya, 0.01, '0,62 m2 x Rp30.000');
    }

    /**
     * 10. Migrasi mematikan konfigurasi otomatis Mata Ayam Pojok di master
     *     (otomatis_kelompok -> null, qty_otomatis_per_unit -> 0), idempoten,
     *     dan bisa dikembalikan lewat down().
     */
    public function test_migrasi_mematikan_otomatis_mata_ayam_pojok_dan_bisa_rollback(): void
    {
        DB::table('finishing')->where('id_finishing', $this->mataPojok)->update([
            'otomatis_kelompok' => 'FLS280',
            'qty_otomatis_per_unit' => 4,
        ]);

        $migrasi = require database_path('migrations/2026_12_24_110000_mata_ayam_pojok_pilihan_manual.php');
        $migrasi->up();
        $migrasi->up(); // idempoten

        $row = DB::table('finishing')->where('id_finishing', $this->mataPojok)->first();
        $this->assertNull($row->otomatis_kelompok);
        $this->assertEquals(0, (float) $row->qty_otomatis_per_unit);

        $migrasi->down();
        $row = DB::table('finishing')->where('id_finishing', $this->mataPojok)->first();
        $this->assertSame('FLS280', $row->otomatis_kelompok);
        $this->assertEquals(4, (float) $row->qty_otomatis_per_unit);
    }
}
