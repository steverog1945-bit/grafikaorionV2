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
 *
 * Deteksi error:
 * - entri berpenanda `[waktu] env.LEVEL:` dikelompokkan beserta stack trace;
 * - baris tanpa penanda level yang mengandung pola error (PHP fatal,
 *   SQLSTATE, exception, timeout, memory, dsb.) tetap ditampilkan sebagai
 *   "ERROR (tersembunyi)" supaya tidak lolos dari pemeriksaan;
 * - konteks JSON `{"exception":"..."}` diurai untuk menampilkan kelas,
 *   berkas, dan baris yang paling relevan.
 */
class LogAplikasiController extends Controller
{
    private const MAKS_BACA_BYTE = 2_000_000;

    private const MAKS_ENTRI = 500;

    private const TINGKAT = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING', 'NOTICE', 'INFO', 'DEBUG'];

    private const TINGKAT_MASALAH = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING'];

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
        $hanyaMasalah = $request->boolean('hanya_masalah');

        $batas = (int) $request->query('baris', 200);
        $batas = max(50, min(self::MAKS_ENTRI, $batas));

        [$entri, $totalTersaring] = $berkas !== ''
            ? $this->bacaEkor($berkas, $batas, $tingkat, $cari, $hanyaMasalah)
            : [[], 0];

        $ringkasan = $this->ringkasan($entri);

