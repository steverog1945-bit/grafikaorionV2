<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyamakan DEFAULT id_unique untuk database yang sudah menjalankan
 * migrasi 2026_11_11_090000 lebih dulu.
 *
 * Migrasi lama hanya berlaku saat pertama kali dijalankan, sehingga
 * perubahan di dalamnya (menambah DEFAULT UUID) tidak menyentuh database
 * yang sudah ter-migrasi. Tanpa default, INSERT yang tidak menyebut
 * id_unique (mis. IsiDataDemoCommand) gagal dengan "Field 'id_unique'
 * doesn't have a default value" pada mode SQL strict.
 *
 * MariaDB 10.2+ / MySQL 8.0.13+ mendukung DEFAULT (UUID()). V2 berjalan di
 * MariaDB 10.4 dan sudah diuji. Operasi ini hanya mengubah default kolom,
 * tidak menyentuh data yang ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('konsumen', 'id_unique')) {
            return;
        }

        DB::statement('ALTER TABLE konsumen MODIFY id_unique CHAR(36) NOT NULL DEFAULT (UUID())');
    }

    public function down(): void
    {
        if (!Schema::hasColumn('konsumen', 'id_unique')) {
            return;
        }

        DB::statement('ALTER TABLE konsumen MODIFY id_unique CHAR(36) NOT NULL');
    }
};
