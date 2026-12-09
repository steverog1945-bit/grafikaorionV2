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
 * Sifat pemasangan:
 * - idempoten: dijalankan berulang tidak menambah duplikat;
 * - tidak menimpa daya non-zero yang sudah diisi operator;
 * - hanya mengisi kolom yang masih 0/kosong;
 * - curring hanya untuk Rhinotec/Rhino DTF, dan hanya bila varian
 *   (H2/H4/H5) terbaca dari nama mesin.
 */
class ReferensiDayaMesin
{
    public const SUMBER = 'Riset publik DAYA_MESIN_CETAK_SURVEY_20261208; wajib verifikasi nameplate + meter kWh.';

    /**
     * @return array<int, array{nama: string, token: array<int, string>, tipe: string, tampil_divisi: int, daya_watt: int, printing_daya_watt: int, curring_daya_watt: int}>
     */
    public static function daftar(): array
    {
        return [
            [
                'nama' => 'RHINOTEC DTF60 H2',
                'token' => ['RHINOTEC', 'RHINO DTF', 'DTF60', 'DTF 60'],
                'tipe' => 'DTF',
                'tampil_divisi' => 1,
                'daya_watt' => 1000,
                'printing_daya_watt' => 1000,
                'curring_daya_watt' => 3200,
            ],
            [
                'nama' => 'CSPMINI1200 DIRECT PRINT KAIN',
                'token' => ['CSPMINI1200', 'CSP MINI1200'],
                'tipe' => 'Direct Print',
                'tampil_divisi' => 1,
                'daya_watt' => 2000,
                'printing_daya_watt' => 2000,
                'curring_daya_watt' => 0,
            ],
            [
                'nama' => 'EPSON F7270',
                'token' => ['F7270'],
                'tipe' => 'Sublime',
                'tampil_divisi' => 1,
                'daya_watt' => 460,
                'printing_daya_watt' => 460,
                'curring_daya_watt' => 0,
            ],
            [
                'nama' => 'EPSON S80670',
                'token' => ['S80670'],
                'tipe' => 'Eco-Solvent',
                'tampil_divisi' => 1,
                'daya_watt' => 745,
                'printing_daya_watt' => 745,
                'curring_daya_watt' => 0,
            ],
            [
                'nama' => 'FLORA 512I',
                'token' => ['512I'],
                'tipe' => 'Outdoor',
                'tampil_divisi' => 1,
                'daya_watt' => 3000,
                'printing_daya_watt' => 3000,
                'curring_daya_watt' => 0,
            ],
            [
                // Cutter plotter 54 inci. Bukan mesin cetak; daya kecil dan
                // hanya dipakai sebagai daya umum (tampil_divisi = 0).
                'nama' => 'ROLAND G540',
                'token' => ['G540', 'GX540', 'GX 540'],
                'tipe' => 'Cutter Plotter',
                'tampil_divisi' => 0,
                'daya_watt' => 140,
                'printing_daya_watt' => 0,
                'curring_daya_watt' => 0,
            ],
            [
                // Laminator roll A3 kecil. Daya nameplate kelas meja
                // 600-1000 W; 800 W titik tengah konservatif.
                'nama' => 'LAMINASI ROLL A3',
                'token' => ['LAMINASI', 'LAMINATOR', 'ROLL A3'],
                'tipe' => 'Laminating',
                'tampil_divisi' => 0,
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
                'tipe' => 'Press Roll',
                'tampil_divisi' => 0,
                'daya_watt' => 21000,
                'printing_daya_watt' => 0,
                'curring_daya_watt' => 0,
            ],
        ];
    }

