<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\BrandThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression shell Tema Premium (18 Nov 2026):
 *  - Premium merender baris kedua + mega menu, TANPA sidebar
 *  - Kasir tidak melihat Data Master Jersey di mana pun; /jersey/master = 403
 *  - Keuangan Jersey & input pesanan TETAP tampil untuk Kasir (keputusan owner)
 *  - Tema klasik tetap memakai sidebar
 *
 * Isolasi: instance BrandThemeService diinjeksikan dengan path TEMPORER,
 * sehingga test TIDAK PERNAH menyentuh storage/app/system/brand-theme.json
 * (berkas itu adalah pengaturan tema AKTIF produksi).
 */
class TemaPremiumTest extends TestCase
{
    use RefreshDatabase;

    private string $temaPath;

    /** Injeksi instance tema dengan berkas temporer (bukan milik aplikasi). */
    private function teman(string $preset): void
    {
        if (! is_dir(dirname($this->temaPath))) {
            mkdir(dirname($this->temaPath), 0700, true);
        }
        file_put_contents($this->temaPath, json_encode(['preset' => $preset]) . PHP_EOL);
        $this->app->instance(BrandThemeService::class, new BrandThemeService($this->temaPath));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->temaPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'brand-theme-test-' . bin2hex(random_bytes(6)) . '.json';
        // Default suite: tema klasik dulu (berkas tidak ada = orion-classic).
        $this->app->instance(BrandThemeService::class, new BrandThemeService($this->temaPath));
    }

