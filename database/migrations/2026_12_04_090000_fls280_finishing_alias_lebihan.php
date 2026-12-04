<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alias singkat "lebihan" untuk finishing FLS280 "Lebihan 2,5 cm".
 *
 * Deskripsi berkas yang ditulis kasir hampir selalu memakai kata pendek
 * ("100x50 lebihan"), bukan nama resmi master ("Lebihan 2,5 cm"). Tanpa
 * alias ini RekonsiliasiNotaService::kamus() hanya mengenal nama resmi,
 * sehingga:
 *   - hard block "berkas menyebut pekerjaan yang belum ditagih" tidak
 *     pernah menyala untuk lebihan, dan
 *   - form Penjualan tidak bisa mengisi finishing lebihan dari deskripsi.
 *
 * Migrasi ini idempoten: baris alias hanya ditambahkan bila master
 * finishing-nya sudah ada dan alias yang sama belum tercatat. Tidak
 * mengubah master finishing, produk, maupun data transaksi.
 */
return new class extends Migration
{
    /** @var array<string, string> alias => nama_finishing resmi */
    public const ALIAS = [
        'lebihan' => 'Lebihan 2,5 cm',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('finishing') || ! Schema::hasTable('finishing_alias')) {
            return;
        }

        foreach (self::ALIAS as $alias => $namaFinishing) {
            $idFinishing = DB::table('finishing')
                ->where('nama_finishing', $namaFinishing)
                ->value('id_finishing');

            if (! $idFinishing) {
                continue;
            }

            $sudahAda = DB::table('finishing_alias')
                ->where('id_finishing', $idFinishing)
                ->where('alias', $alias)
                ->exists();

            if ($sudahAda) {
                continue;
            }

            DB::table('finishing_alias')->insert([
                'id_finishing' => $idFinishing,
                'alias' => $alias,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('finishing_alias') || ! Schema::hasTable('finishing')) {
            return;
        }

        foreach (self::ALIAS as $alias => $namaFinishing) {
            $idFinishing = DB::table('finishing')
                ->where('nama_finishing', $namaFinishing)
                ->value('id_finishing');

            if (! $idFinishing) {
                continue;
            }

            DB::table('finishing_alias')
                ->where('id_finishing', $idFinishing)
                ->where('alias', $alias)
                ->delete();
        }
    }
};
