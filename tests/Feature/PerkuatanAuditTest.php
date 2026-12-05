<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Perkuatan hasil audit: throttle unggah foto profil dan penulisan bersyarat resolve-pending SPK. */
class PerkuatanAuditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
    }

    public function test_unggah_foto_profil_dibatasi_laju(): void
    {
        $admin = $this->admin();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($admin)->post('/profil/foto', [])->assertStatus(302);
        }

        $this->actingAs($admin)->post('/profil/foto', [])->assertStatus(429);
    }

    private function buatItemPending(User $admin): int
    {
        Schema::disableForeignKeyConstraints();
        DB::table('golongan_konsumen')->insert(['id_golongan' => 1, 'nama_golongan' => 'Umum']);
        $idK = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(), 'nama_konsumen' => 'Uji', 'telepon' => '0811', 'id_golongan' => 1,
        ]);
        $idT = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'NT-UJI-1', 'id_konsumen' => $idK, 'id_user_kasir' => $admin->id_user,
            'total_bayar' => 1000, 'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir', 'tgl_order' => now(),
        ]);
        $idD = DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $idT, 'id_produk' => 1, 'nama_file' => 'a.pdf', 'p_ukuran' => 1, 'l_ukuran' => 1,
            'qty' => 1, 'subtotal' => 1000, 'status_spk' => 'Pending',
        ]);
        Schema::enableForeignKeyConstraints();

        return (int) $idD;
    }

    public function test_resolve_pending_tidak_menimpa_perubahan_pengguna_lain(): void
    {
        $admin = $this->admin();
        $idD = $this->buatItemPending($admin);

        // Simulasi balapan: tepat sebelum UPDATE milik controller dieksekusi, pengguna lain sudah
        // memindahkan item ke 'Antre'. Controller TIDAK boleh menimpanya menjadi 'Batal'.
        $sudah = false;
        DB::beforeExecuting(function (string $query) use (&$sudah, $idD) {
            if (!$sudah && str_starts_with(strtolower($query), 'update `transaksi_detail`')) {
                $sudah = true;
                DB::connection()->getPdo()->exec("UPDATE transaksi_detail SET status_spk='Antre' WHERE id_detail={$idD}");
            }
        });

        $res = $this->actingAs($admin)->patch("/spk/{$idD}/resolve-pending", ['tindakan' => 'batal']);

        $res->assertSessionHas('error');
        $this->assertSame('Antre', DB::table('transaksi_detail')->where('id_detail', $idD)->value('status_spk'));
    }

    public function test_resolve_pending_normal_tetap_berhasil(): void
    {
        $admin = $this->admin();
        $idD = $this->buatItemPending($admin);

        $this->actingAs($admin)->patch("/spk/{$idD}/resolve-pending", ['tindakan' => 'batal'])->assertSessionHas('success');

        $this->assertSame('Batal', DB::table('transaksi_detail')->where('id_detail', $idD)->value('status_spk'));
    }
}
