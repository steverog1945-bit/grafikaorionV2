<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaman tambahan: naikkan harga Styrofoam yang di master lokal masih
 * Rp 40.000/m2 menjadi Rp 65.000/m2 (keputusan owner 24 Des 2026).
 *
 * Migrasi 2026_12_24_100000 sudah diperluas untuk mengenali Rp 35.000 dan
 * Rp 40.000 sekaligus. Migrasi ini hanya dibutuhkan bila versi awal
 * 2026_12_24_100000 sempat dijalankan sebelum diperluas: versi awal itu
 * hanya mengubah baris Rp 35.000 sehingga baris lokal Rp 40.000 belum naik.
 * Pada database yang belum menjalankan migrasi awal, migrasi ini tidak
 * mengubah apa pun (baris sudah Rp 65.000).
 */
return new class extends Migration
{
    private const NAMA_BACKUP = 'styrofoam_harga_lama_40000_20261224';

    private const HARGA_LAMA = 40000;

    private const HARGA_BARU = 65000;

    public function up(): void
    {
        $idStyrofoam = DB::table('finishing')
            ->where('nama_finishing', 'like', '%styrofoam%')
            ->where('harga_default', self::HARGA_LAMA)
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
            ->where('harga_default', self::HARGA_LAMA)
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
