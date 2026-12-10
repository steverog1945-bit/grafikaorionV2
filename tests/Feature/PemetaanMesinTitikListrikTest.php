<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Container "Pemetaan Mesin ke Titik Listrik" di halaman Tarif Listrik:
 * struktur jelas (label, status, pencarian, filter, simpan) DAN integritas
 * fungsional (name/value/form action/id lama tidak berubah). Data sintetis.
 */
class PemetaanMesinTitikListrikTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);

        AppSetting::create(['nama_aplikasi' => 'Uji Pemetaan Titik']);
    }

    private function mesin(string $nama, array $override = []): int
    {
        return (int) DB::table('mesin')->insertGetId(array_merge([
            'nama_mesin' => $nama,
            'tipe_mesin' => 'Uji',
            'tampil_divisi' => 1,
        ], $override));
    }

    private function titik(string $nama): int
    {
        return (int) DB::table('listrik_titik')->insertGetId([
            'nama' => $nama,
            'tagihan_per_bulan' => 1000000,
            'kwh_per_bulan' => 1000,
            'periode' => '2026-11',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_container_menampilkan_label_status_pencarian_filter_dan_simpan(): void
    {
        $idTitik = $this->titik('Titik Utama Uji');
        $idMesinTerhubung = $this->mesin('Mesin Terhubung Uji', ['titik_listrik_id' => $idTitik]);
        $idMesinKosong = $this->mesin('Mesin Belum Dipetakan Uji');

        $res = $this->get(route('tarif-listrik.index'))->assertOk();

        // Struktur container + toolbar
        $res->assertSee('Pemetaan Mesin ke Titik Listrik')
            ->assertSee('id="kartu-pemetaan-mesin"', false)
            ->assertSee('id="pemetaan-mesin-cari"', false)
            ->assertSee('data-pemetaan-filter="semua"', false)
            ->assertSee('data-pemetaan-filter="belum"', false)
            ->assertSee('data-pemetaan-filter="sudah"', false)
            ->assertSee('Titik listrik (meteran)')
            ->assertSee('Simpan Pemetaan');

        // Field tetap menunjuk mesin yang sama dan titik yang tersimpan.
        $res->assertSee('name="mesin_titik[' . $idMesinTerhubung . ']"', false)
            ->assertSee('name="mesin_titik[' . $idMesinKosong . ']"', false)
            ->assertSee('id="mesin-titik-' . $idMesinTerhubung . '"', false)
            ->assertSee('value="' . $idTitik . '" selected', false)
            ->assertSee(route('tarif-listrik.mesin.simpan'), false);

        // Status per mesin.
        $html = $res->getContent();
        $this->assertStringContainsString('Terhubung', $html);
        $this->assertStringContainsString('Belum dipetakan', $html);
        $this->assertStringContainsString('→ Titik Utama Uji', $html);

        // Kosongkan = tidak dihitung listrik.
        $this->assertStringContainsString('Kosongkan = tidak dihitung listrik', $html);
    }

    public function test_simpan_pemetaan_tetap_memindahkan_titik_dan_melepas_titik(): void
    {
        $idTitik = $this->titik('Titik Simpan Uji');
        $idMesinA = $this->mesin('Mesin Simpan A Uji');
        $idMesinB = $this->mesin('Mesin Simpan B Uji', ['titik_listrik_id' => $idTitik]);

        $this->post(route('tarif-listrik.mesin.simpan'), [
            'mesin_titik' => [
                $idMesinA => (string) $idTitik,
                $idMesinB => '',
            ],
        ])->assertRedirect();

        $this->assertSame($idTitik, (int) DB::table('mesin')->where('id_mesin', $idMesinA)->value('titik_listrik_id'));
        $this->assertNull(DB::table('mesin')->where('id_mesin', $idMesinB)->value('titik_listrik_id'));
    }
}
