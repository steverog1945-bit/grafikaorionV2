<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Log Aplikasi (baca-saja).
 *
 * Menampilkan ekor berkas log Laravel dari storage/logs supaya error 500
 * bisa didiagnosis tanpa membuka server. Tidak ada tulis/hapus/unduh:
 * satu-satunya operasi adalah membaca potongan terakhir berkas.
 *
 * Keamanan:
 * - nama berkas di-whitelist ketat (laravel.log / laravel-YYYY-MM-DD.log),
 *   jadi tidak ada path traversal;
 * - hanya 2 MB terakhir yang dibaca, tidak pernah memuat log 50 MB;
 * - isi dirender lewat Blade (di-escape), bukan HTML mentah;
 * - akses dibatasi menu 60 (Audit/Owner); Administrator selalu lolos.
 */
class LogAplikasiController extends Controller
{
    private const MAKS_BACA_BYTE = 2_000_000;

    private const MAKS_BARIS = 1000;

    private const TINGKAT = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING', 'NOTICE', 'INFO', 'DEBUG'];

    public function index(Request $request)
    {
        $berkasTersedia = $this->daftarBerkas();
        $berkas = (string) $request->query('berkas', '');
        if ($berkas === '' || ! array_key_exists($berkas, $berkasTersedia)) {
            $berkas = array_key_first($berkasTersedia) ?? '';
        }

        $tingkat = strtoupper(trim((string) $request->query('tingkat', '')));
        if (! in_array($tingkat, self::TINGKAT, true)) {
            $tingkat = '';
        }

        $cari = mb_substr(trim((string) $request->query('cari', '')), 0, 100);

        $batas = (int) $request->query('baris', 200);
        $batas = max(50, min(self::MAKS_BARIS, $batas));

        $baris = $berkas !== '' ? $this->bacaEkor($berkas, $batas, $tingkat, $cari) : [];
        $ringkasan = $this->ringkasan($baris);

        return view('log-aplikasi.index', [
            'berkasTersedia' => $berkasTersedia,
            'berkas' => $berkas,
            'tingkat' => $tingkat,
            'cari' => $cari,
            'batas' => $batas,
            'baris' => $baris,
            'ringkasan' => $ringkasan,
            'maksBaris' => self::MAKS_BARIS,
        ]);
    }

    /**
     * @return array<string, array{nama: string, ukuran: int, diubah: int}>
     */
    private function daftarBerkas(): array
    {
        $dir = storage_path('logs');
        if (! is_dir($dir)) {
            return [];
        }

        $hasil = [];
        foreach (scandir($dir) ?: [] as $nama) {
            if (! preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/', $nama)) {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $nama;
            if (! is_file($path)) {
                continue;
            }
            $hasil[$nama] = [
                'nama' => $nama,
                'ukuran' => (int) @filesize($path),
                'diubah' => (int) @filemtime($path),
            ];
        }

        uasort($hasil, fn ($a, $b) => $b['diubah'] <=> $a['diubah']);

        return $hasil;
    }

    /**
     * @return array<int, array{nomor: int, teks: string, tingkat: string}>
     */
    private function bacaEkor(string $nama, int $batas, string $tingkat, string $cari): array
    {
        if (! preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/', $nama)) {
            return [];
        }

        $path = storage_path('logs' . DIRECTORY_SEPARATOR . $nama);
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $ukuran = (int) @filesize($path);
        $mulai = max(0, $ukuran - self::MAKS_BACA_BYTE);

        $isi = '';
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return [];
        }
        if ($mulai > 0) {
            fseek($fh, $mulai);
        }
        $isi = (string) stream_get_contents($fh);
        fclose($fh);

        // Potongan bisa dimulai di tengah baris; buang baris pertama.
        if ($mulai > 0 && ($pos = strpos($isi, "\n")) !== false) {
            $isi = substr($isi, $pos + 1);
        }

        $mentah = preg_split("/\r\n|\n|\r/", $isi) ?: [];

        $hasil = [];
        $cariLower = $cari !== '' ? mb_strtolower($cari) : '';
        $adaFilter = $tingkat !== '' || $cariLower !== '';
        $lanjutanAktif = false;

        foreach ($mentah as $i => $teks) {
            $teks = rtrim($teks);
            if ($teks === '') {
                $lanjutanAktif = false;

                continue;
            }

            $level = $this->deteksiTingkat($teks);
            $baru = $level !== '';

            if ($baru) {
                if ($tingkat !== '' && $level !== $tingkat) {
                    $lanjutanAktif = false;

                    continue;
                }
                if ($cariLower !== '' && ! str_contains(mb_strtolower($teks), $cariLower)) {
                    $lanjutanAktif = false;

                    continue;
                }
                // Baris utama cocok; baris lanjutan stack trace di bawahnya
                // ikut selama masih satu entri.
                $lanjutanAktif = $adaFilter;
            } elseif ($adaFilter && ! $lanjutanAktif) {
                // Filter aktif tetapi entri utama tidak cocok: lewati stack
                // trace-nya. Tanpa filter, stack trace selalu ikut.
                continue;
            }

            $hasil[] = [
                'nomor' => $i + 1,
                'teks' => $teks,
                'tingkat' => $level,
            ];
        }

        // Ambil $batas baris terakhir supaya yang terbaru selalu terlihat.
        if (count($hasil) > $batas) {
            $hasil = array_slice($hasil, -$batas);
        }

        return $hasil;
    }

    private function deteksiTingkat(string $teks): string
    {
        if (preg_match('/\.(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG):/', $teks, $m)) {
            return strtoupper($m[1]);
        }

        return '';
    }

    /**
     * @param  array<int, array{tingkat: string}>  $baris
     * @return array<string, int>
     */
    private function ringkasan(array $baris): array
    {
        $hasil = array_fill_keys(self::TINGKAT, 0);
        foreach ($baris as $b) {
            if ($b['tingkat'] !== '' && isset($hasil[$b['tingkat']])) {
                $hasil[$b['tingkat']]++;
            }
        }

        return $hasil;
    }
}
