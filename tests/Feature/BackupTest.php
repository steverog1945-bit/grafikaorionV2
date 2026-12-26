<?php

namespace Tests\Feature;

use App\Models\BackupLog;
use App\Models\Role;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tempDir = null;

    protected function setUp(): void
    {
        parent::setUp();

        // BackupService memanggil biner mysqldump. Di mesin tanpa MySQL CLI
        // (CI runner, workstation without client) test ini tidak relevan;
        // dilewati bersih supaya suite tetap hijau.
        $probe = [];
        $kodeKeluar = 1;
        @exec('mysqldump --version 2>&1', $probe, $kodeKeluar);
        $teksProbe = implode(' ', $probe);
        if ($kodeKeluar !== 0 || !preg_match('/mysqldump\s+Ver/i', $teksProbe)) {
            $this->markTestSkipped('mysqldump tidak tersedia di PATH environment ini.');
        }

        // Isolasi dari storage/app/backups asli supaya test tidak
        // menumpuk/menghapus file backup sungguhan.
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'percetakan_test_backups_' . uniqid();
        Config::set('backup.disk_path', $this->tempDir);

        // Suite harus deterministik terhadap .env mesin: test di bawah menguji
        // dump polos. Mode terenkripsi diuji khusus pada
        // test_backup_terenkripsi_format_jla2_dan_lolos_verifikasi.
        Config::set('backup.encryption', false);
        Config::set('backup.encryption_key', null);
    }

    protected function tearDown(): void
    {
        if ($this->tempDir !== null && is_dir($this->tempDir)) {
            $this->hapusDirekori($this->tempDir);
        }

        parent::tearDown();
    }

    private function hapusDirekori(string $dir): void
    {
        foreach (glob($dir . '/*/*') ?: [] as $f) {
            @unlink($f);
        }
        foreach (glob($dir . '/*') ?: [] as $d) {
            if (is_dir($d)) @rmdir($d);
        }
        @rmdir($dir);
    }

    private function admin(): User
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        return User::factory()->create(['id_role' => $role->id_role]);
    }

    public function test_run_menghasilkan_file_dump_dan_log_sukses(): void
    {
        $log = BackupService::run('manual');

        $this->assertEquals('Sukses', $log->status);
        $this->assertNotNull($log->file_path);
        $this->assertFileExists($log->file_path);
        $this->assertGreaterThan(0, $log->ukuran_bytes);

        // CI memakai klien mysqldump MySQL 8 (header "-- MySQL dump"), mesin
        // lokal memakai MariaDB (header "-- MariaDB dump"). Keduanya valid.
        $dump = file_get_contents($log->file_path);
        $this->assertTrue(
            str_contains($dump, '-- MySQL dump') || str_contains($dump, '-- MariaDB dump'),
            'File dump harus berasal dari mysqldump MySQL atau MariaDB.'
        );
    }

    public function test_retensi_menghapus_file_lama_melebihi_batas(): void
    {
        Config::set('backup.retention.manual', 2);

        BackupService::run('manual');
        BackupService::run('manual');
        BackupService::run('manual');

        $files = array_merge(
            glob($this->tempDir . '/manual/*.sql') ?: [],
            glob($this->tempDir . '/manual/*.sql.enc') ?: []
        );
        $this->assertCount(2, $files);
    }

    public function test_backup_terenkripsi_format_jla2_dan_lolos_verifikasi(): void
    {
        Config::set('backup.encryption', true);
        Config::set('backup.encryption_key', base64_encode(random_bytes(32)));

        $log = BackupService::run('manual');

        $this->assertEquals('Sukses', $log->status);
        $this->assertStringEndsWith('.sql.enc', (string) $log->file_path);
        $this->assertEquals('JLA2', substr((string) file_get_contents($log->file_path, false, null, 0, 4), 0, 4));

        $verifikasi = BackupService::verifikasi($log->fresh());
        $this->assertTrue($verifikasi['ok'], $verifikasi['pesan'] ?? '');
    }

    public function test_command_backup_run_tipe_tidak_valid_gagal(): void
    {
        $exitCode = Artisan::call('backup:run', ['tipe' => 'ngawur']);
        $this->assertEquals(1, $exitCode);
    }

    public function test_command_backup_run_sukses(): void
    {
        $exitCode = Artisan::call('backup:run', ['tipe' => 'manual']);
        $this->assertEquals(0, $exitCode);
        $this->assertDatabaseHas('backup_logs', ['tipe' => 'manual', 'status' => 'Sukses']);
    }

    public function test_administrator_bisa_akses_halaman_backup(): void
    {
        $response = $this->actingAs($this->admin())->get('/backup');
        $response->assertOk();
        $response->assertSee('Backup');
    }

    public function test_bukan_administrator_tidak_bisa_akses_halaman_backup(): void
    {
        $roleKasir = Role::factory()->create(['nama_role' => 'Kasir']);
        $kasir = User::factory()->create(['id_role' => $roleKasir->id_role]);

        $response = $this->actingAs($kasir)->get('/backup');
        $response->assertForbidden();
    }

    public function test_jalankan_backup_manual_lewat_halaman(): void
    {
        $response = $this->actingAs($this->admin())->post('/backup/jalankan');

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('backup_logs', ['tipe' => 'manual', 'status' => 'Sukses']);
    }

    public function test_terakhir_per_tipe_tidak_tertukar_log_lama_ber_started_at_baru(): void
    {
        // Kasus nyata 13 Nov 2026: skrip rekonsiliasi sekali-jalan menulis
        // ulang started_at log lama (berkas sudah rotasi dari proyek lama)
        // menjadi waktu skrip berjalan dan menandainya Gagal. Log Sukses yang
        // sebenarnya lebih baru (id lebih besar) started_at-nya justru lebih
        // lama. "Terakhir" harus dipilih dari id, bukan started_at.
        $gagalLama = BackupLog::create([
            'tipe' => 'daily', 'status' => 'Gagal',
            'started_at' => '2026-11-13 17:38:30', 'finished_at' => '2026-10-15 01:00:01',
            'file_path' => 'C:/proyek-lama/backup_daily_20261015_010000.sql',
            'pesan_error' => 'File backup tidak ada di disk (rotasi retention / direktori proyek lama sudah tidak ada).',
        ]);
        $suksesBaru = BackupLog::create([
            'tipe' => 'daily', 'status' => 'Sukses',
            'started_at' => '2026-11-09 01:00:00', 'finished_at' => '2026-11-09 01:00:01',
            'file_path' => $this->tempDir . '/daily/backup_daily_20261109_010000.sql.enc',
        ]);
        $this->assertGreaterThan($gagalLama->id, $suksesBaru->id);

        $response = $this->actingAs($this->admin())->get('/backup');
        $response->assertOk();
        $this->assertTrue(
            $response->viewData('terakhirPerTipe')['daily']->is($suksesBaru),
            'Daily terakhir harus log Sukses terbaru (id terbesar), bukan log Gagal lama ber-started_at palsu.'
        );
        $this->assertTrue(
            $response->viewData('riwayat')->first()->is($suksesBaru),
            'Riwayat harus terurut id menurun.'
        );

        $hasil = BackupService::verifikasiTerbaru('daily');
        $this->assertStringContainsString('20261109_010000', (string) ($hasil[0]['file'] ?? ''));
    }

    public function test_verifikasi_menemukan_tabel_melewati_batas_satu_megabyte_pertama(): void
    {
        // Kasus nyata: CREATE TABLE `bahan_baku` pada dump V2 berada di offset
        // ~4,3 MB. Pemeriksaan lama hanya membaca 1 MB pertama sehingga
        // backup:verify melaporkan GAGAL untuk berkas yang utuh.
        $key = random_bytes(32);
        @mkdir($this->tempDir . '/daily', 0755, true);
        $plain = $this->tempDir . '/daily/sumber.sql';
        $enc = $this->tempDir . '/daily/backup_daily_uji.sql.enc';
        $sql = "CREATE TABLE `transaksi` (id INT);\n"
            . str_repeat("-- baris pengisi dump\n", 60000) // >1 MB sebelum tabel berikut
            . "CREATE TABLE `bahan_baku` (id INT);\nCREATE TABLE `users` (id INT);\n";
        file_put_contents($plain, $sql);
        $this->assertGreaterThan(1024 * 1024, strlen($sql));

        $m = new \ReflectionMethod(BackupService::class, 'enkripsiBerkas');
        $m->setAccessible(true);
        $m->invoke(null, $plain, $enc, $key);
        @unlink($plain);

        Config::set('backup.encryption', true);
        Config::set('backup.encryption_key', base64_encode($key));

        $log = BackupLog::create([
            'tipe' => 'daily', 'status' => 'Sukses',
            'started_at' => now(), 'finished_at' => now(),
            'file_path' => $enc, 'ukuran_bytes' => filesize($enc),
        ]);

        $verifikasi = BackupService::verifikasi($log->fresh());
        $this->assertTrue($verifikasi['cek']['Berisi tabel `bahan_baku`'] ?? false);
        $this->assertTrue($verifikasi['ok'], $verifikasi['pesan'] ?? '');
    }
}
