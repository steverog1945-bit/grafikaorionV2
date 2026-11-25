<?php

namespace App\Support;

/**
 * Pemeriksaan kesiapan server produksi (VPS) TANPA menyentuh database.
 *
 * Dipakai oleh `php artisan deploy:periksa` sesudah `.env` diisi dan aset
 * dibangun, tepat sebelum aplikasi dibuka untuk pengguna. Seluruh masukan
 * diberikan lewat array $konteks supaya fungsi ini murni: tidak membaca
 * config, .env, atau berkas apa pun sendiri. Dengan begitu aturannya bisa
 * diuji tanpa boot Laravel maupun koneksi database.
 *
 * Status:
 *  - OK          : memenuhi syarat.
 *  - PERINGATAN  : aplikasi tetap jalan, tetapi ada risiko yang harus
 *                  diputuskan operator (mis. backup belum disalin ke luar VPS).
 *  - GAGAL       : jangan dibuka untuk pengguna sebelum diperbaiki.
 *
 * Nilai rahasia (APP_KEY, DB_PASSWORD, BACKUP_ENCRYPTION_KEY) hanya masuk
 * sebagai boolean "ada/tidak"; perintah tidak pernah mencetak isinya.
 */
class PemeriksaanDeploy
{
    public const WAJIB_EKSTENSI = [
        'pdo_mysql',
        'mbstring',
        'openssl',
        'fileinfo',
        'tokenizer',
        'xml',
        'ctype',
        'json',
        'bcmath',
        'curl',
    ];

