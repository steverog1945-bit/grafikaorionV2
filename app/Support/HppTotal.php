<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Ekspresi SQL HPP TOTAL untuk laporan yang menjumlahkan HPP per baris nota.
 *
 * HPP bukan hanya bahan: sejak HPP additive, satu baris transaksi_detail
 * terdiri dari hpp_snapshot (bahan) + hpp_printing + hpp_curring (listrik
 * mesin) + hpp_overhead (air/gaji dialokasikan per jam mesin). Kolom additive
 * dicek dengan Schema supaya laporan tetap jalan sebelum migrasinya ada
 * (pre-migration = 0).
 *
 * Dipakai bersama oleh Laporan HPP, Dashboard Eksekutif, Analisis, Job
 * Costing supaya satuan angka tidak berbeda antar halaman.
 */
class HppTotal
{
    /** Nama kolom komponen HPP tambahan, urut tampilan. */
    public const KOMPONEN = ['hpp_printing', 'hpp_curring', 'hpp_overhead'];

    /** @return array<int, string> kolom yang benar-benar ada di database */
    public static function kolomTersedia(): array
    {
        return array_values(array_filter(
            self::KOMPONEN,
            fn (string $kolom) => Schema::hasColumn('transaksi_detail', $kolom)
        ));
    }

    /**
     * SQL SUM HPP total untuk alias tabel transaksi_detail tertentu.
     * Contoh: HppTotal::sql('d') = SUM(COALESCE(d.hpp_snapshot,0) + ...)
     */
    public static function sumSql(string $alias = 'transaksi_detail'): string
    {
        return 'SUM(' . self::barisSql($alias) . ')';
    }

    /** Ekspresi HPP satu baris (tanpa SUM) untuk SELECT per baris. */
    public static function barisSql(string $alias = 'transaksi_detail'): string
    {
        $bagian = ["COALESCE({$alias}.hpp_snapshot, 0)"];

        foreach (self::KOMPONEN as $kolom) {
            $bagian[] = Schema::hasColumn('transaksi_detail', $kolom)
                ? "COALESCE({$alias}.{$kolom}, 0)"
                : '0';
        }

        return implode(' + ', $bagian);
    }
}
