<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * CATATAN: TIDAK ada override $baseUrl di sini, dan itu disengaja.
     *
     * Pada Laravel versi yang dipakai proyek ini, test client menyusun URL
     * request lewat MakesHttpRequests::prepareUrlForRequest() yang memanggil
     * url($uri) - bukan $this->baseUrl. Override $baseUrl karena itu tidak
     * berpengaruh apa pun.
     *
     * Yang berbahaya justru sebaliknya: memaksa root URL lewat
     * URL::forceRootUrl() (pernah ada di AppServiceProvider::boot()) membuat
     * setiap request test dijalankan sebagai
     * "http://localhost/grafikaorion/public/", sehingga path info-nya
     * "/grafikaorion/public/" - dan SEMUA test yang memanggil route apa pun
     * berakhir 404.
     *
     * Instalasi subdirektori memang sudah ditangani Laravel sendiri lewat
     * request()->root() yang membaca SCRIPT_NAME Apache.
     */

    /**
     * Nama database yang TIDAK BOLEH PERNAH disentuh oleh test, apa pun konfigurasi.
     *
     * Pengecualian ini sengaja memakai pencocokan substring normalized agar
     * nama seperti 'oriondb', 'oriondb_backup', atau 'OrionDB_2026' tetap
     * tertangkap. Guard sebelumnya hanya cek `str_contains($db,'testing')`,
     * sehingga database bernama 'oriondb_testing_prod' akan lolos.
     */
    private const FORBIDDEN_DB_FRAGMENTS = ['oriondb'];

    protected function setUp(): void
    {
        parent::setUp();

        // public/build tidak di-commit (hasil `npm run build`), jadi runner
        // yang hanya menjalankan PHPUnit - termasuk CI - tidak punya
        // manifest Vite. Tanpa ini setiap view ber-@vite melempar
        // ViteManifestNotFoundException dan test status 200 berubah 500.
        // Yang diuji adalah perilaku aplikasi, bukan hasil kompilasi aset;
        // kelengkapan manifest tetap dijaga job "Frontend build" di CI.
        $this->withoutVite();

        // Skenario uji = toko BUKA. Migrasi menanam jam_kerja Minggu=libur,
        // jadi suite yang kebetulan jalan di hari libur membuat transaksi
        // baru ditolak di mana-mana (KasSesiService/JamKerjaService) —
        // ratusan tes gagal hanya karena kalender. Bila hari ini tertutup,
        // geser jam tes ke hari buka berikutnya pukul 09:00. Sengaja JANGAN
        // mengubah baris jam_kerja: KasSesiTest menulis tanggal Minggu
        // secara eksplisit untuk menguji blokir libur, dan baris hari itu
        // harus tetap tertutup. Pada hari buka tidak ada perubahan sama
        // sekali terhadap perilaku suite.
        try {
            \Carbon\Carbon::setTestNow();

            if (\Illuminate\Support\Facades\Schema::hasTable('jam_kerja')) {
                $percobaan = 0;
                while ($percobaan < 8 && \App\Services\JamKerjaService::alasanTutup() !== null) {
                    \Carbon\Carbon::setTestNow(now()->addDay()->startOfDay()->addHours(9));
                    $percobaan++;
                }
            }
        } catch (\Throwable) {
            // Unit test tanpa database ter-migrasi: tidak ada kalender untuk digeser.
        }
    }

    public function createApplication()
    {
        // Dotenv (ServerConstAdapter) membaca $_SERVER lebih dulu daripada $_ENV.
        // phpunit.xml mengisi $_ENV, tetapi bila shell/CI punya APP_LOCALE=en,
        // nilai $_SERVER itu yang menang. Suite ini menguji teks validasi
        // Bahasa Indonesia, jadi locale harus dipatikan sebelum app boot.
        $_SERVER['APP_LOCALE'] = 'id';
        $_ENV['APP_LOCALE'] = 'id';
        putenv('APP_LOCALE=id');

        $app = parent::createApplication();

        $config = $app['config'];
        $connection = $config->get('database.default');
        $db = (string) $config->get("database.connections.{$connection}.database");

        $this->guardAgainstProductionDatabase($db);

        // SELURUH test suite berjalan dengan tema orion-classic (default),
        // TIDAK PERNAH membaca storage/app/system/brand-theme.json (berkas itu
        // adalah pengaturan tema AKTIF produksi - mengubahnya selama test
        // membuat seluruh assert yang menulis ekspektasi orion-classic gagal,
        // dan berisiko menulis ke berkas produksi). Tema lain diuji lewat
        // injeksi instance secara eksplisit (lihat TemaPremiumTest).
        $app->instance(
            \App\Services\BrandThemeService::class,
            new \App\Services\BrandThemeService(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oratron-default-theme-' . bin2hex(random_bytes(4)) . '.json'),
        );

        return $app;
    }

    /**
     * Rekening bank tujuan untuk test pembayaran Transfer.
     *
     * KasirController sekarang menolak Transfer tanpa id_bank yang terdaftar,
     * jadi semua test yang menembak /kasir/proses-bayar dengan Transfer wajib
     * memakai helper ini.
     */
    protected function bankUji(): int
    {
        $id = \Illuminate\Support\Facades\DB::table('bank_perusahaan')->value('id_bank');
        if ($id) {
            return (int) $id;
        }

        return (int) \Illuminate\Support\Facades\DB::table('bank_perusahaan')->insertGetId([
            'nama_bank' => 'Bank Uji',
            'nomor_rekening' => '0001234567',
            'atas_nama' => 'Orion Uji',
        ]);
    }

    /**
     * Berhenti sebelum satu query pun dijalankan bila target database tidak aman.
     *
     * Aturan:
     *  - nama wajib mengandung 'testing', tepat 'test' (schema sekali-pakai
     *    bawaan MySQL/MariaDB, untuk mesin tanpa hak CREATE DATABASE), atau
     *    :memory:
     *  - nama wajib TIDAK mengandung salah satu fragmen terlarang
     *  - nama wajib bukan kosong
     */
    private function guardAgainstProductionDatabase(string $db): void
    {
        if ($db === ':memory:') {
            return;
        }

        if (trim($db) === '') {
            $this->bail('nama database kosong');
        }

        $normalized = mb_strtolower($db);

        foreach (self::FORBIDDEN_DB_FRAGMENTS as $forbidden) {
            if (str_contains($normalized, $forbidden)) {
                $this->bail(
                    "nama database '{$db}' mengandung '{$forbidden}' "
                    . "- ini database operasional dan DILARANG disentuh oleh test"
                );
            }
        }

        if ($normalized !== 'test' && ! str_contains($normalized, 'testing')) {
            $this->bail(
                "nama database '{$db}' tidak mengandung 'testing'. "
                . 'Kemungkinan konfigurasi ter-cache. Jalankan: php artisan config:clear'
            );
        }
    }

    /**
     * Hentikan seluruh proses test dengan pesan yang bisa ditindaklanjuti.
     */
    private function bail(string $reason): void
    {
        fwrite(STDERR, "\n");
        fwrite(STDERR, "=========================================================\n");
        fwrite(STDERR, " TEST DIBATALKAN - KEAMANAN DATABASE\n");
        fwrite(STDERR, "---------------------------------------------------------\n");
        fwrite(STDERR, " {$reason}\n");
        fwrite(STDERR, "=========================================================\n\n");
        exit(1);
    }
}
