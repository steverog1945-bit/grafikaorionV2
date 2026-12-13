<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign key untuk kolom referensi uang dan stok yang kritis.
 *
 * Sebelum dijalankan pada database berisi data, periksa referensi yatim
 * dengan query di docs/audit/FOREIGN_KEY_KRITIS.md. Migrasi ini sengaja
 * gagal bila masih ada baris yatim, supaya data rusak tidak tersembunyi.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{0:string, 1:string, 2:string, 3:string, 4:string}>
     */
    private array $fks = [
        // Finishing: master bahan/kategori/mesin/satuan boleh kosong -> SET NULL.
        ['finishing', 'id_bahan', 'bahan_baku', 'id_bahan', 'set null'],
        ['finishing', 'id_kategori', 'kategori', 'id_kategori', 'set null'],
        ['finishing', 'id_mesin', 'mesin', 'id_mesin', 'set null'],
        ['finishing', 'id_satuan', 'satuan', 'id_satuan', 'set null'],
        ['finishing_alias', 'id_finishing', 'finishing', 'id_finishing', 'cascade'],

        // Harga: baris harga milik produk; golongan konsumen sudah dijaga
        // GolonganController sebelum hapus, jadi RESTRICT hanya jaring pengaman.
        ['harga_siap_cetak', 'id_produk', 'produk', 'id_produk', 'cascade'],
        ['harga_siap_cetak', 'id_golongan', 'golongan_konsumen', 'id_golongan', 'restrict'],

        // Jersey: baris potong stok ikut order, tetapi bahan tidak boleh hilang.
        ['jersey_order_potong_stok', 'id_bahan', 'bahan_baku', 'id_bahan', 'restrict'],
        ['jersey_order_potong_stok', 'jersey_order_id', 'jersey_orders', 'id', 'cascade'],
        ['jersey_sublime_potong_stok', 'id_bahan', 'bahan_baku', 'id_bahan', 'restrict'],
        ['jersey_sublime_potong_stok', 'jersey_order_id', 'jersey_orders', 'id', 'cascade'],
        ['jersey_sublime_usage', 'id_bahan', 'bahan_baku', 'id_bahan', 'restrict'],
        ['jersey_sublime_usage', 'id_user', 'users', 'id_user', 'set null'],
        ['jersey_sublime_usage', 'jersey_order_id', 'jersey_orders', 'id', 'cascade'],

        // Kas dan hutang: riwayat tidak boleh kehilangan pemiliknya diam-diam.
        ['kas_harian', 'id_user', 'users', 'id_user', 'restrict'],
        ['pembayaran_hutang', 'id_user', 'users', 'id_user', 'set null'],
        ['pembayaran_riwayat', 'id_kas', 'kas_harian', 'id_kas', 'set null'],
        ['pembayaran_riwayat', 'id_transaksi', 'transaksi', 'id_transaksi', 'restrict'],

        // Pemakaian tinta: riwayat pemakaian bahan per mesin.
        ['pemakaian_tinta', 'id_bahan', 'bahan_baku', 'id_bahan', 'restrict'],
        ['pemakaian_tinta', 'id_mesin', 'mesin', 'id_mesin', 'restrict'],

        // Pivot produk-finishing.
        ['produk_finishing', 'id_finishing', 'finishing', 'id_finishing', 'cascade'],
        ['produk_finishing', 'id_produk', 'produk', 'id_produk', 'cascade'],

        // Detail transaksi: baris bahan/finishing ikut detail (histori), bahan
        // dan finishing tidak boleh dihapus selama masih dipakai histori.
        ['transaksi_detail_bahan_pakai', 'id_bahan', 'bahan_baku', 'id_bahan', 'restrict'],
        ['transaksi_detail_bahan_pakai', 'id_detail', 'transaksi_detail', 'id_detail', 'cascade'],
        ['transaksi_detail_finishing', 'id_detail', 'transaksi_detail', 'id_detail', 'cascade'],
        ['transaksi_detail_finishing', 'id_finishing', 'finishing', 'id_finishing', 'restrict'],

        // Mesin pada produk boleh kosong.
        ['produk', 'id_mesin', 'mesin', 'id_mesin', 'set null'],

        // Setting harga.
        ['setting_harga', 'id_golongan', 'golongan_konsumen', 'id_golongan', 'restrict'],
        ['setting_harga', 'id_satuan', 'satuan', 'id_satuan', 'set null'],
        ['setting_harga', 'id_satuan_berlaku', 'satuan', 'id_satuan', 'set null'],
    ];

    public function up(): void
    {
        // Samakan tipe dulu supaya FK bisa dibuat (int -> bigint, tanpa ubah nilai).
        Schema::table('pemakaian_tinta', function (Blueprint $t) {
            $t->unsignedBigInteger('id_bahan')->change();
            $t->unsignedBigInteger('id_mesin')->change();
        });

        foreach ($this->fks as [$tabel, $kolom, $acuan, $acuanKolom, $onDelete]) {
            Schema::table($tabel, function (Blueprint $t) use ($tabel, $kolom, $acuan, $acuanKolom, $onDelete) {
                $t->foreign($kolom, "fk_{$tabel}_{$kolom}")
                    ->references($acuanKolom)
                    ->on($acuan)
                    ->onDelete($onDelete);
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->fks) as [$tabel, $kolom]) {
            Schema::table($tabel, function (Blueprint $t) use ($tabel, $kolom) {
                $t->dropForeign("fk_{$tabel}_{$kolom}");
            });
        }
    }
};
