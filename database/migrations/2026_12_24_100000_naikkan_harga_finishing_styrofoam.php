<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Naikkan harga jual master finishing Styrofoam (mis. "Styrofoam Mockup",
 * tampil Rp 40.000/m2 di Master Finishing lokal) ke Rp 65.000/m2 -
 * keputusan owner 24 Desember 2026.
 *
 * Catatan asal angka: Rp 35.000/m2 yang sempat dilaporkan hanya berasal
 * dari dokumen/tests fixture repo (bukan data master lokal). Data master
 * lokal yang terlihat di layar adalah Rp 40.000/m2, jadi kedua nilai lama
 * itu dikenali agar kenaikan tetap kena ke baris yang benar.
 *
 * Alasan (harga beli lembar 100x200 cm = 2 m2 Rp 65.000):
 *  - Faktor sistem 0,5 lembar/m2 menganggap sisa potongan bisa dipakai
 *    ulang (HPP tercatat Rp 32.500/m2).
 *  - Potongan nyata 30x40 cm hanya 15 pcs/lembar -> biaya bahan efektif
 *    Rp 36.111/m2; 60x40 cm hanya 6 pcs/lembar -> Rp 45.139/m2.
 *  - Pada Rp 40.000/m2 margin kotor terhadap biaya bahan nyata 30x40
 *    hanya 9,7% dan 60x40 justru -12,8%, belum menutup upah potong/lem.
 *  - Pada Rp 65.000/m2 margin kotor bahan 30x40 = 44,4%, 60x40 = 30,6%
 *    (sebelum upah potong), atau 50% terhadap HPP tercatat.
 *
 * Logika hitung TIDAK diubah: tetap luas cetak x tarif per m2; slobokan
 * (ubah_ukuran) tetap memperbesar ukuran tagihan, sedangkan minimum order
 * 1 m2 (selisih digulung ke item terbesar) tetap tidak dikenakan ke
 * finishing. Tier `finishing_harga` bila ada tetap menimpa harga default
 * dan tidak disentuh migrasi ini.
 *
 * Hanya baris yang masih Rp 35.000 atau Rp 40.000 yang diubah supaya harga
 * yang sudah diedit manual operator tidak tertimpa. Harga lama disimpan di
 * tabel backup untuk rollback. Agen hanya menyiapkan file ini; operator
 * yang menjalankan `php artisan migrate`.
 */
return new class extends Migration
{
    private const NAMA_BACKUP = 'styrofoam_harga_lama_20261224';

    /** Nilai lama yang dikenal: 35.000 dari fixture/docs tes, 40.000 dari master lokal. */
    private const HARGA_LAMA_DIKENAL = [35000, 40000];

    private const HARGA_BARU = 65000;

    public function up(): void
    {
        $idStyrofoam = DB::table('finishing')
            ->where('nama_finishing', 'like', '%styrofoam%')
            ->pluck('id_finishing')
            ->all();

        if ($idStyrofoam === []) {
            return;
        }

        Schema::dropIfExists(self::NAMA_BACKUP);
        Schema::create(self::NAMA_BACKUP, function (Blueprint $table) {
            $table->unsignedBigInteger('id_finishing')->primary();
            $table->decimal('harga_default', 15, 2)->nullable();
        });

        foreach (DB::table('finishing')->whereIn('id_finishing', $idStyrofoam)->get(['id_finishing', 'harga_default']) as $row) {
            DB::table(self::NAMA_BACKUP)->insert([
                'id_finishing'  => $row->id_finishing,
                'harga_default' => $row->harga_default,
            ]);
        }

        DB::table('finishing')
            ->whereIn('id_finishing', $idStyrofoam)
            ->whereIn('harga_default', self::HARGA_LAMA_DIKENAL)
            ->update(['harga_default' => self::HARGA_BARU, 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::NAMA_BACKUP)) {
            return;
        }

        foreach (DB::table(self::NAMA_BACKUP)->get() as $row) {
            DB::table('finishing')
                ->where('id_finishing', $row->id_finishing)
                ->where('harga_default', self::HARGA_BARU)
                ->update(['harga_default' => $row->harga_default, 'updated_at' => now()]);
        }

        Schema::drop(self::NAMA_BACKUP);
    }
};
