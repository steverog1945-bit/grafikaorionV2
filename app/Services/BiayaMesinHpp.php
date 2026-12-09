<?php

namespace App\Services;

/**
 * Biaya printing + curring mesin per unit (ADDITIVE HPP).
 *
 * Satu mesin `mesin.id_mesin`, mis. Rhinotec DTF60 H2 yang printing +
 * curring terintegrasi. Printing + curring dihitung per proses + jam, tanpa
 * hitung unit kedua. `hpp_snapshot` material tidak disentuh.
 *
 * Rp/jam komponen = daya_watt / 1000 * faktor_beban_persen / 100 * tarif_kWh
 * Rp/unit komponen = Rp/jam * jam_per_unit_komponen
 * Rp baris komponen = Rp/unit * qty
 */
class BiayaMesinHpp
{
    public static function kwhPerJam(float $watt, float $faktorPersen = 100): float
    {
        $watt = max(0, $watt);
        $faktor = max(0, min(100, $faktorPersen));

        return $watt / 1000 * $faktor / 100;
    }

    public static function rpPerJam(float $watt, float $faktorPersen, float $tarifKwh): float
    {
        return round(self::kwhPerJam($watt, $faktorPersen) * max(0, $tarifKwh), 2);
    }

    /**
     * Tarif yang benar-benar dipakai sebuah divisi (mesin):
     * tarif divisi bila sudah diisi (> 0), kalau belum ikut tarif default.
     * 0 = belum diisi, bukan tarif gratis.
     */
    public static function tarifEfektif(?object $mesin, float $tarifDefault): float
    {
        $tarifDivisi = (float) ($mesin->tarif_listrik_per_kwh ?? 0);

        return $tarifDivisi > 0 ? $tarifDivisi : max(0, $tarifDefault);
    }

    public static function rpPerUnit(float $watt, float $faktorPersen, float $tarifKwh, float $jamPerUnit): float
    {
        return round(self::rpPerJam($watt, $faktorPersen, $tarifKwh) * max(0, $jamPerUnit), 2);
    }

    /**
     * @return array{hpp_printing: float, hpp_curring: float, hpp_tambahan: float, printing_rp_per_jam: float, curring_rp_per_jam: float, printing_jam_per_unit: float, curring_jam_per_unit: float, printing_kwh_per_jam: float, curring_kwh_per_jam: float, tarif_kwh: float}
     */
    public static function hitungItem(?object $produk, ?object $mesin, float $qtyOrder, float $tarifKwh): array
    {
        $qtyOrder = max(0, $qtyOrder);
        $tarifKwh = max(0, $tarifKwh);
        $printingJamPerUnit = max(0, (float) ($produk->printing_jam_per_unit ?? 0));
        $curringJamPerUnit = max(0, (float) ($produk->curring_jam_per_unit ?? 0));

        $printingWatt = max(0, (float) ($mesin->printing_daya_watt ?? 0));
        $curringWatt = max(0, (float) ($mesin->curring_daya_watt ?? 0));
        $printingFaktor = max(0, min(100, (float) ($mesin->printing_faktor_beban_persen ?? 100)));
        $curringFaktor = max(0, min(100, (float) ($mesin->curring_faktor_beban_persen ?? 100)));

        $printingRpPerJam = self::rpPerJam($printingWatt, $printingFaktor, $tarifKwh);
        $curringRpPerJam = self::rpPerJam($curringWatt, $curringFaktor, $tarifKwh);

        // `*_jam_per_unit` = jam per sold unit; qty_order = jumlah sold unit.
        $hppPrinting = round($printingRpPerJam * $printingJamPerUnit * $qtyOrder, 2);
        $hppCurring = round($curringRpPerJam * $curringJamPerUnit * $qtyOrder, 2);

        return [
            'hpp_printing' => $hppPrinting,
            'hpp_curring' => $hppCurring,
            'hpp_tambahan' => round($hppPrinting + $hppCurring, 2),
            'printing_rp_per_jam' => $printingRpPerJam,
            'curring_rp_per_jam' => $curringRpPerJam,
            'printing_jam_per_unit' => $printingJamPerUnit,
            'curring_jam_per_unit' => $curringJamPerUnit,
            'printing_kwh_per_jam' => round(self::kwhPerJam($printingWatt, $printingFaktor), 4),
            'curring_kwh_per_jam' => round(self::kwhPerJam($curringWatt, $curringFaktor), 4),
            'tarif_kwh' => round($tarifKwh, 2),
        ];
    }
}
