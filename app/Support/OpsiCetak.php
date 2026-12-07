<?php

namespace App\Support;

/**
 * Pilihan kertas untuk dokumen cetak (SPK Jersey).
 *
 * Nilai datang dari query string (?kertas=a5&orientasi=portrait&margin=sempit&skala=90)
 * supaya pengaturan bisa di-bookmark, dibagikan, dan bertahan saat halaman
 * dimuat ulang. Semua nilai divalidasi di sini - nilai asing jatuh ke default,
 * bukan diteruskan mentah ke CSS.
 */
class OpsiCetak
{
    /** Kode kertas => ukuran yang ditulis ke aturan @page. */
    public const KERTAS = [
        'a4' => ['label' => 'A4', 'css' => 'A4'],
        'a5' => ['label' => 'A5', 'css' => 'A5'],
        'f4' => ['label' => 'F4 / Folio', 'css' => '215mm 330mm'],
        'letter' => ['label' => 'Letter', 'css' => 'Letter'],
    ];

    /** Kode margin => tebal margin halaman. */
    public const MARGIN = [
        'sempit' => '6mm',
        'normal' => '10mm',
        'lebar' => '16mm',
    ];

    public const SKALA_MIN = 70;

    public const SKALA_MAKS = 100;

    /** Kode kertas yang sah; nilai lain menjadi 'a4'. */
    public static function kodeKertas(?string $kode): string
    {
        $kode = strtolower(trim((string) $kode));

        return array_key_exists($kode, self::KERTAS) ? $kode : 'a4';
    }

    /** Ukuran CSS untuk aturan @page. */
    public static function ukuranKertas(string $kode): string
    {
        return self::KERTAS[self::kodeKertas($kode)]['css'];
    }

    public static function orientasi(?string $nilai): string
    {
        return strtolower(trim((string) $nilai)) === 'landscape' ? 'landscape' : 'portrait';
    }

    /** Kode margin yang sah; nilai lain menjadi 'normal'. */
    public static function marginKode(?string $kode): string
    {
        $kode = strtolower(trim((string) $kode));

        return array_key_exists($kode, self::MARGIN) ? $kode : 'normal';
    }

    public static function margin(?string $kode): string
    {
        $kode = trim((string) $kode);

        // Sudah berupa nilai CSS (mis. "12mm") - dipakai apa adanya. Ini
        // menjaga pemanggil lama yang mengirim nilai, bukan kode. Nol ditolak:
        // margin 0 membuat isi menempel ke tepi kertas yang tidak bisa dicetak.
        if (preg_match('/^(\d+(?:\.\d+)?)(mm|cm|in|pt)$/i', $kode, $m) && (float) $m[1] > 0) {
            return $kode;
        }

        return self::MARGIN[self::marginKode($kode)];
    }

    /** "Hemat tinta": kepala dokumen dicetak putih, bukan blok gelap penuh. */
    public static function hemat(?string $nilai): bool
    {
        return in_array(strtolower(trim((string) $nilai)), ['1', 'true', 'ya', 'on'], true);
    }

    /** Skala teks 70-100%. Nilai di luar rentang dijepit, bukan ditolak. */
    public static function skala(?string $nilai): int
    {
        $angka = (int) $nilai;
        if ($angka === 0) {
            return 100;
        }

        return max(self::SKALA_MIN, min(self::SKALA_MAKS, $angka));
    }

    /** Aturan @page lengkap, siap ditulis ke dalam <style>. */
    public static function aturanHalaman(string $kertas, string $orientasi, string $margin): string
    {
        $ukuran = self::ukuranKertas($kertas);
        $arah = self::orientasi($orientasi);

        // Kertas berukuran khusus (F4: "215mm 330mm") tidak menerima kata
        // kunci portrait/landscape di belakangnya - dimensinya ditukar
        // sendiri saat landscape.
        if (str_contains($ukuran, ' ')) {
            [$lebar, $tinggi] = explode(' ', $ukuran, 2);

            return sprintf(
                '@page { size: %s; margin: %s; }',
                $arah === 'landscape' ? "{$tinggi} {$lebar}" : "{$lebar} {$tinggi}",
                self::margin($margin)
            );
        }

        return sprintf(
            '@page { size: %s %s; margin: %s; }',
            $ukuran,
            $arah,
            self::margin($margin)
        );
    }
}
