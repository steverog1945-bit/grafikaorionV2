<?php

namespace App\Http\Controllers;

use App\Models\BackupLog;
use App\Services\BackupService;
use App\Support\Izin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Administrator-only: status & riwayat backup, jalankan backup manual, dan
 * restore database lewat UI dengan pengaman ketat (lihat restore()).
 */
class BackupController extends Controller
{
    public function index()
    {
        $terakhirPerTipe = [];
        foreach (['daily', 'weekly', 'monthly'] as $tipe) {
            // Urutkan berdasarkan id (urutan pembuatan baris), BUKAN started_at:
            // log impor/skrip rekonsiliasi lama pernah menulis ulang started_at
            // banyak baris sekaligus (13 Nov 2026 17:38), sehingga "terakhir"
            // bisa tertukar dengan baris Gagal lama yang berkasnya sudah rotasi.
            $terakhirPerTipe[$tipe] = BackupLog::where('tipe', $tipe)->orderByDesc('id')->first();
        }

        $riwayat = BackupLog::orderByDesc('id')->paginate(20);

        // Kandidat restore dari berkas server: hanya log Sukses yang berkasnya
        // masih ada di disk (fallback .sql -> .sql.enc ikut berkasLog()).
        $backupSiapRestore = BackupLog::where('status', 'Sukses')->orderByDesc('id')->take(30)->get()
            ->filter(fn (BackupLog $l) => ($p = BackupService::berkasLog($l)) !== '' && is_file($p))
            ->values();

        $databaseAktif = (string) config('database.connections.mysql.database');

        return view('backup.index', compact('terakhirPerTipe', 'riwayat', 'backupSiapRestore', 'databaseAktif'));
    }

