<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Matikan penyuntikan otomatis Mata Ayam Pojok (Standar) untuk FLS280
 * (keputusan owner 24 Des 2026): finishing ini menjadi pilihan manual.
 *
 * Sebelumnya baris master berisi otomatis_kelompok = 'FLS280' dan
 * qty_otomatis_per_unit = 4. Logika auto-inject di PenjualanCheckoutService
 * sudah dihapus; migrasi ini merapikan data master supaya tidak ada sisa
 * konfigurasi otomatis. Nilai lama dibackup untuk rollback.
 */
return new class extends Migration
{
    private const NAMA_BACKUP = 'finishing_mata_ayam_manual_backup_20261224';

    private const NAMA_FINISHING = 'Mata Ayam Pojok (Standar)';

    public function up(): void
    {
        if (!Schema::hasTable('finishing')) {
            return;
        }

        $rows = DB::table('finishing')
            ->where('nama_finishing', self::NAMA_FINISHING)
            ->where(function ($q) {
                $q->whereNotNull('otomatis_kelompok')
                    ->orWhere('qty_otomatis_per_unit', '>', 0);
            })
            ->get(['id_finishing', 'otomatis_kelompok', 'qty_otomatis_per_unit']);

        if ($rows->isEmpty()) {
            return;
        }

        Schema::dropIfExists(self::NAMA_BACKUP);
        Schema::create(self::NAMA_BACKUP, function (Blueprint $table) {
            $table->unsignedBigInteger('id_finishing')->primary();
            $table->string('otomatis_kelompok', 50)->nullable();
            $table->decimal('qty_otomatis_per_unit', 10, 3)->default(0);
        });

        foreach ($rows as $row) {
            DB::table(self::NAMA_BACKUP)->insert([
                'id_finishing' => $row->id_finishing,
                'otomatis_kelompok' => $row->otomatis_kelompok,
                'qty_otomatis_per_unit' => $row->qty_otomatis_per_unit,
            ]);
        }

        DB::table('finishing')
            ->whereIn('id_finishing', $rows->pluck('id_finishing')->all())
            ->update([
                'otomatis_kelompok' => null,
                'qty_otomatis_per_unit' => 0,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::NAMA_BACKUP)) {
            return;
        }

        foreach (DB::table(self::NAMA_BACKUP)->get() as $row) {
            DB::table('finishing')
                ->where('id_finishing', $row->id_finishing)
                ->update([
                    'otomatis_kelompok' => $row->otomatis_kelompok,
                    'qty_otomatis_per_unit' => $row->qty_otomatis_per_unit,
                    'updated_at' => now(),
                ]);
        }

        Schema::drop(self::NAMA_BACKUP);
    }
};
