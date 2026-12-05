<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. UUID kolom id_unique untuk konsumen - depo unik stabil lintas
        //    sistem/print (tidak pernah berubah, tidak mengekspos id numerik).
        Schema::table('konsumen', function (Blueprint $table) {
            if (!Schema::hasColumn('konsumen', 'id_unique')) {
                $table->char('id_unique', 36)->nullable()->after('id_konsumen');
            }
        });

        // 2. Isi id_unique untuk seluruh konsumen yang ada (idempoten).
        $rows = DB::table('konsumen')->select('id_konsumen')->get();
        foreach ($rows as $r) {
            DB::table('konsumen')->where('id_konsumen', $r->id_konsumen)
                ->whereNull('id_unique')
                ->update(['id_unique' => (string) Str::uuid()]);
        }

        // 3. Singkirkan konsumen ganda (nama+telepon sama setelah normalisasi) SEBELUM unique dipasang.
        //    Sebelumnya baris ini menghapus id_konsumen = 25 secara paksa (ID spesifik database lama),
        //    sehingga di database lain - instalasi baru, staging, hasil restore - ia bisa menghapus
        //    konsumen NYATA yang bukan duplikat. Sekarang hanya duplikat sungguhan yang dihapus, dan
        //    hanya yang TIDAK dirujuk tabel mana pun; duplikat yang sudah punya data menghentikan
        //    migrasi dengan pesan jelas agar digabung manual.
        $duplikat = DB::select(
            'SELECT k.id_konsumen, k.nama_konsumen FROM konsumen k
             JOIN (SELECT LOWER(TRIM(nama_konsumen)) n, TRIM(telepon) t, MIN(id_konsumen) keep_id
                   FROM konsumen GROUP BY n, t HAVING COUNT(*) > 1) d
               ON LOWER(TRIM(k.nama_konsumen)) = d.n AND TRIM(k.telepon) = d.t
             WHERE k.id_konsumen <> d.keep_id'
        );
        foreach ($duplikat as $d) {
            try {
                DB::table('konsumen')->where('id_konsumen', $d->id_konsumen)->delete();
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    "Konsumen ganda #{$d->id_konsumen} ({$d->nama_konsumen}) sudah dirujuk data lain dan tidak dihapus otomatis. "
                    . 'Gabungkan manual ke konsumen yang sama, lalu jalankan migrasi lagi.'
                );
            }
        }

        // 4. Kunci: id_unique tidak boleh NULL; unique pair (nama_norm,
        //    telp_norm); unique id_unique.
        Schema::table('konsumen', function (Blueprint $table) {
            if (!Schema::hasColumn('konsumen', 'nama_norm')) {
                $table->string('nama_norm', 255)->virtualAs("LOWER(TRIM(`nama_konsumen`))");
                $table->string('telp_norm', 50)->virtualAs("TRIM(`telepon`)");
                $table->unique(['nama_norm', 'telp_norm'], 'uq_konsumen_nama_telp_norm');
            }
            $table->char('id_unique', 36)->nullable(false)->change();
            $table->unique('id_unique', 'uq_konsumen_id_unique');
        });
        DB::statement('ALTER TABLE konsumen MODIFY id_unique CHAR(36) NOT NULL DEFAULT (UUID())');
    }

    public function down(): void
    {
        // Tidak ada rollback penghapusan data - clone backup (.enc) bila butuh.
        Schema::table('konsumen', function (Blueprint $table) {
            $table->dropUnique('uq_konsumen_nama_telp_norm');
            if (Schema::hasColumn('konsumen', 'nama_norm')) $table->dropColumn(['nama_norm', 'telp_norm']);
            $table->dropUnique('uq_konsumen_id_unique');
            if (Schema::hasColumn('konsumen', 'id_unique')) $table->dropColumn('id_unique');
        });
    }
};
