<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bersih-bersih index lama yang sudah tertutup index komposit (prefix kiri
 * sama). Index komposit tercipta belakangan, tetapi index tunggal lamanya
 * tidak pernah dihapus sehingga setiap INSERT/UPDATE menulis dua struktur
 * yang sama gunanya.
 *
 * EXPLAIN pada staging (query per tabel di bawah) memilih index komposit,
 * bukan index tunggalnya - jadi menghapus index tunggal tidak mengubah plan:
 * - jurnal_umum: laporan Buku Besar (kode_akun + tgl_jurnal) memakai
 *   jurnal_umum_akun_tgl_debet_kredit_index (kode_akun, tgl_jurnal, debet,
 *   kredit) yang berprefix sama.
 * - pembayaran_riwayat: rekap per nota (id_transaksi) memakai
 *   pembayaran_riwayat_cover (id_transaksi, nominal).
 * - transaksi_detail_bahan_pakai: WHERE id_detail memakai
 *   ..._id_detail_id_bahan_index (id_detail, id_bahan).
 * - harga_siap_cetak: WHERE id_produk memakai
 *   ..._id_produk_id_golongan_index (id_produk, id_golongan).
 *
 * Index tunggal ini juga index pendukung FOREIGN KEY; index komposit yang
 * tetap ada sudah memenuhi syarat kolom kiri FK, jadi FK tetap valid.
 * Idempoten: SHOW INDEX dulu, seperti migration index pendahulunya.
 */
return new class extends Migration
{
    private const INDEX = [
        'jurnal_umum' => [
            'jurnal_umum_kode_akun_tgl_jurnal_index' => ['kode_akun', 'tgl_jurnal'],
        ],
        'pembayaran_riwayat' => [
            'pembayaran_riwayat_id_transaksi_index' => ['id_transaksi'],
        ],
        'transaksi_detail_bahan_pakai' => [
            'transaksi_detail_bahan_pakai_id_detail_index' => ['id_detail'],
        ],
        'harga_siap_cetak' => [
            'harga_siap_cetak_id_produk_index' => ['id_produk'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEX as $tabel => $daftar) {
            Schema::table($tabel, function (Blueprint $table) use ($tabel, $daftar) {
                foreach (array_keys($daftar) as $nama) {
                    if ($this->adaIndex($tabel, $nama)) {
                        $table->dropIndex($nama);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEX as $tabel => $daftar) {
            Schema::table($tabel, function (Blueprint $table) use ($tabel, $daftar) {
                foreach ($daftar as $nama => $kolom) {
                    if (! $this->adaIndex($tabel, $nama)) {
                        $table->index($kolom, $nama);
                    }
                }
            });
        }
    }

    private function adaIndex(string $table, string $index): bool
    {
        return collect(DB::select("SHOW INDEX FROM {$table}"))->pluck('Key_name')->contains($index);
    }
};
