<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Laporan Pemasukan + Laporan Pengeluaran.
 *
 * Pemasukan: pembayaran penjualan per hari, dipisah Cash / Transfer + QRIS
 * (gabungan) / Debit; Deposit, baris void, nota dibatalkan dikecualikan.
 * Pengeluaran: HANYA kas_manual Keluar kas tak terduga (KAS-MANUAL-{id});
 * setoran/pengurangan laci saat closing dan kas_manual Keluar dari sumber
 * lain dikecualikan.
 */
class LaporanPemasukanPengeluaranTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idKas;

    private int $idTransaksi;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);

        $this->idKas = (int) DB::table('kas_harian')->insertGetId([
            'tgl_kas' => now()->toDateString(),
            'id_user' => $this->admin->id_user,
            'saldo_awal' => 0,
            'status_lock' => 'closed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->idTransaksi = $this->buatTransaksi('N-IN-001', 'Aktif');
    }

    private function buatTransaksi(string $nomor, string $status = 'Aktif'): int
    {
        $konsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) Str::uuid(),
            'nama_konsumen' => 'Uji ' . $nomor,
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => (int) (DB::table('golongan_konsumen')->value('id_golongan')
                ?: DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-'])),
        ]);

        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $konsumen,
            'id_user_kasir' => $this->admin->id_user,
            'tgl_order' => now(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'Lunas',
            'status_nota' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function bayar(string $metode, float $nominal, ?string $tgl = null, ?int $idTransaksi = null, bool $void = false): void
    {
        DB::table('pembayaran_riwayat')->insert([
            'id_transaksi' => $idTransaksi ?? $this->idTransaksi,
            'nominal' => $nominal,
            'metode' => $metode,
            'tgl_bayar' => $tgl ?? now()->format('Y-m-d H:i:s'),
            'id_kas' => $this->idKas,
            'voided_at' => $void ? now() : null,
        ]);
    }

    private function kasManual(string $keterangan, string $status = 'Keluar', float $nominal = 12000, ?string $waktu = null, bool $denganJurnal = true): int
    {
        $id = (int) DB::table('kas_manual')->insertGetId([
            'id_kas' => $this->idKas,
            'waktu' => $waktu ?? now()->format('Y-m-d H:i:s'),
            'keterangan' => $keterangan,
            'status' => $status,
            'nominal' => $nominal,
            'id_user' => $this->admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($denganJurnal && $status === 'Keluar' && DB::table('bag_akun')->where('kode_akun', '5100')->exists()) {
            DB::table('jurnal_umum')->insert([
                'tgl_jurnal' => now()->toDateString(),
                'no_referensi' => 'KAS-MANUAL-' . $id,
                'keterangan' => 'Uji ' . $keterangan,
                'kode_akun' => '5100',
                'debet' => $nominal,
                'kredit' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    // ---------------- PEM ASUKAN ----------------

    public function test_pemasukan_dipisah_cash_transfer_qris_dan_debit(): void
    {
        $hari = now()->toDateString();
        $jam = $hari . ' 10:00:00';

        $this->bayar('Tunai', 50000, $jam);
        $this->bayar('Transfer', 30000, $jam);
        $this->bayar('QRIS BRI', 20000, $jam);
        $this->bayar('Debit', 40000, $jam);
        // Dikecualikan:
        $this->bayar('Deposit', 10000, $jam);
        $this->bayar('Tunai', 99999, $jam, void: true);
        $idBatal = $this->buatTransaksi('N-IN-002', 'Dibatalkan');
        $this->bayar('Tunai', 77777, $jam, $idBatal);
        $this->bayar('Tunai', 50000, Carbon::parse($hari)->subDay()->format('Y-m-d') . ' 10:00:00'); // hari sebelum

        $res = $this->get(route('laporan.pemasukan', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]));
        $res->assertOk();

        $this->assertEqualsWithDelta(50000, (float) $res->viewData('totalCash'), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $res->viewData('totalTransferQris'), 0.01); // Transfer + QRIS BRI
        $this->assertEqualsWithDelta(40000, (float) $res->viewData('totalDebit'), 0.01);
        $this->assertEqualsWithDelta(140000, (float) $res->viewData('totalPemasukan'), 0.01);

        $html = $res->getContent();
        $this->assertStringContainsString('Cash', $html);
        $this->assertStringContainsString('Transfer + QRIS', $html);
        $this->assertStringContainsString('Debit', $html);
        $this->assertStringNotContainsString('99.999', $html); // void Tunai
        $this->assertStringNotContainsString('77.777', $html); // nota dibatalkan
        $this->assertStringNotContainsString('10.000', $html); // Deposit dikecualikan

        $harian = $res->viewData('harian');
        $this->assertCount(1, $harian); // hari sebelum tidak masuk rentang
    }

    public function test_pemasukan_rentang_beberapa_hari_per_hari(): void
    {
        $hari = now()->toDateString();
        $kemarin = Carbon::parse($hari)->subDay()->format('Y-m-d');

        $this->bayar('Tunai', 50000, $hari . ' 10:00:00');
        $this->bayar('QRIS BRI', 25000, $kemarin . ' 10:00:00');

        $res = $this->get(route('laporan.pemasukan', ['tgl_dari' => $kemarin, 'tgl_sampai' => $hari]));
        $res->assertOk();
        $this->assertCount(2, $res->viewData('harian'));
        $this->assertEqualsWithDelta(75000, (float) $res->viewData('totalPemasukan'), 0.01);
    }

    // ---------------- PENGELUARAN ----------------

    public function test_pengeluaran_hanya_kas_tak_terduga_mengecualikan_setoran_closing(): void
    {
        $hari = now()->toDateString();

        // Pengeluaran kas tak terduga (Kas Tidak Terduga Keluar)
        $this->kasManual('Beli konsumsi kas tak terduga', 'Keluar', 12000, $hari . ' 09:00:00');
        $this->kasManual('Beli ATK tak terduga', 'Keluar', 8000, $hari . ' 10:00:00');

        // Dikecualikan:
        $this->kasManual('Setoran closing (modal laci) ke akun 1010', 'Keluar', 500000, $hari . ' 22:00:00', denganJurnal: false);
        $this->kasManual('Setoran closing (modal laci) ke akun 3100', 'Keluar', 250000, $hari . ' 23:00:00', denganJurnal: false);
        $this->kasManual('Pengembalian deposit Uji [DEPRET-1]', 'Keluar', 30000, $hari . ' 11:00:00', denganJurnal: false);
        $this->kasManual('Kas masuk kas tak terduga', 'Masuk', 40000, $hari . ' 12:00:00');
        $this->kasManual('Kas tak terduga tanpa jurnal', 'Keluar', 99000, $hari . ' 13:00:00', denganJurnal: false);

        // kas_manual Keluar hari sebelum rentang
        $this->kasManual('Beli konsumsi kas tak terduga', 'Keluar', 5000, Carbon::parse($hari)->subDay()->format('Y-m-d') . ' 09:00:00');

        $res = $this->get(route('laporan.pengeluaran', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]));
        $res->assertOk();

        $this->assertEqualsWithDelta(20000, (float) $res->viewData('totalPengeluaran'), 0.01);
        $this->assertSame(2, (int) $res->viewData('jumlahPengeluaran'));

        $html = $res->getContent();
        $this->assertStringContainsString('Beli konsumsi kas tak terduga', $html);
        $this->assertStringContainsString('Beli ATK tak terduga', $html);
        $this->assertStringNotContainsString('Setoran closing (modal laci) ke akun', $html);
        $this->assertStringNotContainsString('Pengembalian deposit', $html);
        // Hanya header + subtitle yang menyebut pengeluaran kas tak terduga;
        // pastikan baris tanpa jurnal KAS-MANUAL- tidak muncul sebagai data.
        $this->assertStringNotContainsString('Kas tak terduga tanpa jurnal', $html);
        $this->assertStringContainsString('setoran/pengurangan laci saat closing dikecualikan', $html);
    }

    public function test_setoran_closing_tidak_termasuk_meski_jurnal_kas_manual_ada(): void
    {
        $hari = now()->toDateString();
        // Bahkan kalau jurnal KAS-MANUAL-{id} ada, nama setoran closing
        // dikecualikan dari scope pengeluaran kas tak terduga.
        $id = $this->kasManual('Setoran closing (modal laci) ke akun 1010', 'Keluar', 500000, $hari . ' 22:00:00');
        // jurnal KAS-MANUAL tambahan (simulasi salah referensi)
        DB::table('jurnal_umum')->insert([
            'tgl_jurnal' => $hari,
            'no_referensi' => 'KAS-MANUAL-' . $id,
            'keterangan' => 'uji',
            'kode_akun' => '5100',
            'debet' => 500000,
            'kredit' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->get(route('laporan.pengeluaran', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]));
        $this->assertEqualsWithDelta(0, (float) $res->viewData('totalPengeluaran'), 0.01);
    }

    // ---------------- MENU + ROUTE ----------------

    public function test_menu_dan_route_terdaftar(): void
    {
        $this->assertTrue(DB::table('menus')->where('id_menu', 68)->where('url_link', 'laporan/pemasukan')->exists());
        $this->assertTrue(DB::table('menus')->where('id_menu', 69)->where('url_link', 'laporan/pengeluaran')->exists());
        $this->assertContains(68, config('menu_access.rules')['laporan/pemasukan'] ?? []);
        $this->assertContains(69, config('menu_access.rules')['laporan/pengeluaran'] ?? []);
        // Halaman gabungan boleh dibuka pemegang salah satu izin; bagian yang
        // tidak diizinkan tidak diisi controller.
        $this->assertEqualsCanonicalizing([68, 69], config('menu_access.rules')['laporan/pemasukan-pengeluaran'] ?? []);
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('laporan.pemasukan-pengeluaran'));

        $html = $this->get(route('laporan.order'))->assertOk()->getContent();
        // Sidebar satu pintu: Pemasukan & Pengeluaran digabung dalam satu menu.
        $this->assertStringContainsString(route('laporan.pemasukan-pengeluaran'), $html);
        $this->assertStringContainsString('Laporan Pemasukan &amp; Pengeluaran', $html);
        $this->assertStringNotContainsString('href="' . route('laporan.pemasukan') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('laporan.pengeluaran') . '"', $html);
    }

    // ---------------- GABUNGAN ----------------

    public function test_halaman_gabungan_menampilkan_kedua_bagian_dan_selisih(): void
    {
        $hari = now()->toDateString();

        $this->bayar('Tunai', 50000, $hari . ' 10:00:00');
        $this->bayar('QRIS BRI', 25000, $hari . ' 10:05:00');
        $this->bayar('Deposit', 10000, $hari . ' 10:10:00'); // dikecualikan
        $this->kasManual('Beli konsumsi kas tak terduga', 'Keluar', 12000, $hari . ' 09:00:00');

        $res = $this->get(route('laporan.pemasukan-pengeluaran', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]));
        $res->assertOk();

        $this->assertTrue($res->viewData('bolehPemasukan'));
        $this->assertTrue($res->viewData('bolehPengeluaran'));
        $this->assertEqualsWithDelta(75000, (float) $res->viewData('totalPemasukan'), 0.01);
        $this->assertEqualsWithDelta(12000, (float) $res->viewData('totalPengeluaran'), 0.01);
        $this->assertEqualsWithDelta(63000, (float) $res->viewData('selisih'), 0.01);

        $html = $res->getContent();
        $this->assertStringContainsString('Pemasukan per Hari', $html);
        $this->assertStringContainsString('Detail Pengeluaran Kas Tak Terduga', $html);
        $this->assertStringContainsString('Selisih (Masuk - Keluar)', $html);
        $this->assertStringContainsString('Beli konsumsi kas tak terduga', $html);
        $this->assertStringNotContainsString('10.000', $html); // Deposit tidak dihitung
    }

    public function test_gabungan_hanya_menampilkan_bagian_yang_diizinkan(): void
    {
        $hari = now()->toDateString();
        $this->bayar('Tunai', 50000, $hari . ' 10:00:00');
        $this->kasManual('Beli konsumsi kas tak terduga', 'Keluar', 12000, $hari . ' 09:00:00');

        $role = Role::factory()->create(['nama_role' => 'Kasir Uji']);
        DB::table('role_permissions')->insert([
            'id_role' => $role->id_role,
            'id_menu' => 68,
            'can_view' => 1,
            'can_add' => 0,
            'can_edit' => 0,
            'can_delete' => 0,
        ]);
        $user = User::factory()->create(['id_role' => $role->id_role]);

        $res = $this->actingAs($user)->get(route('laporan.pemasukan-pengeluaran', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]));
        $res->assertOk();

        $this->assertTrue($res->viewData('bolehPemasukan'));
        $this->assertFalse($res->viewData('bolehPengeluaran'));
        $this->assertEqualsWithDelta(50000, (float) $res->viewData('totalPemasukan'), 0.01);
        // Bagian pengeluaran tidak dihitung sama sekali (bukan hanya
        // disembunyikan di tampilan): datanya tidak dikirim ke view.
        $res->assertViewMissing('totalPengeluaran');
        $res->assertViewMissing('data');

        $html = $res->getContent();
        $this->assertStringContainsString('Pemasukan per Hari', $html);
        $this->assertStringNotContainsString('Detail Pengeluaran Kas Tak Terduga', $html);
        $this->assertStringNotContainsString('Beli konsumsi kas tak terduga', $html);
        $this->assertStringNotContainsString('Selisih (Masuk - Keluar)', $html);
    }

    public function test_gabungan_ditolak_tanpa_izin_kedua_menu(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Tanpa Laporan Uji']);
        $user = User::factory()->create(['id_role' => $role->id_role]);

        $this->actingAs($user)->get(route('laporan.pemasukan-pengeluaran'))->assertForbidden();
    }

    public function test_render_form_cetak_dan_kosong(): void
    {
        $hari = now()->toDateString();
        $this->get(route('laporan.pemasukan', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]))
            ->assertOk()
            ->assertSee('Cetak')
            ->assertSee('Tidak ada pemasukan pada rentang ini.');
        $this->get(route('laporan.pengeluaran', ['tgl_dari' => $hari, 'tgl_sampai' => $hari]))
            ->assertOk()
            ->assertSee('Cetak')
            ->assertSee('Tidak ada pengeluaran kas tak terduga pada rentang ini.');
    }
}
