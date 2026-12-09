<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Titik listrik (meteran) + penetapan tarif HPP dari tagihan nyata.
 *
 * Pemilik membayar listrik di tiga tempat, jadi tagihan tidak bisa dianggap
 * satu tarif PLN global. Tiap titik punya tagihan rupiah sendiri dan daftar
 * mesin yang dilayaninya. Tarif efektif titik = tagihan / kWh titik.
 *
 * Sumber kWh, berurutan:
 * 1. `kwh_per_bulan` yang diisi operator dari rekening/token (paling akurat);
 * 2. estimasi dari pemakaian yang tercatat di ERP: Σ (kWh/jam mesin × jam
 *    mesin bulan itu). Jam mesin dihitung dari transaksi_detail.qty ×
 *    produk.printing_jam_per_unit + curring_jam_per_unit.
 *
 * Estimasi hanya pembagi tagihan, bukan pengganti meter kWh. Bila tidak ada
 * kWh dan tidak ada transaksi, tarif titik = null (tidak diterapkan) supaya
 * HPP tidak menebak.
 *
 * Mesin tidak pernah dibuat/dihapus di sini. Hanya baris yang sudah ada yang
 * diberi `titik_listrik_id` dan `tarif_listrik_per_kwh`.
 */
class ListrikHpp
{

    /** kWh/jam mesin (printing + curring DTF). */
    public static function kwhPerJamMesin(?object $mesin): float
    {
        $printing = BiayaMesinHpp::kwhPerJam(
            BiayaMesinHpp::dayaPrintingEfektif($mesin),
            BiayaMesinHpp::faktorPrintingEfektif($mesin)
        );
        $curring = BiayaMesinHpp::kwhPerJam(
            BiayaMesinHpp::dayaCurringEfektif($mesin),
            BiayaMesinHpp::faktorCurringEfektif($mesin)
        );

        return round($printing + $curring, 6);
    }

    /** Jam mesin tercatat dari transaksi pada satu bulan (YYYY-MM). */
    public static function jamMesinPeriode(int $idMesin, string $periode): float
    {
        [$awal, $akhir] = self::rentangPeriode($periode);

        if ($awal === null) {
            return 0.0;
        }

        if (
            ! Schema::hasColumn('produk', 'printing_jam_per_unit')
            || ! Schema::hasTable('transaksi_detail')
            || ! Schema::hasTable('transaksi')
        ) {
            return 0.0;
        }

        $sql = 'COALESCE(d.qty, 0) * (COALESCE(p.printing_jam_per_unit, 0) + COALESCE(p.curring_jam_per_unit, 0))';

        return (float) DB::table('transaksi_detail as d')
            ->join('transaksi as t', 'd.id_transaksi', '=', 't.id_transaksi')
            ->join('produk as p', 'd.id_produk', '=', 'p.id_produk')
            ->where('p.id_mesin', $idMesin)
            ->where('t.tgl_order', '>=', $awal)
            ->where('t.tgl_order', '<', $akhir)
            ->sum(DB::raw($sql));
    }

    /** Jam mesin seluruh mesin pada satu bulan. */
    public static function jamSemuaMesinPeriode(string $periode): float
    {
        [$awal, $akhir] = self::rentangPeriode($periode);

        if ($awal === null) {
            return 0.0;
        }

        if (
            ! Schema::hasColumn('produk', 'printing_jam_per_unit')
            || ! Schema::hasTable('transaksi_detail')
            || ! Schema::hasTable('transaksi')
        ) {
            return 0.0;
        }

        $sql = 'COALESCE(d.qty, 0) * (COALESCE(p.printing_jam_per_unit, 0) + COALESCE(p.curring_jam_per_unit, 0))';

        return (float) DB::table('transaksi_detail as d')
            ->join('transaksi as t', 'd.id_transaksi', '=', 't.id_transaksi')
            ->join('produk as p', 'd.id_produk', '=', 'p.id_produk')
            ->where('t.tgl_order', '>=', $awal)
            ->where('t.tgl_order', '<', $akhir)
            ->sum(DB::raw($sql));
    }

