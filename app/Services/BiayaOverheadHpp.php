<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Biaya overhead tetap bulanan (air PAM, gaji staf, biaya tetap lain) yang
 * dialokasikan ke HPP per jam mesin.
 *
 * Dasar alokasi: jam mesin tercatat di ERP (transaksi_detail.qty × jam
 * printing/curring per unit produk). Ini pilihan yang paling dekat dengan
 * pemakaian kapasitas pabrik dan tidak butuh input manual per order.
 *
 * Tarif yang dipakai saat checkout adalah tarif bulan lalu (predetermined
 * overhead rate): biaya tetap bulan berjalan belum lunas saat order masuk,
 * jadi memakai realisasi bulan sebelumnya lebih stabil dan tidak mengubah
 * harga nota yang sudah dibuat.
 *
 * Bila tidak ada jam mesin sama sekali, tarif = 0 (overhead tidak
 * dibebankan) supaya HPP tidak mengarang angka.
 */
class BiayaOverheadHpp
{
    /** Total biaya tetap aktif per bulan. */
    public static function totalBulanan(): float
    {
        if (! Schema::hasTable('biaya_overhead_bulanan')) {
            return 0.0;
        }

        return round((float) DB::table('biaya_overhead_bulanan')
            ->where('aktif', true)
            ->sum('nominal'), 2);
    }

    /** Tarif overhead per jam mesin untuk satu periode (YYYY-MM). */
    public static function tarifPerJam(string $periode): float
    {
        $total = self::totalBulanan();
        if ($total <= 0) {
            return 0.0;
        }

        $jam = ListrikHpp::jamSemuaMesinPeriode($periode);
        if ($jam <= 0) {
            return 0.0;
        }

        return round($total / $jam, 2);
    }

    /**
     * Tarif untuk transaksi bertanggal tertentu: bulan sebelumnya. Bila bulan
     * itu tidak punya jam mesin, cari mundur sampai 6 bulan agar tarif tidak
     * tiba-tiba 0 hanya karena bulan lalu sepi transaksi.
     */
    public static function tarifUntukTanggal(?string $tanggal): float
    {
        try {
            $acuan = $tanggal ? Carbon::parse($tanggal) : Carbon::now();
        } catch (\Throwable $e) {
            $acuan = Carbon::now();
        }

        for ($i = 1; $i <= 6; $i++) {
            $periode = $acuan->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $tarif = self::tarifPerJam($periode);
            if ($tarif > 0) {
                return $tarif;
            }
        }

        return 0.0;
    }

    /**
     * HPP overhead satu baris nota: jam mesin per unit × qty × tarif/jam.
     * `$jamPerUnit` = printing + curring (curring hanya bila mesin DTF).
     */
    public static function hitungItem(float $jamPerUnit, float $qty, float $tarifPerJam): float
    {
        return round(max(0, $jamPerUnit) * max(0, $qty) * max(0, $tarifPerJam), 2);
    }
}
