<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * DATA SINTETIS UNTUK UJI LIVE BROWSER FLS280 - HANYA STAGING TERISOLASI.
 *
 * Membuat satu user Administrator, satu produk FLS280, BOM, harga tier,
 * konsumen, dan sesi kas supaya layar Kasir -> Input Order bisa dibuka
 * sungguhan di browser. Tier harga, minimum kelompok (1 m²), dan perilaku
 * penagihan disamakan dengan V2 agar hasil uji tidak berbeda.
 * Tidak menyentuh data riil: hard-fail bila database bukan
 * percetakan_erp_finishing_testing.
 */
class Fls280LiveDemoSeeder extends Seeder
{
    private const DATABASE_STAGING = 'percetakan_erp_finishing_testing';

    public function run(): void
    {
        $database = DB::connection()->getDatabaseName();
        if (app()->environment('production') || $database !== self::DATABASE_STAGING) {
            throw new \RuntimeException(
                'Fls280LiveDemoSeeder hanya boleh dijalankan pada database staging terisolasi '
                . self::DATABASE_STAGING . '; database saat ini: ' . $database
            );
        }

        $this->call(Fls280FinishingSeeder::class);

        $satuanM2 = $this->satuan('m2');
        $satuanPcs = $this->satuan('pcs');

        $idMesin = DB::table('mesin')->value('id_mesin');
        if (!$idMesin) {
            $idMesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN STAGING', 'tipe_mesin' => 'Cetak']);
        }
        $idKategori = DB::table('kategori')->value('id_kategori');
        if (!$idKategori) {
            $idKategori = DB::table('kategori')->insertGetId(['nama_kategori' => 'STAGING']);
        }

        $bahanCetak = DB::table('bahan_baku')->where('kode_bahan', 'FLS280')->value('id_bahan');
        if (!$bahanCetak) {
            $bahanCetak = DB::table('bahan_baku')->insertGetId([
                'kode_bahan' => 'FLS280',
                'nama_bahan' => 'Frontlite 280gr (staging)',
                'id_mesin' => $idMesin,
                'id_kategori' => $idKategori,
                'stok' => 100,
                'nilai_konversi' => 1,
                'lebar_roll' => 3.2,
                'satuan_stok' => 'm2',
                'id_satuan_hitung' => $satuanM2,
                'id_satuan_stok' => $satuanM2,
                'status' => 'aktif',
                'harga_rata_rata' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idRole = DB::table('roles')->where('nama_role', 'Administrator')->value('id_role');
        if (!$idRole) {
            $idRole = DB::table('roles')->insertGetId([
                'nama_role' => 'Administrator',
                'boleh_lihat_harga' => 1,
                'boleh_input_biaya_desain' => 1,
            ]);
        } else {
            DB::table('roles')->where('id_role', $idRole)->update([
                'boleh_lihat_harga' => 1,
                'boleh_input_biaya_desain' => 1,
            ]);
        }
        foreach (DB::table('menus')->pluck('id_menu') as $idMenu) {
            DB::table('role_permissions')->updateOrInsert(
                ['id_role' => $idRole, 'id_menu' => $idMenu],
                ['can_view' => 1, 'can_add' => 1, 'can_edit' => 1, 'can_delete' => 1]
            );
        }

        $idKaryawan = DB::table('karyawan')->where('nama_karyawan', 'Admin Staging FLS280')->value('id_karyawan');
        if (!$idKaryawan) {
            $idKaryawan = DB::table('karyawan')->insertGetId([
                'nama_karyawan' => 'Admin Staging FLS280',
                'bagian' => 'Admin',
                'telepon' => '000',
                'status_aktif' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idUser = DB::table('users')->where('username', 'admin')->value('id_user');
        if (!$idUser) {
            $idUser = DB::table('users')->insertGetId([
                'id_karyawan' => $idKaryawan,
                'username' => 'admin',
                'password' => Hash::make('staging123'),
                'id_role' => $idRole,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('users')->where('id_user', $idUser)->update([
                'password' => Hash::make('staging123'),
                'id_role' => $idRole,
                'is_active' => 1,
            ]);
        }

        $idGolongan = DB::table('golongan_konsumen')->where('nama_golongan', 'Retail')->value('id_golongan');
        if (!$idGolongan) {
            $idGolongan = DB::table('golongan_konsumen')->insertGetId([
                'nama_golongan' => 'Retail',
                'keterangan' => 'Sintetis staging',
            ]);
        }

        $idKonsumen = DB::table('konsumen')->where('nama_konsumen', 'Konsumen Uji FLS280')->value('id_konsumen');
        if (!$idKonsumen) {
            $idKonsumen = DB::table('konsumen')->insertGetId([
                'id_unique' => (string) \Illuminate\Support\Str::uuid(),
                'nama_konsumen' => 'Konsumen Uji FLS280',
                'telepon' => '081200000000',
                'alamat' => 'Staging sintetis',
                'id_golongan' => $idGolongan,
                'tipe_konsumen' => 'permanent',
            ]);
        }

        $idProduk = DB::table('produk')->where('nama_produk', 'FLS280 Banner 3.2m')->value('id_produk');
        if (!$idProduk) {
            $idProduk = DB::table('produk')->insertGetId([
                'nama_produk' => 'FLS280 Banner 3.2m',
                'id_mesin' => $idMesin,
                'metode_hitung' => 'ukuran',
                'min_order' => 0,
                'status' => 'aktif',
                'min_panjang' => 0,
                'min_lebar' => 0,
                // V2: FLS280 punya minimum kelompok 1 m² (lihat
                // docs/reviews/MINIMUM_ORDER_AKUMULASI_LUAS_VERIFIKASI.md).
                'min_luas_total' => 1.0,
                'kelompok_minimum' => 'FLS280',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('produk')->where('id_produk', $idProduk)->update([
                'kelompok_minimum' => 'FLS280',
                'min_luas_total' => 1.0,
                'status' => 'aktif',
            ]);
        }

        if (!DB::table('bom_detail')->where('id_produk', $idProduk)->exists()) {
            DB::table('bom_detail')->insert([
                'id_produk' => $idProduk,
                'id_bahan' => $bahanCetak,
                'cara_hitung_pemakaian' => '(P*L)/10000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('setting_harga')->where('id_produk', $idProduk)->delete();
        // TIER SAMA PERSIS DENGAN V2 (produk FLS280 #1, hasil audit data nyata
        // di docs/reviews/MINIMUM_ORDER_AKUMULASI_LUAS_VERIFIKASI.md):
        //   [0.01-0.99 : 20.000] [1.00-224 : 20.000] [224.01-448 : 17.000]
        // Jangan diganti angka sintetis - hasil uji harus sebanding dengan V2.
        DB::table('setting_harga')->insert([
            [
                'id_produk' => $idProduk,
                'id_golongan' => $idGolongan,
                'range_min' => 0.01,
                'range_max' => 0.99,
                'harga_jual' => 20000,
                'id_satuan' => $satuanM2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_produk' => $idProduk,
                'id_golongan' => $idGolongan,
                'range_min' => 1.00,
                'range_max' => 224,
                'harga_jual' => 20000,
                'id_satuan' => $satuanM2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_produk' => $idProduk,
                'id_golongan' => $idGolongan,
                'range_min' => 224.01,
                'range_max' => 448,
                'harga_jual' => 17000,
                'id_satuan' => $satuanM2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        if (!DB::table('kas_harian')->where('status_lock', 'open')->exists()) {
            DB::table('kas_harian')->insert([
                'tgl_kas' => now()->toDateString(),
                'id_user' => $idUser,
                'saldo_awal' => 0,
                'status_lock' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('jam_kerja')->update(['buka' => 1]);
        if (!DB::table('app_settings')->exists()) {
            DB::table('app_settings')->insert([
                'nama_aplikasi' => 'ORION STAGING FLS280',
                'batasi_jam_kerja' => 0,
                'nomor_nota_prefix' => 'UJI',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('app_settings')->update(['batasi_jam_kerja' => 0, 'nomor_nota_prefix' => 'UJI']);
        }

        $this->command?->info('Siap: login admin / staging123, produk FLS280 Banner 3.2m, konsumen Konsumen Uji FLS280.');
    }

    private function satuan(string $nama): int
    {
        $id = DB::table('satuan')->where('nama_satuan', $nama)->value('id_satuan');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('satuan')->insertGetId([
            'nama_satuan' => $nama,
            'nilai_konversi' => 1,
        ]);
    }
}
