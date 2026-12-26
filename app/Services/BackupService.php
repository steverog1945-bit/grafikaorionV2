<?php

namespace App\Services;

use App\Models\BackupLog;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Backup & Recovery (roadmap LEVEL 1 - WAJIB, "wajib sebelum production").
 * Menjalankan mysqldump ke storage/app/backups/{tipe}/ (di luar public/,
 * tidak pernah bisa diakses lewat web - lihat catatan security di audit)
 * lalu menerapkan retensi (hapus file lama di luar batas config('backup.
 * retention')). Setiap eksekusi dicatat ke backup_logs baik sukses maupun
 * gagal, supaya halaman /backup selalu punya riwayat yang bisa ditelusuri.
 */
class BackupService
{
    public static function run(string $tipe): BackupLog
    {
        $startedAt = now();
        // P1: status awal 'Berjalan' - sebelumnya langsung 'Sukses' padahal
        // dump belum jalan; proses mati mendadak meninggalkan baris
        // "Sukses" kosong (false positive di halaman /backup). Kolom enum
        // diperluas 'Berjalan' lewat migrasi 2026_10_18_000001.
        $log = BackupLog::create(['tipe' => $tipe, 'status' => 'Berjalan', 'started_at' => $startedAt]);

        // Fatal error (kehabisan memori/waktu) tidak bisa ditangkap try/catch: tanpa ini baris log
        // tertinggal 'Berjalan' selamanya dan kegagalan backup tidak pernah terlihat.
        $idLog = $log->getKey();
        register_shutdown_function(function () use ($idLog) {
            try {
                $l = BackupLog::find($idLog);
                if ($l && $l->status === 'Berjalan') {
                    $l->update([
                        'status' => 'Gagal',
                        'pesan_error' => 'Proses berhenti mendadak (kemungkinan kehabisan memori atau waktu).',
                        'finished_at' => now(),
                    ]);
                }
            } catch (\Throwable $e) {
                // Saat shutdown tidak ada yang bisa dilakukan lagi bila database pun tidak terjangkau.
            }
        });

        try {
            $dir = config('backup.disk_path') . DIRECTORY_SEPARATOR . $tipe;
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            // Bersihkan sisa dump plaintext dari proses yang mati mendadak
            // (fatal error tidak menjalankan blok finally). Hanya berkas .tmp
            // milik proses ini (bukan .sql/.sql.enc) dan lebih tua dari 1 jam,
            // supaya backup lain yang sedang berjalan tidak terganggu.
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.tmp') ?: [] as $sisa) {
                if (@filemtime($sisa) < time() - 3600) {
                    @unlink($sisa);
                }
            }

            // Dua cadangan di detik yang sama tidak boleh saling menimpa: beri akhiran _2, _3, ...
            $kunci = self::kunciEnkripsi();
            $ext = $kunci ? '.sql.enc' : '.sql';
            $dasar = "backup_{$tipe}_" . $startedAt->format('Ymd_His');
            $filename = $dasar . $ext;
            for ($n = 2; file_exists($dir . DIRECTORY_SEPARATOR . $filename); $n++) {
                $filename = $dasar . '_' . $n . $ext;
            }
            $filePath = $dir . DIRECTORY_SEPARATOR . $filename;

            // Dump ditulis langsung ke berkas oleh mysqldump (--result-file): memori PHP tetap kecil
            // berapa pun ukuran database. Sebelumnya seluruh dump dibaca ke satu string PHP, sehingga
            // database ~1,5 GB mematikan proses dengan "Allowed memory size exhausted".
            $mentah = $filePath . '.tmp';
            // Fatal error di tengah dump/enkripsi tidak menjalankan finally:
            // pastikan dump plaintext tidak tertinggal di disk.
            register_shutdown_function(static function () use ($mentah) {
                if (is_file($mentah)) {
                    @unlink($mentah);
                }
            });
            try {
                self::dumpKeBerkas($mentah);
                if ($kunci) {
                    self::enkripsiBerkas($mentah, $filePath, $kunci);
                    @unlink($mentah);
                } else {
                    rename($mentah, $filePath);
                }
            } finally {
                if (is_file($mentah)) {
                    @unlink($mentah);
                }
            }
            $size = filesize($filePath);

            self::terapkanRetensi($dir, $tipe);

            [$offsiteStatus, $offsiteError] = self::salinKeLokasiKedua($filePath, $tipe, $filename);

            $log->update([
                'file_path' => $filePath,
                'ukuran_bytes' => $size,
                'status' => 'Sukses',
                'offsite_status' => $offsiteStatus,
                'offsite_error' => $offsiteError,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'Gagal',
                'pesan_error' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            throw $e;
        }

        return $log->fresh();
    }

    /**
     * Mencoba mengaktifkan enkripsi at-rest; mengembalikan kunci 32-byte
     * (base64-decoded dari BACKUP_ENCRYPTION_KEY) atau null bila tidak diaktifkan.
     * Gagal keras (die) bila BACKUP_ENCRYPTION_ENABLED=true tetapi kunci absen/invalid —
     * tidak boleh diam-diam menulis dump plaintext.
     */
    private static function kunciEnkripsi(): ?string
    {
        if (!(bool) config('backup.encryption')) {
            return null;
        }
        $kunci = base64_decode((string) config('backup.encryption_key'), true);
        if ($kunci === false || strlen($kunci) !== 32) {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY harus base64 dari 32-byte acak (php: base64_encode(random_bytes(32)))');
        }
        return $kunci;
    }

    /** Magic "JLA1" || IV(12) || TAG(16) || ciphertext (AES-256-GCM). */
    private static function enkripsiDump(string $plaintext, string $key): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('Enkripsi dump gagal');
        }
        return 'JLA1' . $iv . $tag . $ciphertext;
    }

    /** Ukuran potongan enkripsi berkas (JLA2): memori puncak ~ 2x ukuran ini. */
    private const POTONGAN_BAJT = 4 * 1024 * 1024;

    /**
     * Format JLA2: "JLA2" lalu deretan potongan: IV(12) || TAG(16) || PANJANG(4, big-endian) || ciphertext.
     * Tiap potongan AES-256-GCM berdiri sendiri; nomor urut potongan masuk AAD sehingga potongan tidak
     * bisa ditukar, dibuang, atau diulang tanpa terdeteksi saat dekripsi.
     */
    private static function enkripsiBerkas(string $sumber, string $tujuan, string $key): void
    {
        $in = fopen($sumber, 'rb');
        $out = fopen($tujuan, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException('Tidak bisa membuka berkas untuk enkripsi.');
        }
        try {
            fwrite($out, 'JLA2');
            $urut = 0;
            while (!feof($in)) {
                $blok = fread($in, self::POTONGAN_BAJT);
                if ($blok === false || $blok === '') {
                    break;
                }
                $iv = random_bytes(12);
                $tag = '';
                $ct = openssl_encrypt($blok, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, pack('N', $urut), 16);
                if ($ct === false) {
                    throw new \RuntimeException('Enkripsi dump gagal');
                }
                fwrite($out, $iv . $tag . pack('N', strlen($ct)) . $ct);
                $urut++;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** Dekripsi berkas JLA2 ke berkas lain tanpa memuat seluruhnya ke memori. */
    public static function dekripsiBerkas(string $sumber, string $tujuan, string $key): void
    {
        $in = fopen($sumber, 'rb');
        $out = fopen($tujuan, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException('Tidak bisa membuka berkas untuk dekripsi.');
        }
        try {
            if (fread($in, 4) !== 'JLA2') {
                throw new \RuntimeException('Bukan format backup JLA2');
            }
            $urut = 0;
            while (!feof($in)) {
                $kepala = fread($in, 32);
                if ($kepala === '' || $kepala === false) {
                    break;
                }
                if (strlen($kepala) !== 32) {
                    throw new \RuntimeException('Berkas backup terpotong.');
                }
                $iv = substr($kepala, 0, 12);
                $tag = substr($kepala, 12, 16);
                $panjang = unpack('N', substr($kepala, 28, 4))[1];
                $ct = $panjang > 0 ? stream_get_contents($in, $panjang) : '';
                if (strlen((string) $ct) !== $panjang) {
                    throw new \RuntimeException('Berkas backup terpotong.');
                }
                $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, pack('N', $urut));
                if ($pt === false) {
                    throw new \RuntimeException('Dekripsi gagal (kunci salah atau berkas rusak)');
                }
                fwrite($out, $pt);
                $urut++;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** Untuk restore manual (lihat docs/RESTORE-BACKUP.md). */
    public static function dekripsiDump(string $ciphertext, string $key): string
    {
        if (substr($ciphertext, 0, 4) !== 'JLA1') {
            throw new \RuntimeException('Bukan format backup JLA1');
        }
        $iv = substr($ciphertext, 4, 12);
        $tag = substr($ciphertext, 16, 16);
        $body = substr($ciphertext, 32);
        $out = openssl_decrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '');
        if ($out === false) {
            throw new \RuntimeException('Dekripsi gagal (kunci salah atau berkas rusak)');
        }
        return $out;
    }

    /** Path berkas satu log, dengan fallback .sql -> .sql.enc (praktik migrasi V2). */
    public static function berkasLog(BackupLog $log): string
    {
        $file = (string) ($log->file_path ?? '');
        if ($file !== '' && !is_file($file) && str_ends_with($file, '.sql')) {
            $kandidat = substr($file, 0, -4) . '.sql.enc';
            if (is_file($kandidat)) {
                return $kandidat;
            }
        }

        return $file;
    }

    /**
     * Validasi berkas sumber restore (upload UI atau berkas backup server)
     * SEBELUM didekripsi/dimpor. Hanya format backup yang dikenal yang lolos:
     * JLA1/JLA2 (magic cocok) atau dump SQL polos yang diawali header
     * mysqldump. Berkas berkode (<?php/<script) ditolak di sini maupun pada
     * pemindaian isi sesudah dekripsi.
     *
     * @return array{ok: bool, pesan: string, format: ?string}
     */
    public static function validasiBerkasRestore(string $path, string $ekstensi): array
    {
        $gagal = fn (string $pesan) => ['ok' => false, 'pesan' => $pesan, 'format' => null];

        $ekstensi = strtolower($ekstensi);
        if (!in_array($ekstensi, ['.sql', '.sql.enc'], true)) {
            return $gagal('Hanya berkas .sql atau .sql.enc yang boleh dipulihkan.');
        }
        if (!is_file($path)) {
            return $gagal('Berkas sumber restore tidak ditemukan.');
        }
        $size = (int) filesize($path);
        $maks = max(1, (int) config('backup.restore_max_mb', 250)) * 1024 * 1024;
        if ($size <= 1024) {
            return $gagal('Berkas terlalu kecil untuk menjadi dump database yang sah.');
        }
        if ($size > $maks) {
            return $gagal('Ukuran berkas melebihi batas ' . round($maks / 1048576) . ' MB (BACKUP_RESTORE_MAX_MB).');
        }

        $kepala = (string) @file_get_contents($path, false, null, 0, 8192);
        $magic = substr($kepala, 0, 4);
        if ($magic === 'JLA1' || $magic === 'JLA2') {
            if ($ekstensi !== '.sql.enc') {
                return $gagal('Isi berkas terenkripsi (JLA) tetapi ekstensinya bukan .sql.enc.');
            }
            $kunci = base64_decode((string) config('backup.encryption_key'), true);
            if (!(bool) config('backup.encryption') || $kunci === false || strlen($kunci) !== 32) {
                return $gagal('Berkas terenkripsi tetapi BACKUP_ENCRYPTION_ENABLED/BACKUP_ENCRYPTION_KEY tidak valid di server.');
            }

            return ['ok' => true, 'pesan' => 'OK', 'format' => $magic];
        }
        if ($ekstensi === '.sql.enc') {
            return $gagal('Berkas berekstensi .sql.enc tetapi isinya bukan format backup terenkripsi (JLA1/JLA2).');
        }
        if (preg_match('/<\?php|<\?=|<script\b/i', $kepala)) {
            return $gagal('Berkas mengandung kode program, bukan dump database. Restore ditolak.');
        }
        if (!preg_match('/MySQL dump|MariaDB dump/i', $kepala) && !str_contains($kepala, 'CREATE TABLE')) {
            return $gagal('Berkas polos bukan dump mysqldump yang dikenal (header dump tidak ditemukan).');
        }

        return ['ok' => true, 'pesan' => 'OK', 'format' => 'sql'];
    }

    /** Dekripsi berkas terenkripsi ke berkas SQL di $tujuan. Format 'sql' = salin apa adanya (kunci tidak diperlukan). */
    public static function dekripsiKeBerkas(string $sumber, string $tujuan, string $format): void
    {
        if ($format === 'sql') {
            if (!copy($sumber, $tujuan)) {
                throw new \RuntimeException('Tidak bisa menyalin berkas SQL sementara.');
            }

            return;
        }
        $kunci = base64_decode((string) config('backup.encryption_key'), true);
        if ($kunci === false || strlen($kunci) !== 32) {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY tidak valid untuk dekripsi restore.');
        }
        if ($format === 'JLA2') {
            self::dekripsiBerkas($sumber, $tujuan, $kunci);

            return;
        }
        if ($format === 'JLA1') {
            $plain = self::dekripsiDump((string) file_get_contents($sumber), $kunci);
            if (file_put_contents($tujuan, $plain) === false) {
                throw new \RuntimeException('Tidak bisa menulis berkas dekripsi sementara.');
            }

            return;
        }
        throw new \RuntimeException('Format backup tidak dikenal: ' . $format);
    }

    /**
     * Pindai isi dump yang sudah terdekripsi (streaming). Menolak pola yang
     * tidak pernah muncul pada dump satu-database hasil mysqldump aplikasi
     * ini — terutama kode program dan pernyataan tingkat server — dan
     * memastikan penanda tabel inti ada. Scan sengaja ketat: positif palsu
     * (mis. teks nota mengandung kata terlarang) lebih aman daripada impor
     * pernyataan berbahaya.
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function pindaiKeamananSql(string $plainPath): array
    {
        $terlarang = [
            '/<\?php|<\?=|<script\b/i' => 'kode program (<?php/<script)',
            '/\bDROP\s+DATABASE\b/i' => 'DROP DATABASE',
            '/\bCREATE\s+DATABASE\b/i' => 'CREATE DATABASE',
            '/^\s*USE\s+[`\w]/im' => 'pernyataan USE (ganti database)',
            '/\bGRANT\b|\bREVOKE\b/i' => 'GRANT/REVOKE',
            '/\bCREATE\s+USER\b|\bALTER\s+USER\b|\bDROP\s+USER\b/i' => 'kelola user MySQL',
            '/\bINTO\s+(OUTFILE|DUMPFILE)\b/i' => 'INTO OUTFILE/DUMPFILE',
            '/\bLOAD_FILE\s*\(/i' => 'LOAD_FILE',
            '/\bSHUTDOWN\b/i' => 'SHUTDOWN',
        ];
        $errors = [];
        $fh = @fopen($plainPath, 'rb');
        if (!$fh) {
            return ['ok' => false, 'errors' => ['Berkas SQL tidak bisa dibaca.']];
        }
        try {
            $ekor = '';
            while (!feof($fh)) {
                $potongan = fread($fh, 1048576);
                if ($potongan === false || $potongan === '') {
                    break;
                }
                $teks = $ekor . $potongan;
                foreach ($terlarang as $pola => $label) {
                    if (!in_array($label, $errors, true) && preg_match($pola, $teks)) {
                        $errors[] = 'Pola terlarang ditemukan: ' . $label;
                    }
                }
                $ekor = substr($teks, -2048);
            }
        } finally {
            fclose($fh);
        }

        $ada = self::penandaAda($plainPath, ['CREATE TABLE', '`transaksi`', '`bahan_baku`', '`users`']);
        foreach ($ada as $penanda => $ketemu) {
            if (!$ketemu) {
                $errors[] = 'Penanda wajib tidak ditemukan: ' . $penanda;
            }
        }

        return ['ok' => $errors === [], 'errors' => $errors];
    }

    /**
     * Impor berkas SQL terdekripsi ke database target memakai biner mysql.
     * Nama database divalidasi ketat (huruf/angka/underscore) sebelum dikutip
     * sebagai identifier. Password lewat MYSQL_PWD, bukan argumen proses.
     */
    public static function restoreKeDatabase(string $plainPath, string $target): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $target)) {
            throw new \RuntimeException('Nama database target tidak valid.');
        }
        $db = config('database.connections.mysql');
        $env = ((string) ($db['password'] ?? '')) !== '' ? ['MYSQL_PWD' => (string) $db['password']] : null;
        $dasar = [config('backup.mysql_path', 'mysql'), '--host=' . $db['host'], '--port=' . $db['port'], '--user=' . $db['username']];

        $buat = new Process([...$dasar, '-e', 'CREATE DATABASE IF NOT EXISTS `' . $target . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], null, $env);
        $buat->setTimeout((float) config('backup.timeout', 3600));
        $buat->mustRun();

        $in = fopen($plainPath, 'rb');
        if (!$in) {
            throw new \RuntimeException('Berkas SQL restore tidak bisa dibuka.');
        }
        try {
            $impor = new Process([...$dasar, '--default-character-set=utf8mb4', $target], null, $env);
            $impor->setTimeout((float) config('backup.timeout', 3600));
            $impor->setInput($in);
            $impor->mustRun();
        } finally {
            fclose($in);
        }
    }

    private static function dumpKeBerkas(string $tujuan): void
    {
        $db = config('database.connections.mysql');

        $command = [
            config('backup.mysqldump_path'),
            '--host=' . $db['host'],
            '--port=' . $db['port'],
            '--user=' . $db['username'],
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--result-file=' . $tujuan,
            $db['database'],
        ];

        // Password lewat env var MYSQL_PWD (bukan --password= di argumen
        // command) supaya tidak muncul di daftar proses OS - hanya
        // ditambahkan kalau memang ada password (XAMPP root lokal umumnya
        // tanpa password).
        $env = $db['password'] !== '' ? ['MYSQL_PWD' => $db['password']] : null;

        $process = new Process($command, null, $env);
        // Database besar butuh lebih dari 5 menit; batas bisa diatur lewat BACKUP_TIMEOUT_DETIK.
        $process->setTimeout((float) config('backup.timeout', 3600));
        // Output TIDAK dimatikan: dengan --result-file, stdout praktis kosong
        // (tidak membebani memori), dan stderr tetap tersedia untuk diagnosis
        // bila mysqldump gagal.
        $process->mustRun();

        if (!is_file($tujuan) || filesize($tujuan) === 0) {
            throw new \RuntimeException('mysqldump tidak menghasilkan berkas. ' . trim($process->getErrorOutput()));
        }
    }

    /**
     * Salin dump ke disk KEDUA yang terpisah dari server ini (lihat catatan
     * di config/backup.php). Kegagalan di sini SENGAJA tidak melempar
     * exception - backup lokal yang sudah berhasil tidak boleh ikut
     * ditandai gagal gara-gara lokasi kedua bermasalah (mis. koneksi
     * jaringan ke S3 sedang putus); statusnya dicatat terpisah supaya tetap
     * terlihat & bisa memicu notifikasi (lihat NotifikasiService).
     *
     * @return array{0: ?string, 1: ?string} [offsite_status, offsite_error]
     */
    private static function salinKeLokasiKedua(string $sumber, string $tipe, string $filename): array
    {
        $disk = config('backup.secondary_disk');
        if (!$disk) {
            return [null, null];
        }

        try {
            $aliran = fopen($sumber, 'rb');
            try {
                Storage::disk($disk)->writeStream($tipe . '/' . $filename, $aliran);
            } finally {
                if (is_resource($aliran)) {
                    fclose($aliran);
                }
            }

            // Retensi yang sama dengan salinan lokal, supaya lokasi kedua tidak tumbuh tanpa batas.
            $maks = (int) config("backup.retention.{$tipe}", 7);
            $berkas = collect(Storage::disk($disk)->files($tipe))
                ->filter(fn ($f) => preg_match('/\.sql(\.enc)?$/', $f) === 1)
                ->sortByDesc(fn ($f) => Storage::disk($disk)->lastModified($f))
                ->values();
            foreach ($berkas->slice($maks) as $lama) {
                Storage::disk($disk)->delete($lama);
            }

            return ['Sukses', null];
        } catch (\Throwable $e) {
            return ['Gagal', $e->getMessage()];
        }
    }

    private static function terapkanRetensi(string $dir, string $tipe): void
    {
        $maxSimpan = config("backup.retention.{$tipe}", 7);

        $files = collect(array_merge(
            glob($dir . DIRECTORY_SEPARATOR . '*.sql'),
            glob($dir . DIRECTORY_SEPARATOR . '*.sql.enc')
        ))
            // Urut waktu ubah lalu nama (berisi cap waktu), supaya berkas di detik yang sama tetap urut benar.
            ->sortByDesc(fn (string $f) => sprintf('%012d', filemtime($f)) . basename($f))
            ->values();

        foreach ($files->slice($maxSimpan) as $fileLama) {
            @unlink($fileLama);
        }
    }

    /**
     * Verifikasi backup terakhir per tipe: file ada, ukuran wajar & cocok
     * dengan log, dan dump berisi struktur tabel inti (transaksi, bahan_baku,
     * users). BUKAN restore penuh - hanya bukti backup tidak kosong/rusak.
     *
     * Diport dari erpV3 (2026-11-13) dengan penyesuaian untuk format JLA1
     * (backup terenkripsi): isi backup didekripsi in-memory hanya untuk
     * keperluan pembacaan sekilas, tidak ada file plain yang ditulis ke disk.
     */
    public static function verifikasiTerbaru(?string $hanyaTipe = null): array
    {
        $hasil = [];
        $tipeList = $hanyaTipe ? [$hanyaTipe] : ['daily', 'weekly', 'monthly', 'manual'];
        foreach ($tipeList as $tipe) {
            // Sama seperti BackupController: id adalah urutan pembuatan baris
            // yang stabil; started_at bisa tertukar pada log impor lama.
            $log = BackupLog::where('tipe', $tipe)->where('status', 'Sukses')->orderByDesc('id')->first();
            if (!$log) {
                $hasil[] = ['tipe' => $tipe, 'label' => ucfirst($tipe), 'status' => 'belum-ada', 'ok' => false, 'pesan' => 'Belum ada backup sukses untuk tipe ini.', 'cek' => []];
                continue;
            }
            $hasil[] = array_merge(['tipe' => $tipe, 'label' => ucfirst($tipe), 'status' => 'dicek'], self::verifikasi($log));
        }

        return $hasil;
    }

    /** Verifikasi satu log backup. @return array{ok:bool, pesan:string, cek:array<string,bool>, file?:string, size?:int} */
    public static function verifikasi(BackupLog $log): array
    {
        $cek = [];
        $file = self::berkasLog($log);
        $cek['File backup tercatat'] = $file !== '' && is_file($file);
        if (!$cek['File backup tercatat']) {
            return ['ok' => false, 'pesan' => 'File backup tidak ditemukan di disk.', 'cek' => $cek, 'file' => $file];
        }

        $size = (int) filesize($file);
        $cek['Ukuran file wajar (>1 KB)'] = $size > 1024;
        if ($log->ukuran_bytes) {
            $logSize = (int) $log->ukuran_bytes;
            $cek['Ukuran cocok dengan log'] = abs($size - $logSize) <= max(1024, (int) round($logSize * 0.05));
        }

        // Cari penanda struktur di SELURUH isi dump (streaming), bukan hanya
        // 1 MB pertama: pada dump nyata CREATE TABLE `bahan_baku` bisa berada
        // di offset >4 MB (tabel-tabel besar diurutkan lebih dulu), sehingga
        // batas 1 MB memberi GAGAL palsu untuk backup yang utuh.
        $ada = self::penandaAda($file, ['CREATE TABLE', '`transaksi`', '`bahan_baku`', '`users`']);
        $cek['Berisi CREATE TABLE'] = $ada['CREATE TABLE'];
        foreach (['transaksi', 'bahan_baku', 'users'] as $tabel) {
            $cek['Berisi tabel `' . $tabel . '`'] = $ada['`' . $tabel . '`'];
        }

        $ok = !in_array(false, $cek, true);

        return ['ok' => $ok, 'pesan' => $ok ? 'Backup terlihat utuh & bisa dibaca.' : 'Isi backup TIDAK lengkap - buat backup baru sekarang.', 'cek' => $cek, 'file' => $file, 'size' => $size];
    }

    /**
     * Cari penanda teks di seluruh isi backup tanpa memuat seluruh dump ke
     * memori dan tanpa menulis berkas plain: JLA2 didekripsi per potongan,
     * berkas plain dibaca per potongan, JLA1 lama (satu blok) didekripsi utuh.
     * Berhenti begitu semua penanda ditemukan.
     *
     * @param  list<string>  $needles
     * @return array<string, bool>
     */
    private static function penandaAda(string $file, array $needles): array
    {
        $hasil = array_fill_keys($needles, false);
        $alamat = @file_get_contents($file, false, null, 0, 1024);
        if ($alamat === false) {
            return $hasil;
        }
        $magic = substr($alamat, 0, 4);

        if ($magic !== 'JLA1' && $magic !== 'JLA2') {
            $fh = @fopen($file, 'rb');
            if ($fh) {
                try {
                    $ekor = '';
                    while (! feof($fh)) {
                        $potongan = fread($fh, 1048576);
                        if ($potongan === false || $potongan === '') {
                            break;
                        }
                        self::tandaiPenanda($ekor . $potongan, $needles, $hasil);
                        $ekor = substr($potongan, -64);
                        if (! in_array(false, $hasil, true)) {
                            break;
                        }
                    }
                } finally {
                    fclose($fh);
                }
            }

            return $hasil;
        }

        if (! (bool) config('backup.encryption')) {
            return $hasil; // berkas terenkripsi tapi enkripsi dimatikan di config
        }
        $kunci = base64_decode((string) config('backup.encryption_key'), true);
        if ($kunci === false || strlen($kunci) !== 32) {
            return $hasil;
        }

        try {
            if ($magic === 'JLA1') {
                $plain = self::dekripsiDump((string) @file_get_contents($file), $kunci);
                self::tandaiPenanda($plain, $needles, $hasil);

                return $hasil;
            }
            // JLA2: dekripsi potongan demi potongan (AAD = nomor urut).
            $in = @fopen($file, 'rb');
            if (! $in) {
                return $hasil;
            }
            try {
                if (self::bacaPenuh($in, 4) !== 'JLA2') {
                    return $hasil;
                }
                $ekor = '';
                $urut = 0;
                while (! feof($in) && in_array(false, $hasil, true)) {
                    $kepala = self::bacaPenuh($in, 32);
                    if ($kepala === '' || $kepala === false) {
                        break;
                    }
                    if (strlen($kepala) !== 32) {
                        return $hasil;
                    }
                    $panjang = unpack('N', substr($kepala, 28, 4))[1];
                    $ct = $panjang > 0 ? self::bacaPenuh($in, $panjang) : '';
                    if ($ct === false || strlen((string) $ct) !== $panjang) {
                        return $hasil;
                    }
                    $pt = openssl_decrypt($ct, 'aes-256-gcm', $kunci, OPENSSL_RAW_DATA, substr($kepala, 0, 12), substr($kepala, 12, 16), pack('N', $urut));
                    if ($pt === false) {
                        return $hasil;
                    }
                    self::tandaiPenanda($ekor . $pt, $needles, $hasil);
                    $ekor = substr($pt, -64);
                    $urut++;
                }
            } finally {
                fclose($in);
            }
        } catch (\Throwable $e) {
            return $hasil; // rusak / kunci salah -> laporkan apa adanya, bukan crash
        }

        return $hasil;
    }

    /** @param list<string> $needles @param array<string,bool> $hasil */
    private static function tandaiPenanda(string $teks, array $needles, array &$hasil): void
    {
        foreach ($needles as $n) {
            if (! $hasil[$n] && stripos($teks, $n) !== false) {
                $hasil[$n] = true;
            }
        }
    }

    /** Isi (potongan) backup untuk diverifikasi - dekripsi in-memory bila JLA1/JLA2, plain-text bila .sql. */
    private static function isiUntukVerifikasi(string $file): string|false
    {
        $alamat = @file_get_contents($file, false, null, 0, 1024); // cukup untuk mengenali magic enkripsi vs plain
        if ($alamat === false) {
            return false;
        }

        $magic = substr($alamat, 0, 4);
        if ($magic === 'JLA1' || $magic === 'JLA2') {
            if (! (bool) config('backup.encryption')) {
                return false; // file terenkripsi tapi enkripsi dimatikan di config - tidak bisa diverifikasi
            }
            $kunci = base64_decode((string) config('backup.encryption_key'), true);
            if ($kunci === false || strlen($kunci) !== 32) {
                return false;
            }
            try {
                // JLA2 (backup streaming): dekripsi potongan demi potongan,
                // berhenti setelah 1 MB pertama. Tidak memuat seluruh dump dan
                // tidak menulis file plain ke disk.
                if ($magic === 'JLA2') {
                    return self::bacaAwalJla2($file, $kunci, 1048576);
                }

                // JLA1 (format lama, satu blok): dekripsi in-memory.
                $ciphertext = @file_get_contents($file);
                if ($ciphertext === false) {
                    return false;
                }
                $plain = self::dekripsiDump($ciphertext, $kunci);

                return substr($plain, 0, 1048576);
            } catch (\Throwable $e) {
                return false; // rusak / kunci salah -> laporkan GAGAL, bukan crash
            }
        }

        return @file_get_contents($file, false, null, 0, 1048576);
    }

    /** Baca & dekripsi potongan awal berkas JLA2 sampai $maks byte plain. */
    private static function bacaAwalJla2(string $file, string $kunci, int $maks): string|false
    {
        $in = @fopen($file, 'rb');
        if (! $in) {
            return false;
        }
        try {
            if (self::bacaPenuh($in, 4) !== 'JLA2') {
                return false;
            }
            $hasil = '';
            $urut = 0;
            while (! feof($in) && strlen($hasil) < $maks) {
                $kepala = self::bacaPenuh($in, 32);
                if ($kepala === '' || $kepala === false) {
                    break;
                }
                if (strlen($kepala) !== 32) {
                    return false;
                }
                $iv = substr($kepala, 0, 12);
                $tag = substr($kepala, 12, 16);
                $panjang = unpack('N', substr($kepala, 28, 4))[1];
                $ct = $panjang > 0 ? self::bacaPenuh($in, $panjang) : '';
                if ($ct === false || strlen($ct) !== $panjang) {
                    return false;
                }
                $pt = openssl_decrypt($ct, 'aes-256-gcm', $kunci, OPENSSL_RAW_DATA, $iv, $tag, pack('N', $urut));
                if ($pt === false) {
                    return false;
                }
                $hasil .= $pt;
                $urut++;
            }

            return substr($hasil, 0, $maks);
        } finally {
            fclose($in);
        }
    }

    /** fread yang mengulang sampai $n byte atau EOF (fread bisa pendek). */
    private static function bacaPenuh($handle, int $n): string|false
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $bagian = fread($handle, $n - strlen($buf));
            if ($bagian === false) {
                return false;
            }
            if ($bagian === '') {
                break;
            }
            $buf .= $bagian;
        }

        return $buf;
    }
}
