<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi daya mesin dari riset publik 8 Des 2026
 * (`docs/reviews/DAYA_MESIN_CETAK_SURVEY_20261208.md` di repo erpV3).
 *
 * Angka di sini adalah **hasil riset web publik**, BUKAN nameplate fisik
 * dan BUKAN hasil meter kWh. Dipakai sebagai titik awal supaya kolom daya
 * tidak kosong; operator tetap wajib memverifikasi nameplate + meter.
 *
 * Mesin cetak mengikuti survei DAYA_MESIN_CETAK_SURVEY_20261208. Roland G540
 * (cutter 140 W) dan laminasi roll A3 (800 W) adalah estimasi riset umum
 * kelas perangkat tersebut, bukan dari survei mesin cetak, dan hanya mengisi
 * kolom daya umum (bukan printing/curring).
 *
 * ATURAN UTAMA: referensi ini **hanya mengisi daya mesin yang SUDAH ADA**.
 * Tidak pernah membuat aset mesin baru, karena daftar mesin pemilik sudah
 * final dan nama pabrikan sering berbeda dari nama internal (mis. mesin
 * "CENTURY STAR" adalah Century Star CSPMINI1200, "FLORA OUTDOOR" adalah
 * Flora 512i). Menambah baris baru hanya akan menghasilkan duplikat.
 *
 * Sifat pemasangan:
 * - cocok-saja: tanpa `insert`, aman dijalankan berulang;
 * - tidak menimpa daya non-zero yang sudah diisi operator;
 * - hanya mengisi kolom yang masih 0/kosong;
 * - curring hanya untuk Rhinotec/Rhino DTF, dan hanya bila varian
 *   (H2/H4/H5) terbaca dari nama mesin.
 */
class ReferensiDayaMesin
{
    public const SUMBER = 'Riset publik DAYA_MESIN_CETAK_SURVEY_20261208; wajib verifikasi nameplate + meter kWh.';

    /**
     * Daftar referensi daya. `nama` hanya label laporan; `token` dipakai
     * untuk mencocokkan nama mesin yang sudah ada (toleran typo/penulisan
     * berbeda: ESPON, FLORA OUTDOOR, CENTURY STAR, dsb.).
     *
     * @return array<int, array{nama: string, token: array<int, string>, daya_watt: int, printing_daya_watt: int, curring_daya_watt: int}>
     */
    public static function daftar(): array
    {
        return [
            [
                // Nama internal pemilik: "RHINO DTF" (bukan RHINOTEC DTF60).
                'nama' => 'RHINOTEC DTF60 (RHINO DTF)',
                'token' => ['RHINOTEC', 'RHINO DTF', 'DTF60', 'DTF 60', 'RHINO'],
                'daya_watt' => 1000,
                'printing_daya_watt' => 1000,
                'curring_daya_watt' => 3200,
            ],
            [
                // CSPMINI1200 adalah Century Star; jangan tambah baris baru.
                'nama' => 'CENTURY STAR (CSPMINI1200)',
                'token' => ['CENTURY STAR', 'CSPMINI1200', 'CSP MINI1200', 'CENTURY'],
                'daya_watt' => 2000,
                'printing_daya_watt' => 2000,
                'curring_daya_watt' => 0,
            ],
            [
                'nama' => 'EPSON F7270',
                'token' => ['F7270', '7270'],
                'daya_watt' => 460,
                'printing_daya_watt' => 460,
                'curring_daya_watt' => 0,
            ],
            [
                'nama' => 'EPSON S80670',
                'token' => ['S80670', '80670'],
                'daya_watt' => 745,
                'printing_daya_watt' => 745,
                'curring_daya_watt' => 0,
            ],
            [
                // Nama internal pemilik: "FLORA OUTDOOR" = Flora 512i.
                'nama' => 'FLORA OUTDOOR 512I',
                'token' => ['FLORA OUTDOOR', 'FLORA', '512I', '512 I'],
                'daya_watt' => 3000,
                'printing_daya_watt' => 3000,
                'curring_daya_watt' => 0,
            ],
            [
                // Cutter plotter 54 inci. Bukan mesin cetak; hanya daya umum.
                'nama' => 'ROLAND G540',
                'token' => ['G540', 'GX540', 'GX 540', 'ROLAND'],
                'daya_watt' => 140,
                'printing_daya_watt' => 0,
                'curring_daya_watt' => 0,
            ],
            [
                // Laminator roll A3 kecil. Daya nameplate kelas meja
                // 600-1000 W; 800 W titik tengah konservatif.
                'nama' => 'LAMINASI ROLL A3',
                'token' => ['LAMINASI', 'LAMINATOR', 'ROLL A3'],
                'daya_watt' => 800,
                'printing_daya_watt' => 0,
                'curring_daya_watt' => 0,
            ],
            [
                // Press roll bukan mesin cetak dan bukan curring DTF. Daya
                // disimpan di kolom daya umum supaya riset tetap tercatat
                // tanpa memaksa angka 21 kW masuk ke "printing".
                'nama' => 'PENGDA PD1737C PRESS ROLL',
                'token' => ['PENGDA', '1737C', 'PD 1737', 'PD1737'],
                'daya_watt' => 21000,
                'printing_daya_watt' => 0,
                'curring_daya_watt' => 0,
            ],
        ];
    }

