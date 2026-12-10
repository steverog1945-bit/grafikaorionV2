<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Gabung mesin duplikat (satu mesin fisik tercatat dua kali: nama merek dan
 * nama model). Semua data di sini SINTETIS: tidak ada nama merk/model nyata
 * yang ditulis di kode.
 *
 * Yang dibuktikan:
 *  - referensi (produk, bahan baku, tinta, karyawan, monitoring) pindah ke
 *    mesin utama;
 *  - baris duplikat dihapus, mesin utama tetap;
 *  - konflik unique (karyawan, pemakaian tinta, monitoring) tidak membuat
 *    baris ganda dan tidak menghapus data mesin utama;
 *  - setelan daya bisa diambil dari baris duplikat bila operator memilih.
 */
class GabungMesinDuplikatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);

        AppSetting::create(['nama_aplikasi' => 'Uji Gabung Mesin']);
    }

    private function mesin(string $nama, array $override = []): int
    {
        return (int) DB::table('mesin')->insertGetId(array_merge([
            'nama_mesin' => $nama,
            'tipe_mesin' => 'Uji',
            'tampil_divisi' => 1,
            'printing_daya_watt' => 1000,
            'printing_faktor_beban_persen' => 100,
        ], $override));
    }

    private function titik(string $nama): int
    {
        return (int) DB::table('listrik_titik')->insertGetId([
            'nama' => $nama,
            'tagihan_per_bulan' => 1000000,
            'kwh_per_bulan' => 1000,
            'periode' => '2026-11',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function kategori(): int
    {
        return (int) DB::table('kategori')->insertGetId(['nama_kategori' => 'Kategori Uji Gabung']);
    }

    public function test_gabung_memindahkan_referensi_dan_menghapus_baris_duplikat(): void
    {
        $idTitikA = $this->titik('Titik Utama Uji');
        $idTitikB = $this->titik('Titik Duplikat Uji');

        $idUtama = $this->mesin('Mesin Uji Merek', [
            'printing_daya_watt' => 5000,
            'titik_listrik_id' => $idTitikA,
            'tarif_listrik_per_kwh' => 1000,
        ]);
        $idDuplikat = $this->mesin('Mesin Uji Model', [
            'printing_daya_watt' => 2000,
            'titik_listrik_id' => $idTitikB,
            'tarif_listrik_per_kwh' => 800,
        ]);

        // Referensi biasa.
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Gabung',
            'id_mesin' => $idDuplikat,
            'metode_hitung' => 'quantity',
            'status' => 'Aktif',
        ]);

        $idBahan = (int) DB::table('bahan_baku')->insertGetId([
            'nama_bahan' => 'Bahan Uji Gabung',
            'kode_bahan' => 'BHN-GABUNG',
            'id_kategori' => $this->kategori(),
            'id_mesin' => $idDuplikat,
            'satuan_stok' => 'Pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pemakaian tinta: satu baris bentrok dengan mesin utama, satu unik.
        DB::table('pemakaian_tinta')->insert([
            ['id_mesin' => $idUtama, 'id_bahan' => $idBahan, 'dasar' => 'm2', 'pemakaian' => 12, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id_mesin' => $idDuplikat, 'id_bahan' => $idBahan, 'dasar' => 'm2', 'pemakaian' => 99, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id_mesin' => $idDuplikat, 'id_bahan' => $idBahan, 'dasar' => 'lembar', 'pemakaian' => 5, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Karyawan: satu sudah terhubung ke kedua mesin, satu hanya duplikat.
        $karBentrok = (int) DB::table('karyawan')->insertGetId([
            'nama_karyawan' => 'Operator Bentrok', 'bagian' => 'Produksi', 'telepon' => '1', 'status_aktif' => 1,
        ]);
        $karUnik = (int) DB::table('karyawan')->insertGetId([
            'nama_karyawan' => 'Operator Unik', 'bagian' => 'Produksi', 'telepon' => '2', 'status_aktif' => 1,
        ]);
        DB::table('karyawan_mesin')->insert([
            ['id_karyawan' => $karBentrok, 'id_mesin' => $idUtama],
            ['id_karyawan' => $karBentrok, 'id_mesin' => $idDuplikat],
            ['id_karyawan' => $karUnik, 'id_mesin' => $idDuplikat],
        ]);

        // Monitoring cetak hanya ada di mesin duplikat.
        DB::table('monitoring_mesins')->insert([
            'id_mesin' => $idDuplikat,
            'nama_mesin' => 'Mesin Uji Model',
            'software' => 'other',
            'aktif' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('tarif-listrik.mesin.gabung'), [
            'id_mesin_utama' => $idUtama,
            'id_mesin_duplikat' => $idDuplikat,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, (int) DB::table('mesin')->count(), 'Baris duplikat harus dihapus, mesin utama tetap ada.');
        $this->assertSame($idUtama, (int) DB::table('mesin')->value('id_mesin'));

        $this->assertSame($idUtama, (int) DB::table('produk')->where('id_produk', $idProduk)->value('id_mesin'));
        $this->assertSame($idUtama, (int) DB::table('bahan_baku')->where('id_bahan', $idBahan)->value('id_mesin'));

        $tinta = DB::table('pemakaian_tinta')->where('id_bahan', $idBahan)->orderBy('dasar')->get();
        $this->assertCount(2, $tinta, 'Konflik bahan+dasar tidak boleh menghasilkan baris ganda.');
        $this->assertSame($idUtama, (int) $tinta->firstWhere('dasar', 'm2')->id_mesin);
        $this->assertSame(12.0, (float) $tinta->firstWhere('dasar', 'm2')->pemakaian, 'Angka mesin utama yang dipertahankan.');
        $this->assertSame($idUtama, (int) $tinta->firstWhere('dasar', 'lembar')->id_mesin);

        $this->assertSame(2, (int) DB::table('karyawan_mesin')->where('id_mesin', $idUtama)->count());
        $this->assertSame(0, (int) DB::table('karyawan_mesin')->where('id_mesin', $idDuplikat)->count());
        $this->assertSame(
            1,
            (int) DB::table('karyawan_mesin')->where('id_mesin', $idUtama)->where('id_karyawan', $karBentrok)->count(),
            'Karyawan yang sudah terhubung tidak boleh tercatat dua kali.'
        );

        $this->assertSame($idUtama, (int) DB::table('monitoring_mesins')->value('id_mesin'));

        // Setelan mesin utama dipertahankan (daya 5000 W, titik A, tarif 1000).
        $utama = DB::table('mesin')->where('id_mesin', $idUtama)->first();
        $this->assertSame(5000.0, (float) $utama->printing_daya_watt);
        $this->assertSame($idTitikA, (int) $utama->titik_listrik_id);
        $this->assertSame(1000.0, (float) $utama->tarif_listrik_per_kwh);
    }

    public function test_operator_bisa_mengambil_daya_dari_baris_duplikat(): void
    {
        $idUtama = $this->mesin('Mesin Uji Merek Dua', ['printing_daya_watt' => 5000]);
        $idDuplikat = $this->mesin('Mesin Uji Model Dua', [
            'printing_daya_watt' => 2000,
            'daya_watt' => 2000,
            'printing_faktor_beban_persen' => 80,
        ]);

        $this->post(route('tarif-listrik.mesin.gabung'), [
            'id_mesin_utama' => $idUtama,
            'id_mesin_duplikat' => $idDuplikat,
            'pakai_daya_duplikat' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $utama = DB::table('mesin')->where('id_mesin', $idUtama)->first();
        $this->assertSame(2000.0, (float) $utama->printing_daya_watt, 'Daya diambil dari baris model.');
        $this->assertSame(80.0, (float) $utama->printing_faktor_beban_persen);
        $this->assertSame(1, (int) DB::table('mesin')->count());
    }

    public function test_tidak_boleh_menggabung_mesin_dengan_dirinya_sendiri(): void
    {
        $idMesin = $this->mesin('Mesin Uji Tunggal');

        $this->post(route('tarif-listrik.mesin.gabung'), [
            'id_mesin_utama' => $idMesin,
            'id_mesin_duplikat' => $idMesin,
        ])->assertSessionHasErrors('id_mesin_duplikat');

        $this->assertSame(1, (int) DB::table('mesin')->count(), 'Tidak ada mesin yang boleh terhapus saat validasi gagal.');
    }

    public function test_halaman_menampilkan_label_jelas_dan_tombol_gabung(): void
    {
        $this->mesin('Mesin Uji Satu');
        $this->mesin('Mesin Uji Dua');

        $this->get(route('tarif-listrik.index'))
            ->assertOk()
            ->assertSee('Tagihan / bulan (Rp)')
            ->assertSee('Pemakaian (kWh)')
            ->assertSee('Gabungkan Mesin Duplikat')
            ->assertSee('Mesin yang dipertahankan')
            ->assertSee(route('tarif-listrik.mesin.gabung'), false);
    }
}
