<?php

namespace App\Console\Commands;

use App\Support\PemeriksaanDeploy;
use Illuminate\Console\Command;

/**
 * Periksa kesiapan server sebelum aplikasi dibuka untuk pengguna.
 *
 *   php artisan deploy:periksa
 *   php artisan deploy:periksa --json
 *   php artisan deploy:periksa --ketat     # PERINGATAN ikut menggagalkan (gate rilis)
 *
 * Perintah ini TIDAK membuka koneksi database dan TIDAK menulis apa pun.
 * Ia hanya membaca konfigurasi efektif, keberadaan aset, izin folder, dan
 * bukti scheduler. Aman dijalankan di server produksi sebelum GO.
 */
class DeployPeriksaCommand extends Command
{
    protected $signature = 'deploy:periksa
        {--json : Keluarkan hasil sebagai JSON}
        {--ketat : Perlakukan PERINGATAN sebagai kegagalan}';

    protected $description = 'Periksa kesiapan deploy VPS tanpa menyentuh database';

    public function handle(): int
    {
        $hasil = PemeriksaanDeploy::periksa($this->konteks());
        $jumlah = PemeriksaanDeploy::jumlah($hasil);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'ringkasan' => $jumlah,
                'hasil' => $hasil,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->newLine();
            $this->line('  ORION GRAFIKA — PEMERIKSAAN KESIAPAN DEPLOY');
            $this->newLine();
            $this->table(
                ['Kode', 'Status', 'Temuan', 'Tindakan'],
                array_map(fn (array $b) => [$b['kode'], $b['status'], $b['temuan'], $b['tindakan']], $hasil),
            );
            $this->line("  OK: {$jumlah['OK']}   PERINGATAN: {$jumlah['PERINGATAN']}   GAGAL: {$jumlah['GAGAL']}");
            $this->newLine();
        }

        if ($jumlah['GAGAL'] > 0) {
            return self::FAILURE;
        }

        if ($this->option('ketat') && $jumlah['PERINGATAN'] > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Kumpulkan fakta lingkungan. Nilai rahasia hanya disimpan sebagai boolean.
     *
     * @return array<string, mixed>
     */
    private function konteks(): array
    {
        $koneksi = (string) config('database.default');
        $kanalLog = (string) config('logging.default');
        $namaDiskBackup = (string) config('backup.secondary_disk');

        $berkasScheduler = storage_path('logs/monitor-log-periksa.log');

        return [
            'php_version' => PHP_VERSION,
            'ekstensi' => array_combine(
                PemeriksaanDeploy::WAJIB_EKSTENSI,
                array_map(static fn (string $e) => extension_loaded($e), PemeriksaanDeploy::WAJIB_EKSTENSI),
            ),
            'app_env' => (string) config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'app_key' => (string) config('app.key'),
            'app_url' => (string) config('app.url'),
            'session_secure' => (bool) config('session.secure'),
            'db_connection' => $koneksi,
            'db_database' => (string) config("database.connections.{$koneksi}.database"),
            'db_username' => (string) config("database.connections.{$koneksi}.username"),
            'db_password_ada' => (string) config("database.connections.{$koneksi}.password") !== '',
            'cache_store' => (string) config('cache.default'),
            'log_channel' => $kanalLog,
            'log_level' => $this->levelLog($kanalLog),
            'queue_connection' => (string) config('queue.default'),
            'manifest_ada' => is_file(public_path('build/manifest.json')),
            'storage_link_ada' => is_dir(public_path('storage')) || is_link(public_path('storage')),
            'storage_tertulis' => is_writable(storage_path()) && is_writable(storage_path('logs')),
            'cache_tertulis' => is_writable(base_path('bootstrap/cache')),
            'mysqldump' => (string) config('backup.mysqldump_path'),
            'backup_secondary' => $namaDiskBackup,
            'backup_secondary_driver' => $namaDiskBackup !== '' ? (string) config("filesystems.disks.{$namaDiskBackup}.driver") : '',
            'backup_secondary_root' => $namaDiskBackup !== '' ? (string) config("filesystems.disks.{$namaDiskBackup}.root") : '',
            'backup_secondary_kredensial' => $namaDiskBackup !== '' && (string) config("filesystems.disks.{$namaDiskBackup}.driver") === 's3'
                ? ((string) config("filesystems.disks.{$namaDiskBackup}.key") !== ''
                    && (string) config("filesystems.disks.{$namaDiskBackup}.secret") !== ''
                    && (string) config("filesystems.disks.{$namaDiskBackup}.bucket") !== '')
                : true,
            'os_family' => PHP_OS_FAMILY,
            'backup_encryption' => (bool) config('backup.encryption'),
            'backup_key_ada' => (string) config('backup.encryption_key') !== '',
            'scheduler_terakhir' => is_file($berkasScheduler) ? filemtime($berkasScheduler) : null,
        ];
    }

    /**
     * LOG_CHANNEL=stack tidak punya level sendiri; ambil dari kanal pertamanya.
     */
    private function levelLog(string $kanal): string
    {
        if ($kanal === 'stack') {
            $kanal = (string) (config('logging.channels.stack.channels')[0] ?? 'single');
        }

        $level = config("logging.channels.{$kanal}.level");

        return $level ? strtolower((string) $level) : 'debug';
    }
}