    /**
     * Lengkapi daya mesin yang SUDAH ADA. Tidak pernah menambah mesin.
     *
     * @return array{dilengkapi: array<int, string>, dilewati: array<int, string>, tidak_cocok: array<int, string>, catatan: array<int, string>}
     */
    public static function pasang(): array
    {
        $hasil = ['dilengkapi' => [], 'dilewati' => [], 'tidak_cocok' => [], 'catatan' => []];

        if (! Schema::hasTable('mesin')) {
            $hasil['catatan'][] = 'Tabel mesin tidak ada.';

            return $hasil;
        }

        $punyaDayaUmum = Schema::hasColumn('mesin', 'daya_watt');
        $punyaPrinting = Schema::hasColumn('mesin', 'printing_daya_watt');
        $punyaCurring = Schema::hasColumn('mesin', 'curring_daya_watt');

        if (! $punyaDayaUmum && ! $punyaPrinting) {
            $hasil['catatan'][] = 'Kolom daya mesin belum ada; migrasi daya belum dijalankan.';

            return $hasil;
        }

        $semua = DB::table('mesin')->orderBy('id_mesin')->get();

        foreach (self::daftar() as $ref) {
            $cocok = [];
            foreach ($semua as $mesin) {
                if (self::cocok((string) $mesin->nama_mesin, $ref['token'])) {
                    $cocok[] = $mesin;
                }
            }

            if ($cocok === []) {
                $hasil['tidak_cocok'][] = $ref['nama'];

                continue;
            }

            if (count($cocok) > 1) {
                $hasil['catatan'][] = sprintf(
                    '%s cocok dengan %d baris mesin (%s). Hanya baris pertama yang diisi; periksa duplikat di Master Mesin.',
                    $ref['nama'],
                    count($cocok),
                    implode(', ', array_map(fn ($m) => (string) $m->nama_mesin, $cocok))
                );
            }

            $mesin = $cocok[0];
            $perubahan = [];

            if ($punyaDayaUmum && (int) ($mesin->daya_watt ?? 0) === 0 && $ref['daya_watt'] > 0) {
                $perubahan['daya_watt'] = $ref['daya_watt'];
            }
            if ($punyaPrinting && (int) ($mesin->printing_daya_watt ?? 0) === 0 && $ref['printing_daya_watt'] > 0) {
                $perubahan['printing_daya_watt'] = $ref['printing_daya_watt'];
            }
            if ($punyaCurring && (int) ($mesin->curring_daya_watt ?? 0) === 0) {
                $curring = self::curringUntukNama((string) $mesin->nama_mesin, $ref['curring_daya_watt']);
                if ($curring > 0 && self::adalahDtf((string) $mesin->nama_mesin, (string) ($mesin->tipe_mesin ?? ''))) {
                    $perubahan['curring_daya_watt'] = $curring;
                }
            }

            if ($perubahan === []) {
                $hasil['dilewati'][] = (string) $mesin->nama_mesin;

                continue;
            }

            if (Schema::hasColumn('mesin', 'updated_at')) {
                $perubahan['updated_at'] = now();
            }
            DB::table('mesin')->where('id_mesin', $mesin->id_mesin)->update($perubahan);
            $hasil['dilengkapi'][] = (string) $mesin->nama_mesin;
        }

        return $hasil;
    }

    /** Curring hanya DTF; varian menentukan watt, tanpa varian jangan menebak. */
    public static function curringUntukNama(string $nama, int $default): int
    {
        $n = self::normal($nama);

        if (preg_match('/(^| )H2( |$)/', $n)) {
            return 3200;
        }
        if (preg_match('/(^| )H4( |$)/', $n)) {
            return 4500;
        }
        if (preg_match('/(^| )H5( |$)/', $n)) {
            return 6500;
        }

        // Varian tidak terbaca: jangan menebak watt curring.
        return 0;
    }

    public static function adalahDtf(string $nama, string $tipe = ''): bool
    {
        $teks = self::normal($nama . ' ' . $tipe);

        return str_contains($teks, 'DTF') || str_contains($teks, 'RHINOTEC') || str_contains($teks, 'RHINO');
    }

    private static function cocok(string $nama, array $token): bool
    {
        $n = ' ' . self::normal($nama) . ' ';

        foreach ($token as $t) {
            $t = self::normal($t);
            // Prefiks kata: "PD1737" harus cocok dengan "PD1737C".
            if ($t !== '' && str_contains($n, ' ' . $t)) {
                return true;
            }
        }

        return false;
    }

    private static function normal(string $teks): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($teks)));
    }
}
