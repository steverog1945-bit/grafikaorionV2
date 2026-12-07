<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Form Input Pembayaran harus membaca metode pembayaran yang SUDAH tercatat.
 *
 * Keluhan owner: nota yang pelunasannya lewat Transfer (kelola kas harian
 * sudah benar mencatat transfer ke BCA) tampil seolah "terkunci Tunai" saat
 * form pembayaran dibuka kembali. Akar masalahnya: radio Tunai selalu
 * `checked` di Blade, fieldset nota lunas dinonaktifkan, dan label "Metode"
 * membaca radio yang sedang dipilih - bukan pembayaran_riwayat.
 */
class KasirFormPembayaranMetodeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: int, 2: int} admin, id transaksi, id bank
     */
    private function buatNota(array $pembayaran = [], array $override = []): array
    {
        $admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $g = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $k = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Uji',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $g,
        ]);
        $p = DB::table('produk')->insertGetId([
            'nama_produk' => 'Stiker Uji',
            'metode_hitung' => 'quantity',
            'status' => 'Aktif',
        ]);

        $t = DB::table('transaksi')->insertGetId(array_merge([
            'nomor_nota' => 'N-METODE-1',
            'tipe_order' => 'Reguler',
            'id_konsumen' => $k,
            'id_user_kasir' => $admin->id_user,
            'tgl_order' => now(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir',
        ], $override));

        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $t,
            'id_produk' => $p,
            'nama_file' => 'a',
            'p_ukuran' => 0,
            'l_ukuran' => 0,
            'qty' => 1,
            'biaya_cetak' => 100000,
            'subtotal' => 100000,
            'status_spk' => 'Antre',
        ]);

        DB::table('kas_harian')->insert([
            'tgl_kas' => now()->toDateString(),
            'id_user' => $admin->id_user,
            'saldo_awal' => 0,
            'status_lock' => 'open',
        ]);

        $bank = DB::table('bank_perusahaan')->insertGetId([
            'nama_bank' => 'BCA',
            'nomor_rekening' => '1234567890',
            'atas_nama' => 'ORION GRAFIKA',
        ]);

        foreach ($pembayaran as $b) {
            DB::table('pembayaran_riwayat')->insert(array_merge([
                'id_transaksi' => $t,
                'nominal' => 0,
                'metode' => 'Tunai',
                'tgl_bayar' => now(),
                'id_bank' => null,
            ], $b));
        }

        return [$admin, $t, $bank];
    }

    private function tagInput(string $html, string $id): string
    {
        preg_match('/<input[^>]*id="' . preg_quote($id, '/') . '"[^>]*>/', $html, $m);

        return $m[0] ?? '';
    }

    public function test_nota_lunas_transfer_tidak_terkunci_tunai(): void
    {
        [$admin, $t, $bank] = $this->buatNota(
            [['nominal' => 100000, 'metode' => 'Transfer', 'id_bank' => null]],
            ['status_pembayaran' => 'Lunas']
        );

        // id_bank diisi setelah bank dibuat (helper membuat bank setelah transaksi).
        DB::table('pembayaran_riwayat')->where('id_transaksi', $t)->update(['id_bank' => $bank]);

        $html = $this->actingAs($admin)->get("/kasir/bayar-form/{$t}")->assertOk()->getContent();

        $transfer = $this->tagInput($html, 'metode-transfer');
        $this->assertStringContainsString('checked', $transfer, 'Radio Transfer harus tercentang untuk nota yang lunas via transfer.');
        $this->assertStringContainsString('value="Transfer"', $transfer);

        $tunai = $this->tagInput($html, 'metode-tunai');
        $this->assertStringNotContainsString('checked', $tunai, 'Tunai tidak boleh tetap tercentang.');

        // Metode + rekening tujuan ikut terbaca, bukan hanya totalnya.
        $this->assertStringContainsString('Transfer BCA', $html);
        $this->assertStringContainsString('bank-atm-active', $html, 'Kartu rekening BCA yang dipakai harus ikut tersorot.');
        $this->assertStringContainsString('id="input-bank"', $html);
        $this->assertMatchesRegularExpression('/id="input-bank"[^>]*value="' . $bank . '"/', $html);
    }

    public function test_nota_lunas_qris_bri_menampilkan_qris_bukan_tunai(): void
    {
        [$admin, $t] = $this->buatNota(
            [['nominal' => 100000, 'metode' => 'QRIS BRI']],
            ['status_pembayaran' => 'Lunas']
        );

        $html = $this->actingAs($admin)->get("/kasir/bayar-form/{$t}")->assertOk()->getContent();

        $transfer = $this->tagInput($html, 'metode-transfer');
        $this->assertStringContainsString('checked', $transfer);
        $this->assertStringContainsString('value="QRIS BRI"', $transfer);
        $this->assertStringNotContainsString('checked', $this->tagInput($html, 'metode-tunai'));
        $this->assertStringContainsString('QRIS BRI', $html);
    }

    public function test_nota_belum_lunas_tetap_default_tunai_tetapi_riwayat_transfer_terbaca(): void
    {
        [$admin, $t, $bank] = $this->buatNota(
            [['nominal' => 40000, 'metode' => 'Transfer', 'id_bank' => null]],
            ['status_pembayaran' => 'DP']
        );
        DB::table('pembayaran_riwayat')->where('id_transaksi', $t)->update(['id_bank' => $bank]);

        $html = $this->actingAs($admin)->get("/kasir/bayar-form/{$t}")->assertOk()->getContent();

        // Pilihan input berikutnya tidak diubah otomatis - kasir tetap memilih.
        $this->assertStringContainsString('checked', $this->tagInput($html, 'metode-tunai'));
        $this->assertStringNotContainsString('checked', $this->tagInput($html, 'metode-transfer'));

        // Namun uang yang sudah masuk tetap terbaca sebagai Transfer BCA.
        $this->assertStringContainsString('Transfer BCA', $html);
        $this->assertMatchesRegularExpression('/id="metode-label"[^>]*>\s*Transfer BCA\s*</', $html);
        $this->assertStringContainsString('Pembayaran Tercatat', $html);
    }

    public function test_nota_lunas_tunai_tetap_menampilkan_tunai(): void
    {
        [$admin, $t] = $this->buatNota(
            [['nominal' => 100000, 'metode' => 'Tunai']],
            ['status_pembayaran' => 'Lunas']
        );

        $html = $this->actingAs($admin)->get("/kasir/bayar-form/{$t}")->assertOk()->getContent();

        $this->assertStringContainsString('checked', $this->tagInput($html, 'metode-tunai'));
        $this->assertStringNotContainsString('checked', $this->tagInput($html, 'metode-transfer'));
        $this->assertMatchesRegularExpression('/id="metode-label"[^>]*>\s*Tunai\s*</', $html);
    }

    public function test_pembayaran_campuran_menampilkan_semua_metode_dan_memilih_yang_terakhir(): void
    {
        [$admin, $t, $bank] = $this->buatNota(
            [
                ['nominal' => 60000, 'metode' => 'Tunai'],
                ['nominal' => 40000, 'metode' => 'Transfer', 'id_bank' => null],
            ],
            ['status_pembayaran' => 'Lunas']
        );
        DB::table('pembayaran_riwayat')->where('id_transaksi', $t)->where('metode', 'Transfer')->update(['id_bank' => $bank]);

        $html = $this->actingAs($admin)->get("/kasir/bayar-form/{$t}")->assertOk()->getContent();

        $this->assertStringContainsString('checked', $this->tagInput($html, 'metode-transfer'), 'Metode terakhir (Transfer) dipakai sebagai tampilan awal nota lunas.');
        $this->assertMatchesRegularExpression('/id="metode-label"[^>]*>\s*Tunai, Transfer BCA\s*</', $html);
        $this->assertSame(1, substr_count($html, 'Pembayaran Tercatat'));
        $this->assertStringContainsString('Rp 60.000', $html);
        $this->assertStringContainsString('Rp 40.000', $html);
    }
}
