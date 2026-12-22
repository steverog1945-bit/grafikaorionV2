<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\KasKecilService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Catat Jahit Nota: nota yang sudah pernah dicatat (apalagi sudah dibayar upahnya)
 * ditampilkan nonaktif di dropdown dan ditolak server bila dikirim ulang.
 */
class JasaJahitNotaTercatatTest extends TestCase
{
    use RefreshDatabase;

    private int $adminId;
    private int $penjahitId;
    private int $tarifId;
    private int $finishingId;
    private int $produkId;
    private int $transaksiId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role]);
        $this->adminId = $admin->id_user;
        $this->actingAs($admin);

        $golongan = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail']);
        $konsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) Str::uuid(), 'nama_konsumen' => 'Uji', 'telepon' => '0811', 'alamat' => '-', 'id_golongan' => $golongan,
        ]);
        $this->produkId = DB::table('produk')->insertGetId(['nama_produk' => 'Banner', 'metode_hitung' => 'quantity']);
        $this->transaksiId = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'INV-JH-' . uniqid(), 'tipe_order' => 'Reguler', 'id_konsumen' => $konsumen, 'id_user_kasir' => $this->adminId,
            'tgl_order' => now(), 'total_bayar' => 100000, 'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif',
        ]);

        $this->finishingId = DB::table('finishing')->insertGetId(['nama_finishing' => 'Jahit Keliling', 'created_at' => now(), 'updated_at' => now()]);
        $this->penjahitId = DB::table('penjahit')->insertGetId(['nama' => 'Bu Sri', 'aktif' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->tarifId = DB::table('jasa_jahit')->insertGetId([
            'nama_jahit' => 'Jahit Keliling', 'harga_borongan' => 5000, 'id_finishing' => $this->finishingId,
            'untuk_jersey' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function nota(string $namaFile, string $statusSpk = 'Antre'): int
    {
        return DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $this->transaksiId, 'id_produk' => $this->produkId, 'id_finishing' => $this->finishingId,
            'nama_file' => $namaFile, 'p_ukuran' => 1, 'l_ukuran' => 1, 'qty' => 2, 'subtotal' => 50000, 'status_spk' => $statusSpk,
        ]);
    }

    private function catat(int $idDetail, float $qty = 2)
    {
        return $this->post('/jasa-jahit/catat', [
            'id_penjahit' => $this->penjahitId, 'id_jasa_jahit' => $this->tarifId,
            'id_transaksi_detail' => $idDetail, 'qty' => $qty, 'tgl_catat' => now()->toDateString(),
        ]);
    }

    public function test_nota_sudah_dicatat_nonaktif_di_dropdown_dan_ditolak_server(): void
    {
        $tercatat = $this->nota('sudah-dicatat.pdf');
        $belum = $this->nota('belum-dicatat.pdf');

        $this->catat($tercatat)->assertSessionHas('success');

        $this->get('/jasa-jahit')->assertOk()
            ->assertViewHas('notaMenungguJahit', 1)
            ->assertSee('value="' . $tercatat . '" disabled', false)
            ->assertSee('sudah dicatat')
            ->assertDontSee('value="' . $belum . '" disabled', false);

        $this->catat($tercatat)->assertSessionHas('error');
        $this->assertSame(1, DB::table('jasa_jahit_catat')->where('id_transaksi_detail', $tercatat)->count());

        // Catatan yang salah dan belum dibayar bisa dihapus: notanya kembali bisa dipilih.
        $idCatat = (int) DB::table('jasa_jahit_catat')->where('id_transaksi_detail', $tercatat)->value('id_jasa_jahit_catat');
        $this->delete("/jasa-jahit/catat/{$idCatat}")->assertSessionHas('success');
        $this->get('/jasa-jahit')->assertOk()
            ->assertViewHas('notaMenungguJahit', 2)
            ->assertDontSee('value="' . $tercatat . '" disabled', false);
    }

    public function test_nota_sudah_dibayar_ditandai_dan_tidak_bisa_dicatat_ulang(): void
    {
        AccountingService::postKasKecilMasuk('KK-SALDO-' . uniqid(), '3000', 100000);
        $tercatat = $this->nota('sudah-dibayar.pdf');
        $belum = $this->nota('belum-dicatat-lagi.pdf');

        $this->catat($tercatat)->assertSessionHas('success');
        $idCatat = (int) DB::table('jasa_jahit_catat')->value('id_jasa_jahit_catat');
        $this->post('/jasa-jahit/bayar', ['id_penjahit' => $this->penjahitId, 'catat' => [$idCatat]])->assertSessionHas('success');

        $this->get('/jasa-jahit')->assertOk()
            ->assertViewHas('notaMenungguJahit', 1)
            ->assertSee('value="' . $tercatat . '" disabled', false)
            ->assertSee('sudah dibayar')
            ->assertDontSee('value="' . $belum . '" disabled', false);

        $this->catat($tercatat)->assertSessionHas('error');
        $this->assertSame(1, DB::table('jasa_jahit_catat')->where('id_transaksi_detail', $tercatat)->count());

        // Pembayaran dibatalkan lewat Kas Kecil lalu catatannya dihapus: nota kembali tersedia.
        KasKecilService::batalkan((int) DB::table('kas_kecil')->value('id'));
        $this->delete("/jasa-jahit/catat/{$idCatat}")->assertSessionHas('success');
        $this->get('/jasa-jahit')->assertOk()->assertViewHas('notaMenungguJahit', 2);
    }

    public function test_biaya_jahit_tanpa_nota_tetap_bisa_dicatat_berulang(): void
    {
        $payload = ['id_penjahit' => $this->penjahitId, 'id_jasa_jahit' => $this->tarifId, 'qty' => 1, 'tgl_catat' => now()->toDateString()];

        $this->post('/jasa-jahit/catat', $payload)->assertSessionHas('success');
        $this->post('/jasa-jahit/catat', $payload)->assertSessionHas('success');
        $this->assertSame(2, DB::table('jasa_jahit_catat')->whereNull('id_transaksi_detail')->count());
    }
}
