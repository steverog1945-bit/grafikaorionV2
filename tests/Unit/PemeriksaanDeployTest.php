<?php

namespace Tests\Unit;

use App\Support\PemeriksaanDeploy;
use PHPUnit\Framework\TestCase;

/**
 * Aturan kesiapan deploy diuji sebagai fungsi murni: tidak boot Laravel,
 * tidak membaca .env, tidak menyentuh database.
 */
class PemeriksaanDeployTest extends TestCase
{
    public function test_konteks_sehat_tidak_menghasilkan_gagal(): void
    {
        $hasil = PemeriksaanDeploy::periksa($this->konteksSehat());

        $this->assertSame(0, PemeriksaanDeploy::jumlah($hasil)['GAGAL'], $this->ringkas($hasil));
    }

    public function test_app_debug_aktif_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['app_debug' => true] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'app_debug')['status']);
    }

    public function test_app_key_kosong_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['app_key' => ''] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'app_key')['status']);
    }

    public function test_database_bawaan_laravel_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['db_database' => 'laravel'] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'db')['status']);
    }

    public function test_sandi_database_kosong_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['db_password_ada' => false] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'db')['status']);
    }

    public function test_user_root_hanya_peringatan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['db_username' => 'root'] + $this->konteksSehat());

        $this->assertSame('PERINGATAN', $this->cari($hasil, 'db')['status']);
    }

    public function test_aset_vite_hilang_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['manifest_ada' => false] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'aset')['status']);
    }

    public function test_tautan_storage_hilang_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['storage_link_ada' => false] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'storage_link')['status']);
    }

    public function test_php_di_bawah_82_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['php_version' => '8.1.20'] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'php')['status']);
    }

    public function test_ekstensi_wajib_hilang_digagalkan(): void
    {
        $konteks = $this->konteksSehat();
        $konteks['ekstensi']['pdo_mysql'] = false;

        $hasil = PemeriksaanDeploy::periksa($konteks);

        $this->assertSame('GAGAL', $this->cari($hasil, 'ekstensi')['status']);
        $this->assertStringContainsString('pdo_mysql', $this->cari($hasil, 'ekstensi')['temuan']);
    }

    public function test_tanpa_salinan_backup_luar_hanya_peringatan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['backup_secondary' => ''] + $this->konteksSehat());

        $this->assertSame('PERINGATAN', $this->cari($hasil, 'backup_luar')['status']);
    }

    public function test_salinan_backup_path_windows_di_linux_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa([
            'backup_secondary' => 'salinan_backup',
            'backup_secondary_driver' => 'local',
            'backup_secondary_root' => 'D:/BackupERP',
            'os_family' => 'Linux',
        ] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'backup_luar')['status']);
    }

    public function test_salinan_backup_s3_tanpa_kredensial_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa([
            'backup_secondary' => 's3',
            'backup_secondary_driver' => 's3',
            'backup_secondary_kredensial' => false,
        ] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'backup_luar')['status']);
    }

    public function test_enkripsi_backup_tanpa_kunci_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa([
            'backup_encryption' => true,
            'backup_key_ada' => false,
        ] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'backup_enkripsi')['status']);
    }

    public function test_http_di_produksi_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa([
            'app_url' => 'http://erp.oriongrafika.co.id',
            'session_secure' => false,
        ] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'app_url')['status']);
    }

    public function test_placeholder_template_digagalkan(): void
    {
        $hasil = PemeriksaanDeploy::periksa([
            'app_url' => 'https://erp.ganti-domain-anda.com',
            'db_database' => 'ganti_nama_database',
        ] + $this->konteksSehat());

        $this->assertSame('GAGAL', $this->cari($hasil, 'app_url')['status']);
        $this->assertSame('GAGAL', $this->cari($hasil, 'db')['status']);
    }

    public function test_scheduler_belum_terbukti_hanya_peringatan(): void
    {
        $hasil = PemeriksaanDeploy::periksa(['scheduler_terakhir' => null] + $this->konteksSehat());

        $this->assertSame('PERINGATAN', $this->cari($hasil, 'scheduler')['status']);
    }

    /** @return array<string, mixed> */
    private function konteksSehat(): array
    {
        return [
            'php_version' => '8.3.6',
            'ekstensi' => array_fill_keys(PemeriksaanDeploy::WAJIB_EKSTENSI, true),
            'app_env' => 'production',
            'app_debug' => false,
            'app_key' => 'base64:' . str_repeat('a', 44),
            'app_url' => 'https://erp.oriongrafika.co.id',
            'session_secure' => true,
            'db_connection' => 'mysql',
            'db_database' => 'basis_erp',
            'db_username' => 'orion',
            'db_password_ada' => true,
            'cache_store' => 'database',
            'log_channel' => 'daily',
            'log_level' => 'warning',
            'queue_connection' => 'database',
            'manifest_ada' => true,
            'storage_link_ada' => true,
            'storage_tertulis' => true,
            'cache_tertulis' => true,
            'mysqldump' => 'mysqldump',
            'backup_secondary' => 's3',
            'backup_secondary_driver' => 's3',
            'backup_secondary_root' => '',
            'backup_secondary_kredensial' => true,
            'os_family' => 'Linux',
            'backup_encryption' => true,
            'backup_key_ada' => true,
            'scheduler_terakhir' => time() - 60,
        ];
    }

    /** @param list<array{kode: string}> $hasil */
    private function cari(array $hasil, string $kode): array
    {
        foreach ($hasil as $baris) {
            if ($baris['kode'] === $kode) {
                return $baris;
            }
        }

        $this->fail("Pemeriksaan '{$kode}' tidak ditemukan.");
    }

    /** @param list<array{kode: string, status: string, temuan: string}> $hasil */
    private function ringkas(array $hasil): string
    {
        return implode("\n", array_map(
            fn (array $b) => "{$b['status']} {$b['kode']}: {$b['temuan']}",
            array_filter($hasil, fn (array $b) => $b['status'] !== 'OK'),
        ));
    }
}