    /**
     * Pasang referensi ke tabel mesin.
     *
     * @return array{ditambah: array<int, string>, dilengkapi: array<int, string>, dilewati: array<int, string>, catatan: array<int, string>}
     */
    public static function pasang(): array
    {
        $hasil = ['ditambah' => [], 'dilengkapi' => [], 'dilewati' => [], 'catatan' => []];

        if (! Schema::hasTable('mesin')) {
            $hasil['catatan'][] = 'Tabel mesin tidak ada.';

            return $hasil;
        }

        $punyaDayaUmum = Schema::hasColumn('mesin', 'daya_watt');
        $punyaFaktorUmum = Schema::hasColumn('mesin', 'faktor_beban_persen');
        $punyaPrinting = Schema::hasColumn('mesin', 'printing_daya_watt');
        $punyaCurring = Schema::hasColumn('mesin', 'curring_daya_watt');
        $punyaTarifDivisi = Schema::hasColumn('mesin', 'tarif_listrik_per_kwh');

        if (! $punyaDayaUmum && ! $punyaPrinting) {
            $hasil['catatan'][] = 'Kolom daya mesin belum ada; migrasi daya belum dijalankan.';

            return $hasil;
        }

        $semua = DB::table('mesin')->get();

        foreach (self::daftar() as $ref) {
            $cocok = null;
            foreach ($semua as $mesin) {
                if (self::cocok((string) $mesin->nama_mesin, $ref['token'])) {
                    $cocok = $mesin;
                    break;
                }
            }

            if ($cocok === null) {
                $baris = [
                    'nama_mesin' => $ref['nama'],
                    'tipe_mesin' => $ref['tipe'],
                    'tampil_divisi' => $ref['tampil_divisi'],
                ];
                if ($punyaDayaUmum) {
                    $baris['daya_watt'] = $ref['daya_watt'];
                }
                if ($punyaFaktorUmum) {
                    $baris['faktor_beban_persen'] = 100;
                }
                if ($punyaPrinting) {
                    $baris['printing_daya_watt'] = $ref['printing_daya_watt'];
                    $baris['printing_faktor_beban_persen'] = 100;
                }
                if ($punyaCurring) {
                    $baris['curring_daya_watt'] = self::curringUntukNama($ref['nama'], $ref['curring_daya_watt']);
                    $baris['curring_faktor_beban_persen'] = 100;
                }
                if ($punyaTarifDivisi) {
                    $baris['tarif_listrik_per_kwh'] = 0;
                }
                if (Schema::hasColumn('mesin', 'created_at')) {
                    $baris['created_at'] = now();
                }
                if (Schema::hasColumn('mesin', 'updated_at')) {
                    $baris['updated_at'] = now();
                }

                $id = DB::table('mesin')->insertGetId($baris);
                $semua[] = DB::table('mesin')->where('id_mesin', $id)->first();
                $hasil['ditambah'][] = $ref['nama'];

                continue;
            }

            $perubahan = [];
            if ($punyaDayaUmum && (int) ($cocok->daya_watt ?? 0) === 0 && $ref['daya_watt'] > 0) {
                $perubahan['daya_watt'] = $ref['daya_watt'];
            }
            if ($punyaPrinting && (int) ($cocok->printing_daya_watt ?? 0) === 0 && $ref['printing_daya_watt'] > 0) {
                $perubahan['printing_daya_watt'] = $ref['printing_daya_watt'];
            }
            if ($punyaCurring && (int) ($cocok->curring_daya_watt ?? 0) === 0) {
                $curring = self::curringUntukNama((string) $cocok->nama_mesin, $ref['curring_daya_watt']);
                if ($curring > 0 && self::adalahDtf((string) $cocok->nama_mesin, (string) ($cocok->tipe_mesin ?? ''))) {
                    $perubahan['curring_daya_watt'] = $curring;
                }
            }

            if ($perubahan === []) {
                $hasil['dilewati'][] = (string) $cocok->nama_mesin;

                continue;
            }

            if (Schema::hasColumn('mesin', 'updated_at')) {
                $perubahan['updated_at'] = now();
            }
            DB::table('mesin')->where('id_mesin', $cocok->id_mesin)->update($perubahan);
            $hasil['dilengkapi'][] = (string) $cocok->nama_mesin;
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
