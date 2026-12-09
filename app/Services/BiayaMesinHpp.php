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
    /**
     * Tarif listrik riset yang dipakai bila pengaturan masih 0/kosong.
     * Sumber: Permen ESDM No. 7 Tahun 2024 Lampiran III/IV. Bukan tarif
     * produksi yang diverifikasi dari rekening PLN.
     */
    public const TARIF_BAWAAN = 1444.70;

    public const SUMBER_TARIF = 'PLN B-2/TR Rp 1.444,70/kWh (Permen ESDM 7/2024). Sesuaikan dengan golongan pada rekening PLN.';

    /**
     * Referensi tarif PLN dari riset 8 Des 2026
     * (`docs/reviews/LISTRIK_MESIN_HPP_20261208.md` di repo erpV3).
     *
     * @var array<int, array{golongan: string, tarif: float, catatan: string}>
     */
    public const TARIF_RISET = [
        ['golongan' => 'B-1/TR 1.300 VA', 'tarif' => 966.00, 'catatan' => 'Rumah tangga kecil'],
        ['golongan' => 'B-1/TR 2.200–5.500 VA', 'tarif' => 1100.00, 'catatan' => 'Rumah tangga menengah'],
        ['golongan' => 'B-2/TR 6.600 VA–200 kVA', 'tarif' => 1444.70, 'catatan' => 'Bisnis kecil/menengah'],
        ['golongan' => 'B-3/TM & I-3/TM (LWBP)', 'tarif' => 1035.78, 'catatan' => 'Bisnis/industri TM'],
    ];

    /**
     * Tarif default yang benar-benar dipakai: nilai pengaturan bila sudah
     * diisi (> 0), kalau masih 0 pakai tarif riset B-2/TR supaya kWh tidak
     * diam-diam menjadi Rp 0.
     */
    public static function tarifDefaultEfektif(float $tarifTersimpan): float
    {
        return $tarifTersimpan > 0 ? $tarifTersimpan : self::TARIF_BAWAAN;
    }

    /**
     * Curring hanya dimiliki Rhinotec DTF / Rhino DTF. Mesin lain tidak
     * boleh punya komponen curring walau kolom `curring_*` terisi, supaya
     * HPP tidak dobel dan halaman tarif tidak menampilkan kolom yang
     * tidak relevan.
     */
    public static function adalahDtf(?object $mesin): bool
    {
        if ($mesin === null) {
            return false;
        }

        $teks = strtoupper(trim((string) ($mesin->nama_mesin ?? '') . ' ' . (string) ($mesin->tipe_mesin ?? '')));

        return str_contains($teks, 'DTF') || str_contains($teks, 'RHINOTEC') || str_contains($teks, 'RHINO');
    }

    /**
     * Daya printing efektif: kolom printing menang bila diisi, kalau 0
     * pakai daya umum mesin (`daya_watt`). Tidak pernah dijumlahkan.
     */
    public static function dayaPrintingEfektif(?object $mesin): float
    {
        $printing = (float) ($mesin->printing_daya_watt ?? 0);

        return $printing > 0 ? $printing : max(0, (float) ($mesin->daya_watt ?? 0));
    }

    public static function faktorPrintingEfektif(?object $mesin): float
    {
        $printing = (float) ($mesin->printing_daya_watt ?? 0);
        $faktor = $printing > 0
            ? (float) ($mesin->printing_faktor_beban_persen ?? 100)
            : (float) ($mesin->faktor_beban_persen ?? 100);

        return max(0, min(100, $faktor));
    }

    /** Daya curring efektif; 0 untuk mesin non-DTF. */
    public static function dayaCurringEfektif(?object $mesin): float
    {
        return self::adalahDtf($mesin) ? max(0, (float) ($mesin->curring_daya_watt ?? 0)) : 0.0;
    }

    public static function faktorCurringEfektif(?object $mesin): float
    {
        return self::adalahDtf($mesin)
            ? max(0, min(100, (float) ($mesin->curring_faktor_beban_persen ?? 100)))
            : 0.0;
    }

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

        return $tarifDivisi > 0 ? $tarifDivisi : self::tarifDefaultEfektif($tarifDefault);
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

        $printingWatt = self::dayaPrintingEfektif($mesin);
        $curringWatt = self::dayaCurringEfektif($mesin);
        $printingFaktor = self::faktorPrintingEfektif($mesin);
        $curringFaktor = self::faktorCurringEfektif($mesin);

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
