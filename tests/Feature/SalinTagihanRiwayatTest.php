<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fitur "Salin Tagihan" di Riwayat Penjualan:
 * - tombol muncul untuk nota aktif (bukan Dibatalkan) yang boleh melihat harga,
 * - data nota/total/terbayar/rekening tersedia untuk teks yang disalin,
 * - role tanpa hak lihat harga (mis. Operator Desain) tidak mendapat tombol.
 */
class SalinTagihanRiwayatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $idKonsumen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        DB::table('roles')->where('nama_role', 'Administrator')->update(['boleh_lihat_harga' => true]);

        $golongan = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Umum', 'keterangan' => '-']);
        $this->idKonsumen = DB::table('konsumen')->insertGetId([
            'nama_konsumen' => 'Toko Uji',
            'telepon' => '081200000000',
            'alamat' => '-',
            'id_golongan' => $golongan,
            'tipe_konsumen' => 'permanent',
        ]);

        DB::table('bank_perusahaan')->insert([
            ['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'PT ORION GRAFIKA'],
            ['nama_bank' => 'BRI', 'nomor_rekening' => '002101000123301', 'atas_nama' => 'PT ORION GRAFIKA'],
        ]);
    }

    private function buatNota(string $nomor, float $total, float $terbayar, string $statusNota = 'Aktif'): int
    {
        $id = DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor,
            'id_konsumen' => $this->idKonsumen,
            'id_user_kasir' => $this->admin->id_user,
            'tgl_order' => now(),
            'total_bayar' => $total,
            'total_terbayar' => $terbayar,
            'status_pembayaran' => $terbayar <= 0 ? 'Belum Bayar' : ($terbayar >= $total ? 'Lunas' : 'DP'),
            'status_nota' => $statusNota,
            'status_order' => 'Diterima Kasir',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($terbayar > 0) {
            DB::table('pembayaran_riwayat')->insert([
                'id_transaksi' => $id,
                'nominal' => $terbayar,
                'metode' => 'Tunai',
                'tgl_bayar' => now(),
            ]);
        }

        return $id;
    }

    public function test_tombol_salin_membawa_nota_total_dp_dan_rekening(): void
    {
        $this->buatNota('PJ-UJI-DP', 1200000, 300000);
        $this->buatNota('PJ-UJI-BATAL', 99000, 0, 'Dibatalkan');

        $r = $this->actingAs($this->admin)->get('/penjualan/riwayat');

        $r->assertOk();
        $r->assertSee('data-tagihan', false);
        $r->assertSee('data-nota="PJ-UJI-DP"', false);
        $r->assertSee('data-total="1200000"', false);
        // total_terbayar dihitung dari pembayaran_riwayat, bukan kolom salinan.
        $r->assertSee('data-terbayar="300000"', false);
        // Rekening tujuan transfer ikut tersedia di halaman.
        $r->assertSee('1234567890', false);
        $r->assertSee('002101000123301', false);
        $r->assertSee('PT ORION GRAFIKA', false);
        // Nota dibatalkan tidak boleh punya tombol salin.
        $r->assertDontSee('data-nota="PJ-UJI-BATAL"', false);
    }

    public function test_role_tanpa_hak_lihat_harga_tidak_mendapat_tombol_salin(): void
    {
        $this->buatNota('PJ-UJI-DP', 1200000, 300000);

        $role = Role::factory()->create(['nama_role' => 'Operator Desain']);
        DB::table('roles')->where('id_role', $role->id_role)->update(['boleh_lihat_harga' => false]);
        DB::table('menus')->insertOrIgnore([
            'id_menu' => 61, 'nama_menu' => 'Riwayat Nota', 'url_link' => 'penjualan/riwayat', 'parent_id' => 0,
        ]);
        DB::table('role_permissions')->insert(['id_role' => $role->id_role, 'id_menu' => 61]);
        $operator = User::factory()->create(['id_role' => $role->id_role]);

        $r = $this->actingAs($operator)->get('/penjualan/riwayat');

        $r->assertOk();
        $r->assertDontSee('data-tagihan', false);
    }

    public function test_format_bawaan_dipakai_bila_pengaturan_kosong(): void
    {
        $this->buatNota('PJ-UJI-DP', 1200000, 300000);

        $r = $this->actingAs($this->admin)->get('/penjualan/riwayat');

        $r->assertOk();
        $r->assertSee('TAGIHAN PEMBAYARAN - ORION GRAFIKA', false);
        $r->assertSee('{nota}', false);
        $r->assertSee('{rekening}', false);
    }

    public function test_format_dari_pengaturan_administrator_dipakai(): void
    {
        $this->buatNota('PJ-UJI-DP', 1200000, 300000);

        $format = "Halo {konsumen},\nNota {nota} total {total}.";
        $this->actingAs($this->admin)
            ->post(route('pengaturan-aplikasi.update'), [
                'nama_aplikasi' => 'Percetakan Uji',
                'format_salin_tagihan' => $format,
            ])->assertSessionHas('success');

        $this->assertSame($format, \App\Models\AppSetting::current()->format_salin_tagihan);

        $r = $this->get('/penjualan/riwayat');
        $r->assertOk();
        $r->assertSee('Halo {konsumen},', false);
        $r->assertDontSee('TAGIHAN PEMBAYARAN - ORION GRAFIKA', false);
    }

    public function test_halaman_pengaturan_menampilkan_isian_format(): void
    {
        $r = $this->actingAs($this->admin)->get(route('pengaturan-aplikasi.edit'));

        $r->assertOk();
        $r->assertSee('name="format_salin_tagihan"', false);
        $r->assertSee('{rekening}', false);
    }
}
