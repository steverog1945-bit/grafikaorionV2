<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Koreksi data master PVC ID Card (bukan perubahan logika aplikasi).
 *
 * 1) Konversi — bahan kode PVC, satuan stok DUS, harga 820.000/dus.
 *    Isi fisik dus (dikonfirmasi pemilik 23 Nov 2026): 25 lembar PVC +
 *    50 pet file; 1 pet file menghasilkan 25 kartu ID. Jadi 1 dus =
 *    25 lembar x 25 kartu = 625 kartu.
 *    nilai_konversi lama = 25 (kartu per LEMBAR) dipakai sebagai kartu per
 *    DUS, sehingga HPP per kartu 25x terlalu besar:
 *      18 kartu -> 18/25 x 820.000 = 590.400 + toner 1.170 = 591.570
 *    (persis HPP nota ORG-20261110-017). Koreksi ke 625 menghasilkan
 *      18/625 x 820.000 = 23.616 + toner 1.170 = 24.786.
 *
 * 2) Harga jual — disetujui pemilik 23 Nov 2026: Rp 10.000/pcs bertier.
 *    Tier usulan untuk semua golongan: min 1 => 10.000, min 10 => 9.500,
 *    min 50 => 9.000, min 100 => 8.500. Angka bisa diedit operator
 *    sebelum migration dijalankan. Harga lama disimpan sementara supaya
 *    down() dapat memulihkannya persis per id_harga.
 *
 * Tidak diubah: BOM, rumus pemakaian, tinta, stok, kartu stok,
 * transaksi_detail_bahan_pakai, hpp_snapshot nota lama, jurnal, route, kode.
 * Agen HANYA menyiapkan file ini; tidak menjalankan migration/artisan.
 */
return new class extends Migration
{
    private const NAMA_BACKUP = 'pvc_id_card_harga_lama_20261123';

    /** @var array<int, int> minimum qty => harga jual */
    private const TIER_HARGA = [
        1   => 10000,
        10  => 9500,
        50  => 9000,
        100 => 8500,
    ];

    public function up(): void
    {
        DB::table('bahan_baku')
            ->where('kode_bahan', 'PVC')
            ->where('nilai_konversi', 25)
            ->update(['nilai_konversi' => 625]); // 25 lembar/dus x 25 kartu/lembar

        $idProduk = DB::table('produk')->where('nama_produk', 'PVC ID Card')->value('id_produk');
        if (!$idProduk) {
            return;
        }

        Schema::dropIfExists(self::NAMA_BACKUP);
        Schema::create(self::NAMA_BACKUP, function (Blueprint $t) {
            $t->unsignedBigInteger('id_harga')->primary();
            $t->decimal('harga_jual', 15, 2);
        });

        foreach (DB::table('setting_harga')->where('id_produk', $idProduk)->get(['id_harga', 'harga_jual']) as $r) {
            DB::table(self::NAMA_BACKUP)->insert([
                'id_harga'   => $r->id_harga,
                'harga_jual' => $r->harga_jual,
            ]);
        }

        foreach (self::TIER_HARGA as $min => $harga) {
            DB::table('setting_harga')
                ->where('id_produk', $idProduk)
                ->where('range_min', $min)
                ->update(['harga_jual' => $harga, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('bahan_baku')
            ->where('kode_bahan', 'PVC')
            ->where('nilai_konversi', 625)
            ->update(['nilai_konversi' => 25]);

        if (Schema::hasTable(self::NAMA_BACKUP)) {
            foreach (DB::table(self::NAMA_BACKUP)->get() as $r) {
                DB::table('setting_harga')->where('id_harga', $r->id_harga)->update([
                    'harga_jual' => $r->harga_jual,
                    'updated_at' => now(),
                ]);
            }
            Schema::drop(self::NAMA_BACKUP);
        }
    }
};
