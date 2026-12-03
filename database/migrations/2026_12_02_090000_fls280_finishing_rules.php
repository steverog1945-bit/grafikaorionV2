<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ATURAN FINISHING FLS280.
 *
 * Menambah metadata pada master `finishing` supaya aturan finishing banner
 * bisa dinyatakan sebagai data, bukan kode khusus per produk:
 *
 *  - otomatis_kelompok : kelompok produk yang SELALU mendapat finishing ini
 *                        (FLS280 -> mata ayam 4 pojok masuk nota otomatis).
 *  - qty_otomatis_per_unit : qty yang disuntikkan per unit produk (4 pojok).
 *  - sisi_panjang / sisi_lebar : sisi mana yang dikenai finishing (untuk
 *                        slobokan & lebihan). Tarif dihitung per meter sisi
 *                        yang dipilih, bukan keliling penuh.
 *  - tambah_panjang_cm / tambah_lebar_cm : tambahan BAHAN (cm, total kedua
 *                        sisi) yang harus dipotong untuk finishing ini.
 *                        Slobokan = 6 cm per sisi, lebihan = 2,5 cm per sisi.
 *
 * Tidak mengubah tagihan untuk finishing lebihan (ubah_ukuran = 0): tambahan
 * ini hanya dipakai saat menghitung luas bahan yang dipotong (BOM). Untuk
 * slobokan (ubah_ukuran = 1), ukuran tagihan ikut bertambah karena ukuran
 * pesanan memang berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finishing', function (Blueprint $table) {
            $table->string('otomatis_kelompok', 50)->nullable()->after('metode_hitung');
            $table->decimal('qty_otomatis_per_unit', 10, 3)->default(0)->after('otomatis_kelompok');
            $table->boolean('sisi_panjang')->default(false)->after('qty_otomatis_per_unit');
            $table->boolean('sisi_lebar')->default(false)->after('sisi_panjang');
            $table->decimal('tambah_panjang_cm', 8, 2)->default(0)->after('sisi_lebar');
            $table->decimal('tambah_lebar_cm', 8, 2)->default(0)->after('tambah_panjang_cm');
            // 1 = finishing ini MENGUBAH ukuran pesanan (slobokan: 100x50 ->
            // 100x62). 0 = hanya menambah bahan (lebihan 2,5 cm) tanpa
            // mengubah ukuran/tagihan.
            $table->boolean('ubah_ukuran')->default(false)->after('tambah_lebar_cm');
        });
    }

    public function down(): void
    {
        Schema::table('finishing', function (Blueprint $table) {
            $table->dropColumn([
                'otomatis_kelompok',
                'qty_otomatis_per_unit',
                'sisi_panjang',
                'sisi_lebar',
                'tambah_panjang_cm',
                'tambah_lebar_cm',
                'ubah_ukuran',
            ]);
        });
    }
};