    protected function tearDown(): void
    {
        if (is_file($this->temaPath)) {
            unlink($this->temaPath);
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'id_role' => (int) DB::table('roles')->insertGetId(['nama_role' => 'Administrator']),
        ]);
    }

    public function test_shell_premium_administrator_pun_tanpa_sidebar(): void
    {
        $this->teman('premium');
        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        $this->assertStringContainsString('premium-bar2', $body);
        $this->assertStringContainsString('premium-mega', $body);
        $this->assertStringNotContainsString('id="mainSidebar"', $body);
    }

    public function test_shell_command_center_pun_tanpa_sidebar(): void
    {
        $this->teman('command-center');
        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        $this->assertStringContainsString('premium-bar2', $body);
        $this->assertStringContainsString('premium-mega', $body);
        $this->assertStringNotContainsString('id="mainSidebar"', $body);
        $this->assertStringContainsString('data-brand-theme="command-center"', $body);
    }

    public function test_kasir_tidak_melihat_master_jersey_keuangan_tetap_tampil(): void
    {
        $this->teman('premium');
        $roleKasir = (int) DB::table('roles')->insertGetId(['nama_role' => 'Kasir']);
        DB::table('menus')->insertOrIgnore(['id_menu' => 16, 'nama_menu' => 'Kasir', 'url_link' => 'kasir', 'parent_id' => 0]);
        DB::table('menus')->insertOrIgnore(['id_menu' => 38, 'nama_menu' => 'Jersey', 'url_link' => 'jersey/master', 'parent_id' => 0]);
        DB::table('role_permissions')->insert(['id_role' => $roleKasir, 'id_menu' => 16]);
        DB::table('role_permissions')->insert(['id_role' => $roleKasir, 'id_menu' => 38]);
        $kasir = User::factory()->create(['id_role' => $roleKasir]);

        $body = (string) $this->actingAs($kasir)->get('/dashboard')->getContent();
        $this->assertStringContainsString('premium-bar2', $body);
        $this->assertStringNotContainsString('/jersey/master', $body, 'Kasir tidak boleh melihat Data Master Jersey.');
        $this->assertStringContainsString('/jersey/keuangan', $body, 'Keuangan Jersey tetap tampil untuk Kasir (keputusan owner).');
    }

    public function test_kasir_jersey_master_ditolak_langsung(): void
    {
        $this->teman('premium');
        $roleKasir = (int) DB::table('roles')->insertGetId(['nama_role' => 'Kasir']);
        DB::table('menus')->insertOrIgnore(['id_menu' => 38, 'nama_menu' => 'Jersey', 'url_link' => 'jersey/master', 'parent_id' => 0]);
        DB::table('role_permissions')->insert(['id_role' => $roleKasir, 'id_menu' => 38]);
        $kasir = User::factory()->create(['id_role' => $roleKasir]);

        $this->actingAs($kasir)->get('/jersey/master')->assertForbidden();
    }

    public function test_tema_klasik_tetap_memakai_sidebar(): void
    {
        // Berkas tidak dibuat = preset default orion-classic.
        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        $this->assertStringContainsString('id="mainSidebar"', $body, 'Tema non-premium harus tetap memakai sidebar.');
        $this->assertStringNotContainsString('premium-bar2', $body, 'Tema non-premium tidak boleh merender baris kedua premium.');
    }

    public function test_tema_apple_render_tanpa_error(): void
    {
        $this->teman('apple');
        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        $this->assertStringContainsString('data-brand-theme="apple"', $body);
        $this->assertStringContainsString('id="mainSidebar"', $body, 'Tema apple memakai sidebar (pola macOS).');
    }

    /**
     * Regresi "bagian Administrator terasa tertutup" di Tema Premium:
     * tanpa sidebar, mega menu adalah SATU-SATUNYA navigasi (command palette
     * membaca link dari sana). Semua modul yang ada di sidebar harus muncul
     * di mega menu untuk Administrator.
     */
    public function test_admin_premium_melihat_semua_modul_di_mega_menu(): void
    {
        $this->teman('premium');
        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        foreach ([
            '/kartu-stok' => 'Kartu Stok',
            '/monitoring-cetak' => 'Monitoring Cetak',
            '/harga-siap-cetak' => 'Harga File Siap Cetak',
            '/kasir/kelola-kas' => 'Buka/Tutup Kas',
            '/setting-akses' => 'Pengaturan Akses',
            '/pengaturan-tarif-listrik' => 'Tarif Listrik Divisi',
            '/pengaturan-aplikasi/tema' => 'Tema & Tampilan',
            '/pengaturan-aplikasi/topbar' => 'Topbar Premium',
            '/menu-editor' => 'Pengaturan Menu',
            '/setting/landing-page-builder' => 'Landing Page Builder',
            '/log-aplikasi' => 'Log Aplikasi',
            '/postingan' => 'Kelola Postingan',
        ] as $path => $label) {
            $this->assertStringContainsString('href="' . url($path) . '"', $body, "Link {$label} ({$path}) hilang dari mega menu premium.");
        }
    }

    public function test_admin_premium_melihat_menu_kustom(): void
    {
        $this->teman('premium');
        DB::table('menus')->insert([
            'id_menu' => 190, 'nama_menu' => 'Panduan Internal', 'url_link' => '/panduan-internal',
            'parent_id' => 0, 'aktif' => true, 'label_kustom' => 'Panduan Internal', 'urutan' => 1090, 'jenis' => 'kustom',
        ]);

        $body = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();

        $this->assertStringContainsString('Menu Tambahan', $body);
        $this->assertStringContainsString(url('/panduan-internal'), $body);
        $this->assertStringContainsString('Panduan Internal', $body);
    }

    public function test_role_tanpa_izin_tidak_melihat_modul_admin_di_mega(): void
    {
        $this->teman('premium');
        $roleId = (int) DB::table('roles')->insertGetId(['nama_role' => 'Operator Produksi']);
        $user = User::factory()->create(['id_role' => $roleId]);

        $body = (string) $this->actingAs($user)->get('/dashboard')->getContent();

        foreach (['/setting-akses', '/menu-editor', '/landing-page-builder', '/pengaturan-aplikasi/tema', '/backup'] as $path) {
            $this->assertStringNotContainsString('href="' . url($path) . '"', $body, "Role tanpa izin tidak boleh melihat {$path} di mega menu.");
        }
    }

    /**
     * Menu yang dinonaktifkan lewat Pengaturan Menu (menus.aktif = false)
     * tidak boleh mengunci Administrator: sidebar klasik dan mega menu premium
     * tetap menampilkan modulnya, sedangkan role lain dengan hak lihat tetap
     * tidak melihatnya.
     */
    public function test_admin_tetap_melihat_modul_nonaktif_di_sidebar_dan_mega(): void
    {
        DB::table('menus')->updateOrInsert(
            ['id_menu' => 52],
            ['nama_menu' => 'Backup & Recovery', 'url_link' => 'backup', 'parent_id' => 0, 'aktif' => false]
        );

        // Sidebar klasik (tema default).
        $bodyAdmin = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();
        $this->assertStringContainsString('href="' . url('/backup') . '"', $bodyAdmin, 'Administrator tetap harus melihat modul backup walau menus.aktif=false.');

        // Mega menu premium.
        $this->teman('premium');
        $bodyPremium = (string) $this->actingAs($this->admin())->get('/dashboard')->getContent();
        $this->assertStringContainsString('href="' . url('/backup') . '"', $bodyPremium, 'Administrator tetap harus melihat modul backup di mega menu premium.');

        // Role lain dengan hak lihat menu 52 tetap tidak melihat menu yang dinonaktifkan.
        $roleId = (int) DB::table('roles')->insertGetId(['nama_role' => 'Auditor Uji']);
        DB::table('role_permissions')->insert(['id_role' => $roleId, 'id_menu' => 52, 'can_view' => 1]);
        $lain = User::factory()->create(['id_role' => $roleId]);
        $bodyLain = (string) $this->actingAs($lain)->get('/dashboard')->getContent();
        $this->assertStringNotContainsString('href="' . url('/backup') . '"', $bodyLain, 'Role lain tidak boleh melihat menu yang dinonaktifkan.');
    }

    /**
     * Semua menu pengaturan admin harus terbuka untuk Administrator (bukan
     * 403) dan pemeriksaan admin harus seragam: role yang namanya hanya
     * MIRIP (mis. "Administrator Bayangan") tidak boleh dianggap admin.
     */
    public function test_administrator_tidak_tertutup_dari_halaman_pengaturan(): void
    {
        $admin = $this->admin();

        foreach ([
            '/pengaturan-aplikasi',
            '/pengaturan-aplikasi/tema',
            '/pengaturan-aplikasi/topbar',
            '/pengaturan-tarif-listrik',
            '/pengaturan-desainer',
            '/pengaturan-jam-kerja',
            '/menu-editor',
            '/setting-akses',
            '/setting/landing-page-builder',
            '/backup',
            '/log-aplikasi',
            '/log-aktivitas',
            '/approval',
            '/users',
        ] as $path) {
            $this->actingAs($admin)->get($path)->assertOk();
        }

        $rolePalsu = (int) DB::table('roles')->insertGetId(['nama_role' => 'Administrator Bayangan']);
        $palsu = User::factory()->create(['id_role' => $rolePalsu]);
        $this->assertFalse(\App\Support\Izin::adalahAdmin($palsu));

        foreach (['/setting-akses', '/menu-editor', '/pengaturan-aplikasi/tema', '/pengaturan-aplikasi/topbar'] as $path) {
            $this->actingAs($palsu)->get($path)->assertForbidden();
        }
    }
}
