<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign key untuk kolom referensi uang dan stok yang kritis (IDEMPOTEN).
 *
 * Kenapa idempotent: sebagian besar FK ini sudah dibuat migrasi asli dan
 * 2026_09_30_120000_restore_missing_foreign_keys pada instalasi baru, jadi
 * pembuatan tanpa cek akan gagal "Duplicate foreign key constraint name".
 * Pada database yang mengalami schema drift (FK hilang, mis. hasil impor
 * ulang), migrasi ini melengkapinya.
 *
 * Baris yatim diarsipkan dulu ke storage/app/orphan_fk_*.json lalu dibuang
 * supaya FK bisa dibuat. WAJIB backup database sebelum menjalankan pada
 * database berisi data; periksa hitungan yatim lebih dulu dengan query di
 * docs/audit/FOREIGN_KEY_KRITIS.md.
 *
 * down() sengaja kosong (alasan sama dengan restore_missing_foreign_keys):
 * FK-FK bernama fk_* juga bisa berasal dari migrasi asli, melepasnya akan
 * merusak skema. Rollback = restore backup.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{0:string, 1:string, 2:string, 3:string, 4:string}>
     */
    private array $fks = [
        // Finishing: master bahan/kategori/mesin/satuan boleh kosong -> SET NULL.
        ['finishing', 'id_bahan', 'bahan_baku', 'id_bahan', 'SET NULL'],
        ['finishing', 'id_kategori', 'kategori', 'id_kategori', 'SET NULL'],
        ['finishing', 'id_mesin', 'mesin', 'id_mesin', 'SET NULL'],
        ['finishing', 'id_satuan', 'satuan', 'id_satuan', 'SET NULL'],
        ['finishing_alias', 'id_finishing', 'finishing', 'id_finishing', 'CASCADE'],

        // Harga: baris harga milik produk; golongan konsumen sudah dijaga
        // GolonganController sebelum hapus, jadi RESTRICT hanya jaring pengaman.
        ['harga_siap_cetak', 'id_produk', 'produk', 'id_produk', 'CASCADE'],
        ['harga_siap_cetak', 'id_golongan', 'golongan_konsumen', 'id_golongan', 'RESTRICT'],

        // Jersey: baris potong stok ikut order, tetapi bahan tidak boleh hilang.
        ['jersey_order_potong_stok', 'id_bahan', 'bahan_baku', 'id_bahan', 'RESTRICT'],
        ['jersey_order_potong_stok', 'jersey_order_id', 'jersey_orders', 'id', 'CASCADE'],
        ['jersey_sublime_potong_stok', 'id_bahan', 'bahan_baku', 'id_bahan', 'RESTRICT'],
        ['jersey_sublime_potong_stok', 'jersey_order_id', 'jersey_orders', 'id', 'CASCADE'],
        ['jersey_sublime_usage', 'id_bahan', 'bahan_baku', 'id_bahan', 'RESTRICT'],
        ['jersey_sublime_usage', 'id_user', 'users', 'id_user', 'SET NULL'],
        ['jersey_sublime_usage', 'jersey_order_id', 'jersey_orders', 'id', 'CASCADE'],

        // Kas dan hutang: riwayat tidak boleh kehilangan pemiliknya diam-diam.
        ['kas_harian', 'id_user', 'users', 'id_user', 'RESTRICT'],
        ['pembayaran_hutang', 'id_user', 'users', 'id_user', 'SET NULL'],
        ['pembayaran_riwayat', 'id_kas', 'kas_harian', 'id_kas', 'SET NULL'],
        ['pembayaran_riwayat', 'id_transaksi', 'transaksi', 'id_transaksi', 'RESTRICT'],

        // Pemakaian tinta: riwayat pemakaian bahan per mesin.
        ['pemakaian_tinta', 'id_bahan', 'bahan_baku', 'id_bahan', 'RESTRICT'],
        ['pemakaian_tinta', 'id_mesin', 'mesin', 'id_mesin', 'RESTRICT'],

        // Pivot produk-finishing.
        ['produk_finishing', 'id_finishing', 'finishing', 'id_finishing', 'CASCADE'],
        ['produk_finishing', 'id_produk', 'produk', 'id_produk', 'CASCADE'],

        // Detail transaksi: baris bahan/finishing ikut detail (histori), bahan
        // dan finishing tidak boleh dihapus selama masih dipakai histori.
        ['transaksi_detail_bahan_pakai', 'id_bahan', 'bahan_baku', 'id_bahan', 'RESTRICT'],
        ['transaksi_detail_bahan_pakai', 'id_detail', 'transaksi_detail', 'id_detail', 'CASCADE'],
        ['transaksi_detail_finishing', 'id_detail', 'transaksi_detail', 'id_detail', 'CASCADE'],
        ['transaksi_detail_finishing', 'id_finishing', 'finishing', 'id_finishing', 'RESTRICT'],

        // Mesin pada produk boleh kosong.
        ['produk', 'id_mesin', 'mesin', 'id_mesin', 'SET NULL'],

        // Setting harga.
        ['setting_harga', 'id_golongan', 'golongan_konsumen', 'id_golongan', 'RESTRICT'],
        ['setting_harga', 'id_satuan', 'satuan', 'id_satuan', 'SET NULL'],
        ['setting_harga', 'id_satuan_berlaku', 'satuan', 'id_satuan', 'SET NULL'],
    ];

    public function up(): void
    {
        $this->samakanTipePemakaianTinta();

        $arsip = [];
        $ditambah = 0;
        $dilewati = [];

        foreach ($this->fks as [$tabel, $kolom, $induk, $kolomInduk, $aturan]) {
            if (! Schema::hasTable($tabel) || ! Schema::hasTable($induk) || ! Schema::hasColumn($tabel, $kolom)) {
                continue;
            }
            if ($this->sudahAdaFk($tabel, $kolom)) {
                continue;
            }

            $nama = 'fk_'.$tabel.'_'.$kolom;
            if ($this->namaSudahDipakai($nama)) {
                $dilewati[] = "{$tabel}.{$kolom}: nama constraint {$nama} sudah dipakai, dilewati";

                continue;
            }

            $orphan = DB::table($tabel.' as a')
                ->leftJoin($induk.' as b', 'b.'.$kolomInduk, '=', 'a.'.$kolom)
                ->whereNotNull('a.'.$kolom)->whereNull('b.'.$kolomInduk)
                ->select('a.*');

            $jumlahOrphan = (clone $orphan)->count();
            if ($jumlahOrphan > 0) {
                $arsip["{$tabel}.{$kolom}"] = $orphan->get()->map(fn ($r) => (array) $r)->all();
                DB::table($tabel)->whereNotNull($kolom)
                    ->whereNotIn($kolom, DB::table($induk)->select($kolomInduk))
                    ->delete();
                Log::warning("tambah_foreign_key_kritis: {$jumlahOrphan} baris yatim {$tabel}.{$kolom} diarsipkan lalu dibuang agar FK bisa dibuat");
            }

            try {
                DB::statement("ALTER TABLE `{$tabel}` ADD CONSTRAINT `{$nama}` FOREIGN KEY (`{$kolom}`) REFERENCES `{$induk}` (`{$kolomInduk}`) ON DELETE {$aturan}");
                $ditambah++;
            } catch (Throwable $e) {
                $dilewati[] = "{$tabel}.{$kolom}: ".substr($e->getMessage(), 0, 160);
            }
        }

        if ($arsip !== []) {
            $file = storage_path('app/orphan_fk_'.date('Ymd_His').'.json');
            @file_put_contents($file, json_encode($arsip, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            Log::warning('tambah_foreign_key_kritis: baris yatim diarsipkan sebelum dibuang', ['file' => $file, 'ringkasan' => array_map('count', $arsip)]);
        }
        Log::info("tambah_foreign_key_kritis: {$ditambah} FK ditambahkan");
        foreach ($dilewati as $d) {
            Log::warning('tambah_foreign_key_kritis dilewati: '.$d);
        }
    }

    public function down(): void
    {
        // Sengaja tidak melepas apa pun (lihat docblock kelas).
    }

    /** Samakan tipe kolom pemakaian_tinta ke bigint unsigned bila FK-nya belum ada. */
    private function samakanTipePemakaianTinta(): void
    {
        if (! Schema::hasTable('pemakaian_tinta')) {
            return;
        }

        foreach (['id_bahan', 'id_mesin'] as $kolom) {
            if (! Schema::hasColumn('pemakaian_tinta', $kolom) || $this->sudahAdaFk('pemakaian_tinta', $kolom)) {
                continue;
            }

            $tipe = (string) (DB::selectOne(
                'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['pemakaian_tinta', $kolom]
            )?->COLUMN_TYPE ?? '');

            if (stripos($tipe, 'bigint') === false) {
                Schema::table('pemakaian_tinta', function (Blueprint $t) use ($kolom) {
                    $t->unsignedBigInteger($kolom)->change();
                });
            }
        }
    }

    private function sudahAdaFk(string $tabel, string $kolom): bool
    {
        foreach (Schema::getForeignKeys($tabel) as $fk) {
            if (in_array($kolom, $fk['columns'], true)) {
                return true;
            }
        }

        return false;
    }

    private function namaSudahDipakai(string $nama): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', $nama)
            ->exists();
    }
};
