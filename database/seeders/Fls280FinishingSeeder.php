<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * MASTER FINISHING FLS280 - USULAN, HANYA UNTUK STAGING TERISOLASI.
 *
 * Mengisi 7 baris master finishing yang membentuk aturan banner FLS280:
 *
 *   Potong Press Gambar     jasa potong presisi mengikuti tepi desain
 *   Slobokan Atas-Bawah     lipatan 6 cm di sisi atas + bawah
 *   Slobokan Kiri-Kanan     lipatan 6 cm di sisi kiri + kanan
 *   Slobokan 4 Sisi         lipatan 6 cm di keempat sisi
 *   Lebihan 2,5 cm          margin bahan 2,5 cm keliling (tanpa biaya jasa)
 *   Mata Ayam Pojok         OTOMATIS 4 pcs per unit, masuk nota sendiri
 *   Mata Ayam Tambahan      qty sesuai permintaan konsumen
 *
 * Aman dijalankan berulang: baris dicari lewat nama_finishing.
 * HARD FAIL bila bukan database staging terisolasi.
 */
class Fls280FinishingSeeder extends Seeder
{
    private const DATABASE_STAGING = 'percetakan_erp_finishing_testing';

    public function run(): void
    {
        $database = DB::connection()->getDatabaseName();
        if (app()->environment('production') || $database !== self::DATABASE_STAGING) {
            throw new \RuntimeException(
                'Fls280FinishingSeeder hanya boleh dijalankan pada database staging terisolasi '
                . self::DATABASE_STAGING . '; database saat ini: ' . $database
            );
        }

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

        $bahanMataAyam = DB::table('bahan_baku')->where('kode_bahan', 'MATA-AYAM')->value('id_bahan');
        if (!$bahanMataAyam) {
            $bahanMataAyam = DB::table('bahan_baku')->insertGetId([
                'kode_bahan' => 'MATA-AYAM',
                'nama_bahan' => 'Mata Ayam (Ring) 12 mm',
                'id_mesin' => $idMesin,
                'id_kategori' => $idKategori,
                'stok' => 500,
                'nilai_konversi' => 1,
                'satuan_stok' => 'pcs',
                'id_satuan_hitung' => $satuanPcs,
                'id_satuan_stok' => $satuanPcs,
                'status' => 'aktif',
                'harga_rata_rata' => 700,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $aturan = [
            [
                'nama_finishing' => 'Potong Press Gambar',
                'harga_default' => 450,
                'minimum_charge' => 2000,
                'metode_hitung' => 'LINEAR_GRID',
                'id_satuan' => null,
                'keterangan' => 'Potong manual mengikuti tepi gambar lalu press pinggir (FLS280), tarif per meter potong.',
                'id_bahan' => null,
                'qty_bahan_per_satuan' => null,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 0,
                'sisi_lebar' => 0,
                'tambah_panjang_cm' => 0,
                'tambah_lebar_cm' => 0,
                'ubah_ukuran' => 0,
            ],
            [
                'nama_finishing' => 'Slobokan Atas-Bawah',
                'harga_default' => 0,
                'metode_hitung' => 'sisi',
                'id_satuan' => null,
                'keterangan' => 'Selongsong 6 cm di sisi atas dan bawah, tarif per meter sisi.',
                'id_bahan' => null,
                'qty_bahan_per_satuan' => null,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 1,
                'sisi_lebar' => 0,
                'tambah_panjang_cm' => 0,
                'tambah_lebar_cm' => 12,
                'ubah_ukuran' => 1,
            ],
            [
                'nama_finishing' => 'Slobokan Kiri-Kanan',
                'harga_default' => 0,
                'metode_hitung' => 'sisi',
                'id_satuan' => null,
                'keterangan' => 'Selongsong 6 cm di sisi kiri dan kanan, tarif per meter sisi.',
                'id_bahan' => null,
                'qty_bahan_per_satuan' => null,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 0,
                'sisi_lebar' => 1,
                'tambah_panjang_cm' => 12,
                'tambah_lebar_cm' => 0,
                'ubah_ukuran' => 1,
            ],
            [
                'nama_finishing' => 'Slobokan 4 Sisi',
                'harga_default' => 0,
                'metode_hitung' => 'sisi',
                'id_satuan' => null,
                'keterangan' => 'Selongsong 6 cm di keempat sisi, tarif per meter sisi.',
                'id_bahan' => null,
                'qty_bahan_per_satuan' => null,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 1,
                'sisi_lebar' => 1,
                'tambah_panjang_cm' => 12,
                'tambah_lebar_cm' => 12,
                'ubah_ukuran' => 1,
            ],
            [
                'nama_finishing' => 'Lebihan 2,5 cm',
                'harga_default' => 0,
                'metode_hitung' => 'sisi',
                'id_satuan' => null,
                'keterangan' => 'Margin bahan 2,5 cm keliling untuk lipat/trimming; tanpa biaya jasa.',
                'id_bahan' => null,
                'qty_bahan_per_satuan' => null,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 1,
                'sisi_lebar' => 1,
                'tambah_panjang_cm' => 5,
                'tambah_lebar_cm' => 5,
                'ubah_ukuran' => 0,
            ],
            [
                'nama_finishing' => 'Mata Ayam Pojok (Standar)',
                'harga_default' => 0,
                'metode_hitung' => 'quantity',
                'id_satuan' => $satuanPcs,
                'keterangan' => 'Standar FLS280: 4 mata ayam di setiap pojok, otomatis masuk nota.',
                'id_bahan' => $bahanMataAyam,
                'qty_bahan_per_satuan' => 1,
                'otomatis_kelompok' => 'FLS280',
                'qty_otomatis_per_unit' => 4,
                'sisi_panjang' => 0,
                'sisi_lebar' => 0,
                'tambah_panjang_cm' => 0,
                'tambah_lebar_cm' => 0,
                'ubah_ukuran' => 0,
            ],
            [
                'nama_finishing' => 'Mata Ayam Tambahan',
                'harga_default' => 700,
                'metode_hitung' => 'quantity',
                'id_satuan' => $satuanPcs,
                'keterangan' => 'Mata ayam tambahan sesuai permintaan konsumen (qty diisi operator).',
                'id_bahan' => $bahanMataAyam,
                'qty_bahan_per_satuan' => 1,
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'sisi_panjang' => 0,
                'sisi_lebar' => 0,
                'tambah_panjang_cm' => 0,
                'tambah_lebar_cm' => 0,
                'ubah_ukuran' => 0,
            ],
        ];

        foreach ($aturan as $baris) {
            $id = DB::table('finishing')->where('nama_finishing', $baris['nama_finishing'])->value('id_finishing');
            $data = $baris + ['updated_at' => now()];
            if ($id) {
                DB::table('finishing')->where('id_finishing', $id)->update($data);
            } else {
                DB::table('finishing')->insert($data + ['created_at' => now()]);
            }
        }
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
