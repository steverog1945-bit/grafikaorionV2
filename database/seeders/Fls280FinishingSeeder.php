<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Master finishing aturan banner FLS280.
 *
 * Mengisi 7 baris master finishing yang membentuk aturan FLS280:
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
 * Divisi diambil dari nama mesin "FLORA OUTDOOR" di master, bukan id numerik.
 * Seeder ini menolak database produksi `oriondb`.
 */
class Fls280FinishingSeeder extends Seeder
{
    /** Kunci kelompok produk yang memakai aturan ini (kolom produk.kelompok_minimum). */
    private const KELOMPOK = 'FLS280';

    /** Nama divisi di master mesin - dicari lewat nama, bukan id numerik. */
    private const DIVISI = 'FLORA OUTDOOR';

    public function run(): void
    {
        $database = DB::connection()->getDatabaseName();
        if ($database === 'oriondb') {
            throw new \RuntimeException(
                'Fls280FinishingSeeder menolak database produksi; database saat ini: ' . $database
            );
        }

        $satuanPcs = DB::table('satuan')->where('nama_satuan', 'pcs')->value('id_satuan');
        if (!$satuanPcs) {
            $satuanPcs = DB::table('satuan')->insertGetId([
                'nama_satuan' => 'pcs',
                'nilai_konversi' => 1,
                'tipe_satuan' => 'Barang',
            ]);
        }

        // Batasi pilihan finishing FLS280 ke kategori produk FLS280 (OUTDOOR),
        // supaya tidak muncul sebagai opsi gratis di produk indoor/stiker.
        // Penyuntikan mata ayam standar tetap dilakukan server-side lewat
        // otomatis_kelompok, jadi tidak bergantung pada filter kategori ini.
        $idKategori = DB::table('bom_detail')
            ->join('bahan_baku', 'bahan_baku.id_bahan', '=', 'bom_detail.id_bahan')
            ->join('produk', 'produk.id_produk', '=', 'bom_detail.id_produk')
            ->where('produk.kelompok_minimum', self::KELOMPOK)
            ->value('bahan_baku.id_kategori');

        // Divisi ditentukan dari NAMA mesin di master, bukan angka id yang
        // di-hardcode: id_mesin berbeda antar database (lokal/staging).
        // Bila mesinnya belum ada, hentikan seeder - lebih baik gagal jelas
        // daripada menyimpan finishing tanpa divisi (yang membuat pekerjaan
        // itu tidak terlihat di divisi mana pun).
        $idMesinFlora = DB::table('mesin')
            ->whereRaw('UPPER(TRIM(nama_mesin)) = ?', [self::DIVISI])
            ->value('id_mesin');
        if (!$idMesinFlora) {
            throw new \RuntimeException(
                'Fls280FinishingSeeder: mesin "FLORA OUTDOOR" tidak ditemukan di master mesin. '
                . 'Lengkapi master mesin lebih dulu; seeder tidak menebak id.'
            );
        }

        // Mata ayam memakai bahan yang sudah ada di master V2 (RING MATA AYAM)
        // supaya stok ikut terpotong. Faktor pemakaian finishing dikonversi ke
        // satuan STOK bahan (mis. 1 pcs = 1/1000 pack), karena jalur finishing
        // mengurangkan qty bahan langsung ke bahan_baku.stok.
        $bahanMataAyam = DB::table('bahan_baku')->where('kode_bahan', 'MATA-AYAM')->first()
            ?? DB::table('bahan_baku')->where('kode_bahan', 'RING')->first()
            ?? DB::table('bahan_baku')->where('nama_bahan', 'like', '%mata ayam%')->first();

        $idBahanMataAyam = $bahanMataAyam->id_bahan ?? null;
        $faktorMataAyam = 1.0;
        if ($bahanMataAyam) {
            $konversi = (float) ($bahanMataAyam->nilai_konversi ?? 1);
            $faktorMataAyam = $konversi > 0 ? 1 / $konversi : 1.0;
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
                'id_bahan' => $idBahanMataAyam,
                'qty_bahan_per_satuan' => $idBahanMataAyam ? $faktorMataAyam : null,
                'otomatis_kelompok' => self::KELOMPOK,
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
                'id_bahan' => $idBahanMataAyam,
                'qty_bahan_per_satuan' => $idBahanMataAyam ? $faktorMataAyam : null,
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
            // Semua aturan FLS280 adalah pekerjaan divisi FLORA OUTDOOR.
            // Diisi di sini (satu tempat) supaya tidak ada id_mesin numerik
            // yang tersebar/hardcode di tiap baris.
            $baris['id_mesin'] = $idMesinFlora;
            $baris['id_kategori'] = $idKategori;
            $id = DB::table('finishing')->where('nama_finishing', $baris['nama_finishing'])->value('id_finishing');
            $data = $baris + ['updated_at' => now()];
            if ($id) {
                DB::table('finishing')->where('id_finishing', $id)->update($data);
            } else {
                DB::table('finishing')->insert($data + ['created_at' => now()]);
            }
        }

        // Alias pendek untuk rekonsiliasi nama berkas: kasir menulis
        // "100x50 lebihan", bukan "Lebihan 2,5 cm". Didaftarkan di sini juga
        // (bukan hanya di migrasi 2026_12_04_090000) supaya instalasi baru
        // yang menyemai master setelah migrasi tetap punya aliasnya.
        if (\Illuminate\Support\Facades\Schema::hasTable('finishing_alias')) {
            $idLebihan = DB::table('finishing')->where('nama_finishing', 'Lebihan 2,5 cm')->value('id_finishing');
            if ($idLebihan && !DB::table('finishing_alias')->where('id_finishing', $idLebihan)->where('alias', 'lebihan')->exists()) {
                DB::table('finishing_alias')->insert([
                    'id_finishing' => $idLebihan,
                    'alias' => 'lebihan',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