    /**
     * @param  array<string, mixed>  $k
     * @return list<array{kode: string, status: string, temuan: string, tindakan: string}>
     */
    public static function periksa(array $k): array
    {
        $hasil = [];

        // --- PHP & ekstensi ---------------------------------------------------
        $versi = (string) ($k['php_version'] ?? PHP_VERSION);
        $hasil[] = version_compare($versi, '8.2.0', '>=')
            ? self::ok('php', "PHP {$versi} memenuhi syarat minimal 8.2.")
            : self::gagal('php', "PHP {$versi} terlalu lama.", 'Pasang PHP 8.2 atau 8.3 di VPS.');

        $ekstensi = (array) ($k['ekstensi'] ?? []);
        $hilang = array_values(array_filter(
            self::WAJIB_EKSTENSI,
            fn (string $e) => empty($ekstensi[$e]),
        ));
        $hasil[] = $hilang === []
            ? self::ok('ekstensi', 'Seluruh ekstensi PHP wajib tersedia.')
            : self::gagal(
                'ekstensi',
                'Ekstensi PHP belum terpasang: ' . implode(', ', $hilang) . '.',
                'Pasang paket php8.x-{nama} lalu restart PHP-FPM.',
            );

        // --- Lingkungan aplikasi ---------------------------------------------
        $env = (string) ($k['app_env'] ?? 'production');
        $hasil[] = $env === 'production'
            ? self::ok('app_env', 'APP_ENV=production.')
            : self::peringatan('app_env', "APP_ENV={$env}, bukan production.", 'Pastikan ini memang staging, bukan server pengguna.');

        $hasil[] = empty($k['app_debug'])
            ? self::ok('app_debug', 'APP_DEBUG=false.')
            : self::gagal('app_debug', 'APP_DEBUG=true membocorkan stack trace, query, dan kredensial.', 'Set APP_DEBUG=false lalu jalankan optimize:clear.');

        $kunci = trim((string) ($k['app_key'] ?? ''));
        $kunciSah = str_starts_with($kunci, 'base64:') && strlen($kunci) > 40;
        $hasil[] = $kunciSah
            ? self::ok('app_key', 'APP_KEY terisi.')
            : self::gagal('app_key', 'APP_KEY kosong atau tidak sah.', 'Salin APP_KEY dari komputer kantor, atau `php artisan key:generate` pada instalasi BARU (mengubah APP_KEY membuat data terenkripsi lama tidak terbaca).');

        $url = rtrim((string) ($k['app_url'] ?? ''), '/');
        $urlPlaceholder = str_contains(strtolower($url), 'ganti') || str_contains(strtolower($url), 'contoh.test');
        if ($urlPlaceholder) {
            $hasil[] = self::gagal('app_url', "APP_URL masih memakai nilai contoh ({$url}).", 'Isi domain produksi yang sebenarnya.');
        } elseif (str_starts_with($url, 'https://')) {
            $hasil[] = self::ok('app_url', "APP_URL memakai HTTPS ({$url}).");
        } elseif ($env === 'production') {
            $hasil[] = self::gagal('app_url', "APP_URL bukan HTTPS ({$url}).", 'Set APP_URL=https://domain setelah sertifikat aktif.');
        } else {
            $hasil[] = self::peringatan('app_url', "APP_URL bukan HTTPS ({$url}).", 'Wajar untuk staging; produksi wajib HTTPS.');
        }

        if (! empty($k['session_secure'])) {
            $hasil[] = self::ok('session_secure', 'Cookie sesi hanya dikirim lewat HTTPS.');
        } elseif (str_starts_with($url, 'https://')) {
            $hasil[] = self::peringatan('session_secure', 'SESSION_SECURE_COOKIE belum true padahal APP_URL sudah HTTPS.', 'Set SESSION_SECURE_COOKIE=true.');
        } else {
            $hasil[] = self::ok('session_secure', 'Cookie sesi mengikuti deteksi protokol (HTTPS belum aktif).');
        }

        // --- Database (hanya baca konfigurasi, tanpa koneksi) ----------------
        $koneksi = (string) ($k['db_connection'] ?? 'mysql');
        $namaDb = trim((string) ($k['db_database'] ?? ''));
        $userDb = trim((string) ($k['db_username'] ?? ''));
        $sandiAda = ! empty($k['db_password_ada']);

        if ($koneksi !== 'mysql') {
            $hasil[] = self::peringatan('db', "DB_CONNECTION={$koneksi}.", 'Migrasi aplikasi ini ditulis untuk MySQL/MariaDB.');
        } elseif ($namaDb === '' || in_array(strtolower($namaDb), ['laravel', 'sqlite'], true) || str_contains(strtolower($namaDb), 'ganti')) {
            $hasil[] = self::gagal('db', "DB_DATABASE masih kosong/bawaan/contoh ({$namaDb}).", 'Isi nama database produksi di .env lalu optimize:clear.');
        } elseif (! $sandiAda) {
            $hasil[] = self::gagal('db', 'DB_PASSWORD kosong.', 'Buat pengguna database khusus dengan sandi kuat; jangan pakai root tanpa sandi.');
        } elseif (strtolower($userDb) === 'root') {
            $hasil[] = self::peringatan('db', 'Aplikasi terhubung sebagai root.', 'Buat pengguna khusus (mis. orion) dengan hak hanya pada database aplikasi.');
        } else {
            $hasil[] = self::ok('db', "Database {$namaDb} dengan pengguna khusus.");
        }

        // --- Cache, log, antrean ---------------------------------------------
        $cache = (string) ($k['cache_store'] ?? 'database');
        $hasil[] = $cache === 'array'
            ? self::gagal('cache', 'CACHE_STORE=array tidak bertahan antar-request.', 'Pakai database atau file.')
            : self::ok('cache', "CACHE_STORE={$cache}.");

        $kanal = (string) ($k['log_channel'] ?? 'stack');
        $level = strtolower((string) ($k['log_level'] ?? 'debug'));
        if ($level === 'debug') {
            $hasil[] = self::peringatan('log', 'LOG_LEVEL=debug menulis detail berlebihan di produksi.', 'Set LOG_LEVEL=warning.');
        } elseif ($kanal === 'single') {
            $hasil[] = self::peringatan('log', 'LOG_CHANNEL=single: satu berkas tumbuh tanpa batas.', 'Pakai daily agar berkas dirotasi.');
        } else {
            $hasil[] = self::ok('log', "LOG_CHANNEL={$kanal}, LOG_LEVEL={$level}.");
        }

        $antrean = (string) ($k['queue_connection'] ?? 'database');
        $hasil[] = $antrean === 'sync'
            ? self::ok('queue', 'QUEUE_CONNECTION=sync.')
            : self::ok('queue', "QUEUE_CONNECTION={$antrean}; aplikasi tidak memakai job antrean, worker tidak diperlukan.");

        // --- Aset & hak tulis ------------------------------------------------
        $hasil[] = ! empty($k['manifest_ada'])
            ? self::ok('aset', 'public/build/manifest.json ada.')
            : self::gagal('aset', 'Aset Vite belum dibangun (manifest tidak ditemukan).', 'Jalankan `npm ci && npm run build` di server.');

        $hasil[] = ! empty($k['storage_link_ada'])
            ? self::ok('storage_link', 'Tautan public/storage tersedia.')
            : self::gagal('storage_link', 'public/storage belum ada: gambar unggahan akan 404.', 'Jalankan `php artisan storage:link`.');

        $hasil[] = ! empty($k['storage_tertulis'])
            ? self::ok('storage_izin', 'storage/ dapat ditulis proses web.')
            : self::gagal('storage_izin', 'storage/ tidak dapat ditulis.', 'chown -R deploy:www-data storage && chmod -R ug+rwX storage.');

        $hasil[] = ! empty($k['cache_tertulis'])
            ? self::ok('cache_izin', 'bootstrap/cache/ dapat ditulis.')
            : self::gagal('cache_izin', 'bootstrap/cache/ tidak dapat ditulis.', 'chown -R deploy:www-data bootstrap/cache && chmod -R ug+rwX bootstrap/cache.');

        // --- Backup ----------------------------------------------------------
        $dump = trim((string) ($k['mysqldump'] ?? 'mysqldump'));
        $dumpLokal = str_contains($dump, '/') || str_contains($dump, '\\');
        if ($dump === '') {
            $hasil[] = self::gagal('mysqldump', 'MYSQLDUMP_PATH kosong.', 'Set MYSQLDUMP_PATH=mysqldump (pastikan ada di PATH) atau path lengkap.');
        } elseif ($dumpLokal && ! is_file($dump)) {
            $hasil[] = self::gagal('mysqldump', "Berkas mysqldump tidak ditemukan: {$dump}.", 'Pasang mariadb-client atau perbaiki MYSQLDUMP_PATH.');
        } else {
            $hasil[] = self::ok('mysqldump', $dumpLokal ? 'Berkas mysqldump ditemukan.' : 'mysqldump diandalkan dari PATH.');
        }

        $salinanKedua = trim((string) ($k['backup_secondary'] ?? ''));
        $driverSalinan = (string) ($k['backup_secondary_driver'] ?? '');
        $rootSalinan = (string) ($k['backup_secondary_root'] ?? '');
        $osKeluarga = (string) ($k['os_family'] ?? PHP_OS_FAMILY);
        $kredensialSalinan = ! empty($k['backup_secondary_kredensial']);

        if ($salinanKedua === '') {
            $hasil[] = self::peringatan(
                'backup_luar',
                'BACKUP_SECONDARY_DISK kosong: backup hanya ada di VPS yang sama.',
                'Aktifkan snapshot penyedia atau disk s3/R2, lalu uji restore.',
            );
        } elseif ($driverSalinan === 's3' && ! $kredensialSalinan) {
            $hasil[] = self::gagal(
                'backup_luar',
                "Disk {$salinanKedua} memakai driver s3 tetapi AWS_ACCESS_KEY_ID/AWS_BUCKET belum lengkap.",
                'Lengkapi kredensial S3-compatible (R2/B2/Wasabi) atau kosongkan BACKUP_SECONDARY_DISK.',
            );
        } elseif ($driverSalinan === 'local' && $osKeluarga !== 'Windows' && preg_match('#^[A-Za-z]:[\\\\/]#', $rootSalinan) === 1) {
            $hasil[] = self::gagal(
                'backup_luar',
                "Disk {$salinanKedua} memakai path Windows ({$rootSalinan}) yang tidak ada di Linux.",
                'Ganti BACKUP_SALINAN_PATH dengan path Linux yang di-mount, atau pakai disk s3.',
            );
        } else {
            $hasil[] = self::ok('backup_luar', "Salinan kedua aktif: {$salinanKedua} ({$driverSalinan}).");
        }

        if (empty($k['backup_encryption'])) {
            $hasil[] = self::peringatan(
                'backup_enkripsi',
                'Backup tidak dienkripsi: dump berisi PII dan hash sandi.',
                'Set BACKUP_ENCRYPTION_ENABLED=true + BACKUP_ENCRYPTION_KEY, simpan kunci di password manager.',
            );
        } elseif (empty($k['backup_key_ada'])) {
            $hasil[] = self::gagal('backup_enkripsi', 'Enkripsi aktif tetapi BACKUP_ENCRYPTION_KEY kosong.', 'Isi kunci 32+ karakter; tanpa kunci backup gagal.');
        } else {
            $hasil[] = self::ok('backup_enkripsi', 'Backup dienkripsi dan kunci tersedia.');
        }

        // --- Scheduler -------------------------------------------------------
        // Bukti tidak langsung: log:periksa dijadwalkan tiap 15 menit dan
        // menambahkan baris ke berkas ini. Berkas hilang/terlalu lama berarti
        // cron belum berjalan, sehingga backup otomatis juga belum berjalan.
        $terakhir = $k['scheduler_terakhir'] ?? null;
        if ($terakhir === null) {
            $hasil[] = self::peringatan(
                'scheduler',
                'Belum ada bukti scheduler berjalan (log pemantau belum ada).',
                'Pasang cron `* * * * * cd /var/www/orion && php artisan schedule:run`, lalu tunggu 15 menit.',
            );
        } elseif ((time() - (int) $terakhir) > 3 * 3600) {
            $hasil[] = self::peringatan(
                'scheduler',
                'Scheduler terakhir terlihat lebih dari 3 jam lalu.',
                'Periksa cron dan `php artisan schedule:list`.',
            );
        } else {
            $hasil[] = self::ok('scheduler', 'Scheduler berjalan (log pemantau diperbarui).');
        }

        return $hasil;
    }

    /** @param list<array{status: string}> $hasil */
    public static function jumlah(array $hasil): array
    {
        $hitung = ['OK' => 0, 'PERINGATAN' => 0, 'GAGAL' => 0];
        foreach ($hasil as $baris) {
            $hitung[$baris['status']] = ($hitung[$baris['status']] ?? 0) + 1;
        }

        return $hitung;
    }

    /** @return array{kode: string, status: string, temuan: string, tindakan: string} */
    private static function ok(string $kode, string $temuan): array
    {
        return ['kode' => $kode, 'status' => 'OK', 'temuan' => $temuan, 'tindakan' => ''];
    }

    /** @return array{kode: string, status: string, temuan: string, tindakan: string} */
    private static function peringatan(string $kode, string $temuan, string $tindakan): array
    {
        return ['kode' => $kode, 'status' => 'PERINGATAN', 'temuan' => $temuan, 'tindakan' => $tindakan];
    }

    /** @return array{kode: string, status: string, temuan: string, tindakan: string} */
    private static function gagal(string $kode, string $temuan, string $tindakan): array
    {
        return ['kode' => $kode, 'status' => 'GAGAL', 'temuan' => $temuan, 'tindakan' => $tindakan];
    }
}
