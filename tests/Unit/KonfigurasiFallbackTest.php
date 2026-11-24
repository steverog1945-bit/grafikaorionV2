<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Menjalankan gate konfigurasi sesi/cache (tests/php/konfigurasi-fallback.php)
 * sebagai proses PHP terpisah. Gate memastikan fallback `file` aktif hanya
 * saat env DB kosong atau masih nilai bawaan `laravel`/`root`, dan tidak
 * mengubah environment yang sehat.
 *
 * Tidak menyentuh .env, database, atau container Laravel.
 */
class KonfigurasiFallbackTest extends TestCase
{
    public function test_fallback_sesi_dan_cache_hanya_untuk_konfigurasi_db_tidak_valid(): void
    {
        $script = dirname(__DIR__, 2) . '/tests/php/konfigurasi-fallback.php';
        $this->assertFileExists($script, 'Gate konfigurasi fallback tidak ditemukan.');

        $keluaran = [];
        $kode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $keluaran, $kode);

        $teks = implode(PHP_EOL, $keluaran);

        $this->assertSame(0, $kode, "Gate konfigurasi fallback GAGAL:\n" . $teks);
        $this->assertStringContainsString('HASIL: PASS', $teks, $teks);
    }

    public function test_bootstrap_mematikan_adapter_putenv_yang_bocor_antar_request(): void
    {
        $bootstrap = dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->assertFileExists($bootstrap);

        $sumber = (string) file_get_contents($bootstrap);

        $this->assertStringContainsString('use Illuminate\Support\Env;', $sumber);
        $this->assertStringContainsString('Env::disablePutenv();', $sumber);
    }
}
