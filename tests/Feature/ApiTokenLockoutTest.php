<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * R-01: endpoint /api/auth/token memakai hard lockout yang sama dengan /login
 * web (10 kegagalan / 15 menit per username atau IP, cache key bersama).
 * CAPTCHA tetap khusus form web karena token API stateless; penggantinya
 * API mengembalikan 429 saat terkunci.
 */
class ApiTokenLockoutTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $username): User
    {
        $role = Role::factory()->create(['nama_role' => 'Kasir']);

        return User::factory()->create([
            'username' => $username,
            'id_role' => $role->id_role,
            'password' => Hash::make('pw-benar-123'),
        ]);
    }

    public function test_kegagalan_ke_sepuluh_mengunci_token_api(): void
    {
        config()->set('orion_api.enabled', true);
        $this->buatUser('korban');

        // Sembilan kegagalan sebelumnya dalam jendela 15 menit (tersebar
        // melewati jatah throttle per menit, jadi belum terkena 429 limiter).
        Cache::put('login_fail_user:korban', 9, now()->addMinutes(15));

        $this->postJson('/api/auth/token', ['username' => 'korban', 'password' => 'salah'], ['Accept' => 'application/json'])
            ->assertStatus(401);

        // Kegagalan ke-10 mengaktifkan lockout: password benar pun ditolak 429.
        $this->postJson('/api/auth/token', ['username' => 'korban', 'password' => 'pw-benar-123'], ['Accept' => 'application/json'])
            ->assertStatus(429);
    }

    public function test_lockout_dari_login_web_berlaku_juga_di_token_api(): void
    {
        config()->set('orion_api.enabled', true);
        $this->buatUser('korban2');

        Cache::put('login_lock_ip:127.0.0.1', now()->toIso8601String(), now()->addMinutes(15));

        $this->postJson('/api/auth/token', ['username' => 'korban2', 'password' => 'pw-benar-123'], ['Accept' => 'application/json'])
            ->assertStatus(429);
    }

    public function test_token_sah_mereset_counter_kegagalan(): void
    {
        config()->set('orion_api.enabled', true);
        $this->buatUser('sukses');
        Cache::put('login_fail_user:sukses', 4, now()->addMinutes(15));

        $this->postJson('/api/auth/token', ['username' => 'sukses', 'password' => 'pw-benar-123'], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertNull(Cache::get('login_fail_user:sukses'));
    }
}
