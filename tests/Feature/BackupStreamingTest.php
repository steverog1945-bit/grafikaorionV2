<?php

namespace Tests\Feature;

use App\Services\BackupService;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Enkripsi backup JLA2 bekerja per potongan (tanpa memuat dump utuh ke memori). Dump database besar
 * (~1,5 GB) sebelumnya mematikan proses dengan "Allowed memory size exhausted".
 */
class BackupStreamingTest extends TestCase
{
    private function enkripsi(string $src, string $dst, string $key): void
    {
        $m = new ReflectionMethod(BackupService::class, 'enkripsiBerkas');
        $m->setAccessible(true);
        $m->invoke(null, $src, $dst, $key);
    }

    public function test_roundtrip_beberapa_potongan_identik(): void
    {
        $dir = sys_get_temp_dir() . '/bk_' . uniqid();
        mkdir($dir);
        $key = random_bytes(32);
        // 9 MB > 2 potongan (4 MB) supaya jalur multi-potongan teruji.
        file_put_contents($dir . '/a.sql', random_bytes(9 * 1024 * 1024));

        $this->enkripsi($dir . '/a.sql', $dir . '/a.enc', $key);
        BackupService::dekripsiBerkas($dir . '/a.enc', $dir . '/b.sql', $key);

        $this->assertSame('JLA2', file_get_contents($dir . '/a.enc', false, null, 0, 4));
        $this->assertSame(md5_file($dir . '/a.sql'), md5_file($dir . '/b.sql'));
    }

    public function test_berkas_dimanipulasi_atau_kunci_salah_ditolak(): void
    {
        $dir = sys_get_temp_dir() . '/bk_' . uniqid();
        mkdir($dir);
        $key = random_bytes(32);
        file_put_contents($dir . '/a.sql', str_repeat('INSERT INTO x VALUES (1);', 1000));
        $this->enkripsi($dir . '/a.sql', $dir . '/a.enc', $key);

        $rusak = file_get_contents($dir . '/a.enc');
        $rusak[100] = $rusak[100] === "\x00" ? "\x01" : "\x00";
        file_put_contents($dir . '/rusak.enc', $rusak);

        $this->expectException(\RuntimeException::class);
        BackupService::dekripsiBerkas($dir . '/rusak.enc', $dir . '/out.sql', $key);
    }

    public function test_berkas_terpotong_ditolak(): void
    {
        $dir = sys_get_temp_dir() . '/bk_' . uniqid();
        mkdir($dir);
        $key = random_bytes(32);
        file_put_contents($dir . '/a.sql', random_bytes(5000));
        $this->enkripsi($dir . '/a.sql', $dir . '/a.enc', $key);
        file_put_contents($dir . '/t.enc', substr(file_get_contents($dir . '/a.enc'), 0, -50));

        $this->expectException(\RuntimeException::class);
        BackupService::dekripsiBerkas($dir . '/t.enc', $dir . '/out.sql', $key);
    }

    public function test_verifikasi_mengenali_backup_jla2_dan_menolak_kunci_salah(): void
    {
        $dir = sys_get_temp_dir() . '/bk_' . uniqid();
        mkdir($dir);
        $key = random_bytes(32);
        $sql = "CREATE TABLE `transaksi` (id INT);\nCREATE TABLE `bahan_baku` (id INT);\nCREATE TABLE `users` (id INT);\n";
        file_put_contents($dir . '/a.sql', $sql);
        $this->enkripsi($dir . '/a.sql', $dir . '/a.enc', $key);

        config([
            'backup.encryption' => true,
            'backup.encryption_key' => base64_encode($key),
        ]);

        $m = new ReflectionMethod(BackupService::class, 'isiUntukVerifikasi');
        $m->setAccessible(true);
        $head = $m->invoke(null, $dir . '/a.enc');

        $this->assertIsString($head);
        $this->assertStringContainsString('CREATE TABLE', $head);
        $this->assertStringContainsString('`transaksi`', $head);

        // Kunci salah tidak boleh melempar exception ke command verifikasi.
        config(['backup.encryption_key' => base64_encode(random_bytes(32))]);
        $this->assertFalse($m->invoke(null, $dir . '/a.enc'));
    }
}
