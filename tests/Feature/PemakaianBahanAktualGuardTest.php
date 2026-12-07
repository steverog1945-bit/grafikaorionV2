<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\PemakaianAktualService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Audit lanjutan Point 3 (pemakaian bahan aktual produksi):
 *
 *  - qty tidak boleh lolos sebagai angka raksasa / non-finite (max + is_finite);
 *  - pesan error teknis (SQL) tidak boleh tampil ke operator, sedangkan pesan
 *    bisnis tetap tampil;
 *  - audit pemakaian bersama harus berada di transaksi yang sama dengan mutasi
 *    stok supaya stok dan jejak audit tidak pernah terpisah.
 *
 * Semua uji memakai DB sintetis (RefreshDatabase) di lingkungan terisolasi.
 */
class PemakaianBahanAktualGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idDetail;

    private int $idBahan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
            'username' => 'operator.audit',
        ]);
        $this->actingAs($this->admin);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN UJI AUDIT', 'tipe_mesin' => 'Solvent']);
        $kategori = DB::table('kategori')->insertGetId(['nama_kategori' => 'Uji Audit']);
        $produk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Banner Uji Audit', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
            'id_mesin' => $mesin, 'min_order' => 0, 'min_panjang' => 0, 'min_lebar' => 0, 'min_luas_total' => 0,
        ]);
        $this->idBahan = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'LEM-AUDIT', 'nama_bahan' => 'Lem Audit', 'id_mesin' => $mesin, 'id_kategori' => $kategori,
            'stok' => 100, 'stok_minimal' => 0, 'satuan_stok' => 'ml', 'nilai_konversi' => 1,
            'harga_rata_rata' => 1000, 'status' => 'aktif',
        ]);
        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $konsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Audit', 'telepon' => '0812', 'alamat' => '-', 'id_golongan' => $gol,
        ]);
        $transaksi = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'UJI-AUDIT-001', 'id_konsumen' => $konsumen, 'id_user_kasir' => $this->admin->id_user,
            'tgl_order' => now(), 'total_bayar' => 0, 'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif', 'status_order' => 'Diterima Kasir', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->idDetail = DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $transaksi, 'id_produk' => $produk, 'nama_file' => 'uji',
            'p_ukuran' => 100, 'l_ukuran' => 100, 'qty' => 1, 'status_spk' => 'Cetak', 'subtotal' => 0,
            'hpp_snapshot' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('transaksi_detail_bahan_pakai')->insert([
            'id_detail' => $this->idDetail, 'id_bahan' => $this->idBahan, 'qty_pakai' => 5.0,
            'is_tinta' => false, 'is_aktual' => false, 'qty_estimasi' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_qty_bahan_aktual_di_atas_batas_ditolak_validasi(): void
    {
        $resp = $this->patch(route('produksi.bahan-aktual', ['id' => $this->idDetail]), [
            'bahan' => [['id_bahan' => $this->idBahan, 'qty' => 2_000_000]],
        ]);

        $resp->assertSessionHasErrors('bahan.0.qty');
        $this->assertEqualsWithDelta(100.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
    }

    public function test_qty_pemakaian_bersama_di_atas_batas_ditolak_validasi(): void
    {
        $resp = $this->post(route('produksi.pemakaian-bersama'), [
            'id_bahan' => $this->idBahan,
            'qty' => 2_000_000,
            'keterangan' => 'uji batas',
        ]);

        $resp->assertSessionHasErrors('qty');
        $this->assertEqualsWithDelta(100.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
    }

    public function test_qty_non_finite_ditolak_service(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Qty pemakaian aktual tidak valid');

        PemakaianAktualService::simpan($this->idDetail, [
            ['id_bahan' => $this->idBahan, 'qty' => INF],
        ]);
    }

    public function test_pesan_bisnis_tetap_tampil_tetapi_bukan_pesan_teknis(): void
    {
        // Item SPK tidak ada -> RuntimeException bisnis: operator harus melihat sebabnya.
        $resp = $this->patch(route('produksi.bahan-aktual', ['id' => 999999]), [
            'bahan' => [['id_bahan' => $this->idBahan, 'qty' => 1]],
        ]);

        $resp->assertSessionHas('error');
        $pesan = (string) session('error');
        $this->assertStringContainsString('Item SPK tidak ditemukan', $pesan);
        $this->assertStringNotContainsString('SQLSTATE', $pesan);
        $this->assertStringNotContainsString('select', strtolower($pesan));
    }

    public function test_audit_pemakaian_bersama_ditulis_dalam_transaksi_stok_yang_sama(): void
    {
        $levelSaatAudit = null;
        Event::listen('eloquent.creating: ' . AuditLog::class, function () use (&$levelSaatAudit) {
            $levelSaatAudit = DB::transactionLevel();
        });

        $levelAwal = DB::transactionLevel();
        PemakaianAktualService::pemakaianBersama($this->idBahan, 5, 'uji atomik', $this->idDetail, $this->admin->id_user);

        $this->assertNotNull($levelSaatAudit, 'audit harus ditulis');
        $this->assertGreaterThanOrEqual(
            $levelAwal + 1,
            $levelSaatAudit,
            'audit harus berada di dalam DB::transaction yang sama dengan mutasi stok'
        );
        $this->assertEqualsWithDelta(95.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
        $this->assertSame(1, DB::table('audit_logs')->where('auditable_type', 'bahan_baku')->where('auditable_id', $this->idBahan)->count());
    }

    /** Operator yang ditugaskan ke mesin LAIN tidak boleh mengoreksi bahan item divisi ini. */
    public function test_operator_divisi_lain_ditolak_403_pada_bahan_aktual_dan_pemakaian_bersama(): void
    {
        $operator = $this->operatorDivisiLain();

        $this->actingAs($operator)
            ->patch(route('produksi.bahan-aktual', ['id' => $this->idDetail]), [
                'bahan' => [['id_bahan' => $this->idBahan, 'qty' => 1]],
            ])
            ->assertForbidden();

        $this->actingAs($operator)
            ->get(route('produksi.bahan-data', ['id' => $this->idDetail]))
            ->assertForbidden();

        $this->actingAs($operator)
            ->post(route('produksi.pemakaian-bersama'), [
                'id_bahan' => $this->idBahan,
                'qty' => 1,
                'id_detail' => $this->idDetail,
            ])
            ->assertForbidden();

        // Tidak ada mutasi stok dari percobaan lintas divisi.
        $this->assertEqualsWithDelta(100.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
    }

    /** Operator divisi yang sama tetap boleh (guard tidak terlalu ketat). */
    public function test_operator_divisi_sama_tetap_boleh_menyimpan_bahan_aktual(): void
    {
        $idMesin = (int) DB::table('transaksi_detail as d')
            ->join('produk as p', 'p.id_produk', '=', 'd.id_produk')
            ->where('d.id_detail', $this->idDetail)
            ->value('p.id_mesin');

        $operator = $this->operatorDivisiLain();
        DB::table('karyawan_mesin')->insert(['id_karyawan' => $operator->id_karyawan, 'id_mesin' => $idMesin, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('karyawan_mesin')->where('id_karyawan', $operator->id_karyawan)->where('id_mesin', '<>', $idMesin)->delete();

        $this->actingAs($operator)
            ->patch(route('produksi.bahan-aktual', ['id' => $this->idDetail]), [
                'bahan' => [['id_bahan' => $this->idBahan, 'qty' => 4]],
            ])
            ->assertRedirect();

        // Estimasi 5 -> aktual 4: kelebihan 1 dikembalikan ke stok (100 -> 101).
        $this->assertEqualsWithDelta(101.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
    }

    public function test_kegagalan_audit_membatalkan_mutasi_stok_pemakaian_bersama(): void
    {
        Event::listen('eloquent.creating: ' . AuditLog::class, function () {
            throw new \RuntimeException('audit mati (uji)');
        });

        $gagal = false;
        try {
            PemakaianAktualService::pemakaianBersama($this->idBahan, 5, 'uji rollback', $this->idDetail, $this->admin->id_user);
        } catch (\RuntimeException $e) {
            $gagal = true;
            $this->assertStringContainsString('audit mati', $e->getMessage());
        }

        $this->assertTrue($gagal, 'kegagalan audit harus diteruskan ke pemanggil');
        $this->assertEqualsWithDelta(100.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001, 'stok harus rollback');
        $this->assertSame(0, DB::table('kartu_stok')->where('id_bahan', $this->idBahan)->count(), 'kartu stok harus rollback');
    }

    /**
     * Idempotensi pemakaian bersama SUDAH dijamin lapisan middleware
     * `SubmitSekaliJalan` (terpasang di grup `web`, lihat bootstrap/app.php),
     * bukan oleh kode controller. Tes ini mengunci perilaku itu supaya tidak
     * diam-diam hilang: token yang sama tidak boleh memotong stok dua kali.
     */
    public function test_submit_ganda_pemakaian_bersama_hanya_memotong_stok_sekali(): void
    {
        $payload = [
            'id_bahan' => $this->idBahan,
            'qty' => 5,
            'keterangan' => 'uji submit ganda',
            'id_detail' => $this->idDetail,
            'submit_id' => 'uji-token-ganda-1',
        ];

        $this->post(route('produksi.pemakaian-bersama'), $payload)->assertRedirect();
        $this->assertEqualsWithDelta(95.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
        $this->assertSame(1, DB::table('kartu_stok')->where('id_bahan', $this->idBahan)->count());

        // Retry/klik ganda membawa token SAMA: tidak boleh memotong stok lagi.
        $this->post(route('produksi.pemakaian-bersama'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success', fn ($pesan) => str_contains((string) $pesan, 'Kiriman ulang tidak dicatat dua kali'));

        $this->assertEqualsWithDelta(95.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
        $this->assertSame(1, DB::table('kartu_stok')->where('id_bahan', $this->idBahan)->count());
    }

    public function test_token_submit_berbeda_tetap_mencatat_pemakaian_sah_berikutnya(): void
    {
        $base = [
            'id_bahan' => $this->idBahan,
            'keterangan' => 'uji dua pemakaian sah',
            'id_detail' => $this->idDetail,
        ];

        $this->post(route('produksi.pemakaian-bersama'), $base + ['qty' => 5, 'submit_id' => 'uji-token-a'])->assertRedirect();
        $this->post(route('produksi.pemakaian-bersama'), $base + ['qty' => 3, 'submit_id' => 'uji-token-b'])->assertRedirect();

        $this->assertEqualsWithDelta(92.0, (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok'), 0.0001);
        $this->assertSame(2, DB::table('kartu_stok')->where('id_bahan', $this->idBahan)->count());
    }

    private function operatorDivisiLain(): User
    {
        $role = Role::factory()->create(['nama_role' => 'Operator Produksi Audit']);
        DB::table('menus')->insertOrIgnore(['id_menu' => 23, 'nama_menu' => 'Produksi', 'url_link' => 'produksi', 'parent_id' => 0]);
        DB::table('role_permissions')->insert([
            'id_role' => $role->id_role, 'id_menu' => 23,
            'can_view' => true, 'can_add' => true, 'can_edit' => true, 'can_delete' => false,
        ]);

        $karyawan = DB::table('karyawan')->insertGetId([
            'nama_karyawan' => 'Operator Audit', 'bagian' => 'Produksi', 'telepon' => '0812',
            'status_aktif' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mesinLain = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN LAIN AUDIT', 'tipe_mesin' => 'Cetak']);
        DB::table('karyawan_mesin')->insert([
            'id_karyawan' => $karyawan, 'id_mesin' => $mesinLain, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::factory()->create([
            'id_role' => $role->id_role,
            'id_karyawan' => $karyawan,
            'username' => 'operator.divisi.lain',
        ]);
    }
}