    /**
     * Estimasi kWh titik dari pemakaian tercatat.
     *
     * @return float kWh
     */
    public static function estimasiKwhTitik(object $titik): float
    {
        $periode = (string) ($titik->periode ?? '');

        if (self::rentangPeriode($periode)[0] === null) {
            return 0.0;
        }

        $mesin = DB::table('mesin')
            ->where('titik_listrik_id', (int) $titik->id)
            ->orderBy('id_mesin')
            ->get();

        $kwh = 0.0;
        foreach ($mesin as $m) {
            $jam = self::jamMesinPeriode((int) $m->id_mesin, $periode);
            $kwh += self::kwhPerJamMesin($m) * $jam;
        }

        return round($kwh, 4);
    }

    /**
     * Tarif efektif titik.
     *
     * @return array{tarif: float|null, kwh: float, sumber: string}
     */
    public static function tarifTitik(object $titik): array
    {
        $kwhRekening = (float) ($titik->kwh_per_bulan ?? 0);
        $tagihan = (float) ($titik->tagihan_per_bulan ?? 0);

        if ($tagihan <= 0) {
            return ['tarif' => null, 'kwh' => 0.0, 'sumber' => 'tagihan-kosong'];
        }

        if ($kwhRekening > 0) {
            return [
                'tarif' => round($tagihan / $kwhRekening, 2),
                'kwh' => $kwhRekening,
                'sumber' => 'rekening',
            ];
        }

        $kwhEstimasi = self::estimasiKwhTitik($titik);

        if ($kwhEstimasi > 0) {
            return [
                'tarif' => round($tagihan / $kwhEstimasi, 2),
                'kwh' => $kwhEstimasi,
                'sumber' => 'estimasi',
            ];
        }

        return ['tarif' => null, 'kwh' => 0.0, 'sumber' => 'tanpa-data'];
    }

    /**
     * Tulis tarif efektif titik ke `mesin.tarif_listrik_per_kwh` untuk semua
     * mesin di titik itu. Mengembalikan jumlah mesin yang berubah.
     */
    public static function terapkanKeMesin(object $titik): int
    {
        if (! Schema::hasColumn('mesin', 'tarif_listrik_per_kwh')) {
            return 0;
        }

        $tarif = self::tarifTitik($titik)['tarif'];

        if ($tarif === null) {
            return 0;
        }

        $mesin = DB::table('mesin')
            ->where('titik_listrik_id', (int) $titik->id)
            ->get(['id_mesin', 'nama_mesin', 'tarif_listrik_per_kwh']);

        $berubah = 0;
        foreach ($mesin as $m) {
            $lama = (float) ($m->tarif_listrik_per_kwh ?? 0);
            if (abs($lama - $tarif) < 0.005) {
                continue;
            }

            DB::table('mesin')->where('id_mesin', $m->id_mesin)->update([
                'tarif_listrik_per_kwh' => $tarif,
            ]);
            \App\Services\AuditLogger::log(
                'updated',
                \App\Models\Mesin::class,
                (int) $m->id_mesin,
                ['tarif_listrik_per_kwh' => $lama],
                ['tarif_listrik_per_kwh' => $tarif],
                'Tarif listrik dari titik: ' . $titik->nama
            );
            $berubah++;
        }

        return $berubah;
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function rentangPeriode(string $periode): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            return [null, null];
        }

        try {
            $awal = Carbon::createFromFormat('Y-m-d H:i:s', $periode . '-01 00:00:00');
        } catch (\Throwable $e) {
            return [null, null];
        }

        return [
            $awal->format('Y-m-d H:i:s'),
            $awal->copy()->addMonthNoOverflow()->format('Y-m-d H:i:s'),
        ];
    }

}