        return view('log-aplikasi.index', [
            'berkasTersedia' => $berkasTersedia,
            'berkas' => $berkas,
            'tingkat' => $tingkat,
            'cari' => $cari,
            'hanyaMasalah' => $hanyaMasalah,
            'batas' => $batas,
            'entri' => $entri,
            'totalTersaring' => $totalTersaring,
            'ringkasan' => $ringkasan,
            'maksEntri' => self::MAKS_ENTRI,
            'tingkatMasalah' => self::TINGKAT_MASALAH,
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
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function bacaEkor(string $nama, int $batas, string $tingkat, string $cari, bool $hanyaMasalah): array
    {
        if (! preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/', $nama)) {
            return [[], 0];
        }

        $path = storage_path('logs' . DIRECTORY_SEPARATOR . $nama);
        if (! is_file($path) || ! is_readable($path)) {
            return [[], 0];
        }

        $ukuran = (int) @filesize($path);
        $mulai = max(0, $ukuran - self::MAKS_BACA_BYTE);

        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return [[], 0];
        }
        if ($mulai > 0) {
            fseek($fh, $mulai);
        }
        $isi = (string) stream_get_contents($fh);
        fclose($fh);

        $mentah = preg_split("/\r\n|\n|\r/", $isi) ?: [];

        // Potongan bisa dimulai di tengah entri. Kalau mulai dari tengah
        // berkas, buang baris sampai penanda entri pertama yang utuh.
        if ($mulai > 0) {
            $awal = null;
            foreach ($mentah as $i => $baris) {
                if ($this->uraiHeader($baris) !== null) {
                    $awal = $i;
                    break;
                }
            }
            if ($awal !== null) {
                $mentah = array_slice($mentah, $awal);
            }
        }

        $semua = $this->kelompokkan($mentah);

        $cariLower = $cari !== '' ? mb_strtolower($cari) : '';
        $tersaring = [];
        foreach ($semua as $e) {
            if ($tingkat !== '' && $e['tingkat'] !== $tingkat) {
                continue;
            }
            if ($hanyaMasalah && ! in_array($e['tingkat'], self::TINGKAT_MASALAH, true) && ! $e['tersembunyi']) {
                continue;
            }
            if ($cariLower !== '' && ! str_contains(mb_strtolower($e['pesan'] . "\n" . $e['detail']), $cariLower)) {
                continue;
            }
            $tersaring[] = $e;
        }

        $totalTersaring = count($tersaring);
        if (count($tersaring) > $batas) {
            $tersaring = array_slice($tersaring, -$batas);
        }

        return [$tersaring, $totalTersaring];
    }

    /**
     * Kelompokkan baris menjadi entri log.
     *
     * @param  array<int, string>  $mentah
     * @return array<int, array<string, mixed>>
     */
    private function kelompokkan(array $mentah): array
    {
        $hasil = [];
        $aktif = null;

        foreach ($mentah as $i => $baris) {
            $baris = rtrim($baris);

            if ($baris === '') {
                // Baris kosong menutup entri aktif. Entri harus disimpan
                // dulu; kalau hanya di-null-kan, entri terakhir file
                // (yang selalu diikuti newline penutup) akan hilang.
                if ($aktif !== null) {
                    $hasil[] = $aktif;
                    $aktif = null;
                }

                continue;
            }

            $header = $this->uraiHeader($baris);

            if ($header !== null) {
                if ($aktif !== null) {
                    $hasil[] = $aktif;
                }

                [$waktu, $lingkungan, $tingkat, $sisa] = $header;
                [$pesan, $konteks] = $this->pisahKonteks($sisa);

                $aktif = [
                    'waktu' => $waktu,
                    'lingkungan' => $lingkungan,
                    'tingkat' => $tingkat,
                    'pesan' => $pesan,
                    'detail' => $baris,
                    'baris' => 1,
                    'nomor' => $i + 1,
                    'tersembunyi' => false,
                    'penanda' => '',
                    'exception' => $this->uraiException($konteks),
                ];

                continue;
            }

            if ($aktif !== null) {
                // Baris bermasalah yang jelas bukan lanjutan entri (bukan
                // stack trace / JSON konteks) harus dipisah menjadi entri
                // tersembunyi sendiri. Tanpa ini, "PHP Fatal error" yang
                // muncul tepat setelah entri lain akan tertelan sebagai
                // detail dan tidak pernah muncul di ringkasan.
                $penanda = $this->deteksiTersembunyi($baris);
                if ($penanda !== '' && ! $this->adalahLanjutan($baris)) {
                    $hasil[] = $aktif;
                    $aktif = null;
                    $hasil[] = [
                        'waktu' => '',
                        'lingkungan' => '',
                        'tingkat' => 'ERROR',
                        'pesan' => $baris,
                        'detail' => $baris,
                        'baris' => 1,
                        'nomor' => $i + 1,
                        'tersembunyi' => true,
                        'penanda' => $penanda,
                        'exception' => $this->uraiException($baris),
                    ];

                    continue;
                }

                $aktif['detail'] .= "\n" . $baris;
                $aktif['baris']++;
                if ($aktif['exception'] === null) {
                    $aktif['exception'] = $this->uraiException($baris);
                }

                continue;
            }

            // Baris tanpa penanda level: hanya ditampilkan bila mengandung
            // pola error, supaya error yang "tidak terdeteksi" tetap terlihat.
            $penanda = $this->deteksiTersembunyi($baris);
            if ($penanda === '') {
                continue;
            }

            $hasil[] = [
                'waktu' => '',
                'lingkungan' => '',
                'tingkat' => 'ERROR',
                'pesan' => $baris,
                'detail' => $baris,
                'baris' => 1,
                'nomor' => $i + 1,
                'tersembunyi' => true,
                'penanda' => $penanda,
                'exception' => $this->uraiException($baris),
            ];
        }

        if ($aktif !== null) {
            $hasil[] = $aktif;
        }

        return $hasil;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}|null
     */
    private function uraiHeader(string $baris): ?array
    {
        if (! preg_match(
            '/^\[([^\]]+)\]\s+([^.]+)\.(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG):\s?(.*)$/i',
            $baris,
            $m
        )) {
            return null;
        }

        return [trim($m[1]), trim($m[2]), strtoupper($m[3]), $m[4]];
    }

    /**
     * Pisahkan pesan dari konteks JSON Laravel (` {"exception": ... }`).
     *
     * @return array{0: string, 1: string}
     */
    private function pisahKonteks(string $sisa): array
    {
        $pos = strpos($sisa, ' {"');
        if ($pos === false) {
            return [$sisa, ''];
        }

        return [rtrim(substr($sisa, 0, $pos)), substr($sisa, $pos + 1)];
    }

    /**
     * Ambil kelas/berkas/baris dari konteks JSON atau teks exception.
     *
     * @return array{class: string|null, file: string|null, line: int|null}|null
     */
    private function uraiException(string $teks): ?array
    {
        if ($teks === '') {
            return null;
        }

        $data = json_decode($teks, true);
        if (is_array($data) && isset($data['exception']) && is_string($data['exception'])) {
            $teks = $data['exception'];
        }

        $kelas = null;
        if (preg_match('/(?:\[object\]\s*)?([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)(?:\(code:[^)]*\))?:/', $teks, $m)) {
            $kelas = basename(str_replace('\\', '/', $m[1]));
        }

        $berkas = null;
        $nomor = null;
        if (preg_match('/\bin\s+(\S+?):(\d+)/', $teks, $m)) {
            $berkas = $m[1];
            $nomor = (int) $m[2];
        } elseif (preg_match('/#0\s+(\S+?)\((\d+)\)/', $teks, $m)) {
            $berkas = $m[1];
            $nomor = (int) $m[2];
        }

        if ($kelas === null && $berkas === null) {
            return null;
        }

        return ['class' => $kelas, 'file' => $berkas, 'line' => $nomor];
    }

    /**
     * Apakah baris ini lanjutan entri aktif (stack trace / konteks JSON),
     * bukan awal error baru tanpa penanda level?
     */
    private function adalahLanjutan(string $baris): bool
    {
        if ($baris === '') {
            return false;
        }

        if (preg_match('/^\s/', $baris)) {
            return true;
        }

        foreach (['#', '[stacktrace]', '{"', 'Stack trace', 'thrown in', 'at ', '[previous exception]'] as $awalan) {
            if (str_starts_with($baris, $awalan)) {
                return true;
            }
        }

        return false;
    }

    private function deteksiTersembunyi(string $teks): string
    {
        $pola = [
            '/\bPHP (Fatal error|Parse error)\b/i' => 'PHP fatal',
            '/\bUncaught\b/i' => 'Uncaught',
            '/\bSQLSTATE\[[A-Z0-9]+\]/i' => 'SQLSTATE',
            '/\b(QueryException|PDOException|ErrorException|TypeError|ValueError|LogicException|RuntimeException)\b/' => 'Exception',
            '/\bMaximum execution time\b/i' => 'Timeout',
            '/\bAllowed memory size\b/i' => 'Memory',
            '/\b(out of memory|segmentation fault|connection refused|timed out|cURL error)\b/i' => 'Koneksi',
            '/\b(Undefined variable|Undefined index|Undefined array key|Undefined offset|Call to a member function|Class .* not found|Trying to access array offset)\b/i' => 'PHP error',
            '/\bFatal error\b/i' => 'Fatal',
        ];

        foreach ($pola as $regex => $label) {
            if (preg_match($regex, $teks)) {
                return $label;
            }
        }

        return '';
    }

    /**
     * @param  array<int, array<string, mixed>>  $entri
     * @return array<string, int>
     */
    private function ringkasan(array $entri): array
    {
        $hasil = array_fill_keys(self::TINGKAT, 0);
        $hasil['TERSEMBUNYI'] = 0;

        foreach ($entri as $e) {
            if (isset($hasil[$e['tingkat']])) {
                $hasil[$e['tingkat']]++;
            }
            if ($e['tersembunyi']) {
                $hasil['TERSEMBUNYI']++;
            }
        }

        return $hasil;
    }
}
