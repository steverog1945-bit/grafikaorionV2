<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use PDO;
use Tests\TestCase;

class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tempDir = null;
    private array $databaseUji = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'percetakan_test_restore_' . uniqid();
        mkdir($this->tempDir, 0755, true);
        Config::set('backup.disk_path', $this->tempDir);
        Config::set('backup.encryption', false);
        Config::set('backup.encryption_key', null);
        $mysqlExe = 'C:\\xampp\\mysql\\bin\\mysql.exe';
        Config::set('backup.mysql_path', is_file($mysqlExe) ? $mysqlExe : 'mysql');
    }

    protected function tearDown(): void
    {
        $aktif = (string) config('database.connections.mysql.database');
        foreach ($this->databaseUji as $db) {
            // Pengaman tes: JANGAN PERNAH men-drop database aktif uji, apa pun target tes.
            if ($db === $aktif) {
                continue;
            }
            try {
                $this->pdo()->exec('DROP DATABASE IF EXISTS `' . $db . '`');
            } catch (\Throwable $e) {
                // abaikan: pembersihan terbaik semampu tes
            }
        }
        if ($this->tempDir !== null && is_dir($this->tempDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->tempDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    private function pdo(): PDO
    {
        return new PDO('mysql:host=127.0.0.1;port=3307', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function databaseAda(string $nama): bool
    {
        $st = $this->pdo()->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
        $st->execute([$nama]);

        return (int) $st->fetchColumn() > 0;
    }

    private function admin(): User
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        return User::factory()->create(['id_role' => $role->id_role]);
    }

    private function sqlContoh(string $extra = ''): string
    {
        return "-- MariaDB dump\n"
            . str_repeat("-- pengisi agar melewati satu kilobyte\n", 40)
            . "CREATE TABLE `users` (id INT PRIMARY KEY, username VARCHAR(50));\n"
            . "INSERT INTO `users` VALUES (1,'uji');\n"
            . "CREATE TABLE `transaksi` (id INT PRIMARY KEY);\n"
            . "CREATE TABLE `bahan_baku` (id INT PRIMARY KEY);\n"
            . $extra;
    }

    private function unggahPlain(User $user, string $target, string $isi, string $nama = 'dump.sql'): \Illuminate\Testing\TestResponse
    {
        $this->databaseUji[] = $target;

        return $this->actingAs($user)->post('/backup/restore', [
            'sumber' => 'unggahan',
            'berkas' => UploadedFile::fake()->createWithContent($nama, $isi),
            'target_database' => $target,
            'konfirmasi' => $target,
        ]);
    }

    public function test_admin_bisa_restore_unggahan_sql_ke_database_baru(): void
    {
        $response = $this->unggahPlain($this->admin(), 'orion_restore_uji1', $this->sqlContoh());
        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertTrue($this->databaseAda('orion_restore_uji1'));

        $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=orion_restore_uji1', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->assertEquals(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function test_admin_bisa_restore_unggahan_terenkripsi_jla2(): void
    {
        $key = random_bytes(32);
        $plain = $this->tempDir . '/sumber.sql';
        $enc = $this->tempDir . '/backup.sql.enc';
        file_put_contents($plain, $this->sqlContoh());
        $m = new \ReflectionMethod(BackupService::class, 'enkripsiBerkas');
        $m->setAccessible(true);
        $m->invoke(null, $plain, $enc, $key);
        Config::set('backup.encryption', true);
        Config::set('backup.encryption_key', base64_encode($key));

        $this->databaseUji[] = 'orion_restore_uji2';
        $response = $this->actingAs($this->admin())->post('/backup/restore', [
            'sumber' => 'unggahan',
            'berkas' => UploadedFile::fake()->createWithContent('backup.sql.enc', (string) file_get_contents($enc)),
            'target_database' => 'orion_restore_uji2',
            'konfirmasi' => 'orion_restore_uji2',
        ]);
        $response->assertSessionHas('success');
        $this->assertTrue($this->databaseAda('orion_restore_uji2'));
    }

    public function test_bukan_administrator_ditolak(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Kasir']);
        $kasir = User::factory()->create(['id_role' => $role->id_role]);

        $this->unggahPlain($kasir, 'orion_restore_uji3', $this->sqlContoh())->assertForbidden();
        $this->assertFalse($this->databaseAda('orion_restore_uji3'));
    }

    public function test_berkas_php_ditolak_dan_tidak_membuat_database(): void
    {
        $response = $this->unggahPlain($this->admin(), 'orion_restore_uji4', "<?php system(\$_GET['x']); ?>", 'shell.php');
        $response->assertSessionHas('error');
        $this->assertFalse($this->databaseAda('orion_restore_uji4'));
    }

    public function test_sql_berisi_drop_database_ditolak(): void
    {
        $response = $this->unggahPlain($this->admin(), 'orion_restore_uji5', $this->sqlContoh("\nDROP DATABASE oriondb;\n"));
        $response->assertSessionHas('error');
        $this->assertFalse($this->databaseAda('orion_restore_uji5'));
    }

    public function test_sql_polyglot_php_ditolak(): void
    {
        $response = $this->unggahPlain($this->admin(), 'orion_restore_uji6', $this->sqlContoh("\n<?php echo 1;\n"));
        $response->assertSessionHas('error');
        $this->assertFalse($this->databaseAda('orion_restore_uji6'));
    }

    public function test_restore_ke_database_aktif_tanpa_centang_timpa_ditolak(): void
    {
        $aktif = (string) config('database.connections.mysql.database');
        $response = $this->unggahPlain($this->admin(), $aktif, $this->sqlContoh());
        $response->assertSessionHas('error');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'), 'Database aktif tidak boleh tersentuh.');
    }

    public function test_konfirmasi_harus_sama_dengan_target(): void
    {
        $this->databaseUji[] = 'orion_restore_uji7';
        $response = $this->actingAs($this->admin())->post('/backup/restore', [
            'sumber' => 'unggahan',
            'berkas' => UploadedFile::fake()->createWithContent('dump.sql', $this->sqlContoh()),
            'target_database' => 'orion_restore_uji7',
            'konfirmasi' => 'nama_lain',
        ]);
        $response->assertSessionHasErrors('konfirmasi');
        $this->assertFalse($this->databaseAda('orion_restore_uji7'));
    }
}