    public function jalankan()
    {
        try {
            $log = BackupService::run('manual');
            return back()->with('success', "Backup manual berhasil dibuat (" . angka($log->ukuran_bytes / 1024, 1) . " KB).");
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\PesanError::untuk($e, 'Backup manual gagal'));
        }
    }

    /**
     * Restore database lewat UI — Administrator saja (route hanya.admin +
     * throttle, ditambah cek ulang di sini).
     *
     * Pengaman berlapis:
     * - CSRF bawaan web; konfirmasi harus mengetik ulang nama database target.
     * - Upload dibatasi ekstensi .sql/.sql.enc + ukuran, disimpan dengan nama
     *   acak di storage/app/backups/restore-upload (di luar public/, tidak
     *   pernah dieksekusi web/PHP), lalu dihapus setelah proses selesai.
     * - Isi divalidasi dua tahap: header/magic (JLA1/JLA2 atau header dump)
     *   dan pemindaian seluruh isi terdekripsi (menolak <?php/<script dan
     *   pernyataan tingkat server seperti DROP/CREATE DATABASE, GRANT, USE).
     * - Menimpa database aktif hanya bila dicentang eksplisit DAN backup
     *   keselamatan manual berhasil dibuat lebih dulu; kegagalan di tengah
     *   validasi tidak menyentuh database mana pun.
     * - Berkas SQL hasil dekripsi bersifat sementara dan selalu dihapus.
     */
    public function restore(Request $request)
    {
        if (!Izin::adalahAdmin($request->user())) {
            abort(403, 'Hanya Administrator yang boleh melakukan restore.');
        }

        $maksKb = max(1, (int) config('backup.restore_max_mb', 250)) * 1024;
        $data = $request->validate([
            'sumber' => ['required', 'in:terpilih,unggahan'],
            'backup_log_id' => ['nullable', 'integer', 'exists:backup_logs,id'],
            'berkas' => ['nullable', 'file', 'max:' . $maksKb],
            'target_database' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{1,64}$/'],
            'konfirmasi' => ['required', 'string', 'same:target_database'],
            'timpa_aktif' => ['nullable', 'boolean'],
        ]);

        $sumberPath = null;
        $plainPath = null;
        $ekstensi = null;
        $labelSumber = '-';

        try {
            if ($data['sumber'] === 'terpilih') {
                $log = BackupLog::findOrFail($data['backup_log_id'] ?? 0);
                if ($log->status !== 'Sukses') {
                    throw new \RuntimeException('Backup terpilih bukan berstatus Sukses.');
                }
                $sumberPath = BackupService::berkasLog($log);
                $ekstensi = str_ends_with(strtolower($sumberPath), '.sql.enc') ? '.sql.enc' : '.sql';
                $labelSumber = basename($sumberPath);
            } else {
                $berkas = $request->file('berkas');
                if (!$berkas) {
                    throw new \RuntimeException('Pilih berkas backup (.sql / .sql.enc) untuk diunggah.');
                }
                $namaAsli = (string) $berkas->getClientOriginalName();
                if (preg_match('/\.(php|phtml|phar|exe|dll|sh|bat|cmd|js|html?|svg|asp|aspx|jsp)(\.|$)/i', $namaAsli)) {
                    throw new \RuntimeException('Ekstensi berkas berbahaya tidak diizinkan.');
                }
                if (preg_match('/\.sql\.enc$/i', $namaAsli)) {
                    $ekstensi = '.sql.enc';
                } elseif (preg_match('/\.sql$/i', $namaAsli)) {
                    $ekstensi = '.sql';
                } else {
                    throw new \RuntimeException('Hanya berkas .sql atau .sql.enc yang boleh diunggah.');
                }

                $dir = config('backup.disk_path') . DIRECTORY_SEPARATOR . 'restore-upload';
                if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
                    throw new \RuntimeException('Direktori unggahan restore tidak bisa dibuat.');
                }
                $sumberPath = $dir . DIRECTORY_SEPARATOR . Str::random(40) . $ekstensi;
                $berkas->move($dir, basename($sumberPath));
                @chmod($sumberPath, 0600);
                $labelSumber = $namaAsli;
            }

            // Tahap 1: validasi berkas sumber (khusus upload, berkas server
            // ikut divalidasi dengan aturan yang sama).
            $validasi = BackupService::validasiBerkasRestore($sumberPath, (string) $ekstensi);
            if (!$validasi['ok']) {
                throw new \RuntimeException($validasi['pesan']);
            }

            // Tahap 2: dekripsi ke berkas sementara (hanya untuk .enc).
            $dirSementara = config('backup.disk_path') . DIRECTORY_SEPARATOR . 'restore-upload';
            if (!is_dir($dirSementara)) {
                mkdir($dirSementara, 0700, true);
            }
            $plainPath = $dirSementara . DIRECTORY_SEPARATOR . Str::random(40) . '.sql';
            BackupService::dekripsiKeBerkas($sumberPath, $plainPath, (string) $validasi['format']);
            @chmod($plainPath, 0600);

            // Tahap 3: pindai seluruh isi terdekripsi.
            $pindai = BackupService::pindaiKeamananSql($plainPath);
            if (!$pindai['ok']) {
                throw new \RuntimeException('Isi backup ditolak: ' . implode('; ', $pindai['errors']));
            }

            // Tahap 4: pengaman target database.
            $target = (string) $data['target_database'];
            $aktif = (string) config('database.connections.mysql.database');
            $catatan = '';
            if ($target === $aktif) {
                if (empty($data['timpa_aktif'])) {
                    throw new \RuntimeException('Target adalah database AKTIF. Centang konfirmasi timpa untuk melanjutkan (backup keselamatan dibuat otomatis lebih dulu).');
                }
                $pra = BackupService::run('manual');
                if ($pra->status !== 'Sukses') {
                    throw new \RuntimeException('Backup keselamatan sebelum restore gagal dibuat; restore dibatalkan.');
                }
                $catatan = ' Backup keselamatan dibuat: ' . basename((string) $pra->file_path) . '.';
            }

            // Tahap 5: impor.
            BackupService::restoreKeDatabase($plainPath, $target);

            Log::notice('Restore backup via UI oleh user #' . ($request->user()?->id ?? '-') . ' dari ' . $labelSumber . ' ke database ' . $target . '.');

            return back()->with('success', 'Restore selesai ke database ' . $target . ' dari ' . $labelSumber . '.' . $catatan);
        } catch (\Throwable $e) {
            return back()->withInput($request->except(['berkas', 'konfirmasi']))
                ->with('error', \App\Support\PesanError::untuk($e, 'Restore gagal'));
        } finally {
            if ($plainPath && is_file($plainPath)) {
                @unlink($plainPath);
            }
            // Unggahan selalu dihapus setelah diproses (berhasil/gagal);
            // berkas backup server tidak disentuh.
            if (($data['sumber'] ?? null) === 'unggahan' && $sumberPath && is_file($sumberPath)) {
                @unlink($sumberPath);
            }
        }
    }
}
