<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogAplikasiTest extends TestCase
{
    use RefreshDatabase;

    private string $berkas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->berkas = storage_path('logs/laravel-1999-01-01.log');
        @mkdir(dirname($this->berkas), 0775, true);
        file_put_contents($this->berkas,
            "[2026-12-09 10:00:00] production.ERROR: Uji log sintetis SQLSTATE[HY000]\n"
            . "#0 /tmp/uji.php(1): contoh()\n"
            . "[2026-12-09 10:01:00] production.INFO: Baris info sintetis\n"
        );
        @touch($this->berkas);
    }

    protected function tearDown(): void
    {
        @unlink($this->berkas);
        parent::tearDown();
    }

    public function test_admin_bisa_membaca_log_dan_filter_tingkat_bekerja(): void
    {
        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get(route('log-aplikasi.index', ['berkas' => 'laravel-1999-01-01.log']))
            ->assertOk()
            ->assertSee('Uji log sintetis')
            ->assertSee('Baris info sintetis');

        $this->actingAs($admin)
            ->get(route('log-aplikasi.index', ['berkas' => 'laravel-1999-01-01.log', 'tingkat' => 'ERROR']))
            ->assertOk()
            ->assertSee('Uji log sintetis')
            ->assertDontSee('Baris info sintetis')
            ->assertSee('#0 /tmp/uji.php', false);

        $this->actingAs($admin)
            ->get(route('log-aplikasi.index', ['berkas' => 'laravel-1999-01-01.log', 'cari' => 'SQLSTATE']))
            ->assertOk()
            ->assertSee('Uji log sintetis')
            ->assertDontSee('Baris info sintetis');
    }

    public function test_nama_berkas_berbahaya_tidak_dibaca(): void
    {
        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get('/log-aplikasi?berkas=' . urlencode('../.env'))
            ->assertOk()
            ->assertDontSee('APP_KEY')
            ->assertDontSee('DB_PASSWORD');
    }

    public function test_error_tersembunyi_tanpa_penanda_level_tetap_ditampilkan(): void
    {
        // Baris tanpa awalan "[tanggal] env.LEVEL" - mis. output PHP fatal
        // atau SQLSTATE dari proses lain - tidak boleh hilang begitu saja.
        file_put_contents($this->berkas,
            "[2026-12-09 10:00:00] production.INFO: aman\n"
            . "PHP Fatal error: Allowed memory size exhausted in /var/www/app/Foo.php on line 12\n",
            FILE_APPEND
        );

        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $this->actingAs($admin)
            ->get(route('log-aplikasi.index', ['berkas' => 'laravel-1999-01-01.log']))
            ->assertOk()
            ->assertSee('Error tersembunyi')
            ->assertSee('Allowed memory size exhausted')
            ->assertSee('PHP fatal');
    }

    public function test_role_tanpa_menu_60_ditolak(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Kasir Uji']);
        $user = User::factory()->create(['id_role' => $role->id_role]);

        $this->actingAs($user)->get(route('log-aplikasi.index'))->assertForbidden();
    }
}
