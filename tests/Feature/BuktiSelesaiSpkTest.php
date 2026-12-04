<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bukti Penyelesaian SPK (thermal) di halaman Produksi.
 *
 * Dokumen ini adalah bukti serah-terima produksi ke QC/collecting, bukan nota
 * dan bukan surat jalan. Test mengunci batas pentingnya:
 *
 *   - hanya SPK berstatus Selesai yang boleh dicetak (tidak ada "bukti
 *     selesai" untuk pekerjaan yang belum selesai);
 *   - isi dokumen memuat nomor SPK/nota, item, qty, bahan terpakai, operator
 *     penyelesai dari audit log, dan status QC;
 *   - item yang tidak ada tetap 404.
 */
class BuktiSelesaiSpkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idProduk;

    private int $idKonsumen;

    private int $idBahan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
            'username' => 'operator.uji',
        ]);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN UJI BUKTI', 'tipe_mesin' => 'Direct Print']);
        $this->idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Banner Uji Bukti', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
            'id_mesin' => $mesin, 'min_order' => 0, 'min_panjang' => 0, 'min_lebar' => 0, 'min_luas_total' => 1,
        ]);

        $kategori = DB::table('kategori')->insertGetId(['nama_kategori' => 'Uji']);

        $this->idBahan = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'LEM-UJI', 'nama_bahan' => 'Lem Uji', 'id_mesin' => $mesin, 'id_kategori' => $kategori,
            'stok' => 100, 'stok_minimal' => 0, 'satuan_stok' => 'ml',
            'nilai_konversi' => 1, 'harga_rata_rata' => 1000, 'status' => 'aktif',
        ]);

        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $this->idKonsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Bukti Selesai', 'telepon' => '0812', 'alamat' => '-', 'id_golongan' => $gol,
        ]);
    }

    private function buatSpk(string $status = 'Selesai'): int
    {
        $idTransaksi = DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'UJI-BUKTI-001', 'tipe_order' => 'Reguler', 'id_konsumen' => $this->idKonsumen,
            'id_user_kasir' => $this->admin->id_user, 'tgl_order' => now(), 'total_bayar' => 100000,
            'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif', 'status_order' => 'Diterima Kasir',
        ]);

        $idDetail = DB::table('transaksi_detail')->insertGetId([
            'id_transaksi' => $idTransaksi, 'id_produk' => $this->idProduk, 'nama_file' => 'banner-bukti.jpg',
            'p_ukuran' => 100, 'l_ukuran' => 200, 'qty' => 1, 'qty_cetak' => 1, 'subtotal' => 100000,
            'status_spk' => $status,
        ]);

        DB::table('transaksi_detail_bahan_pakai')->insert([
            'id_detail' => $idDetail, 'id_bahan' => $this->idBahan, 'qty_pakai' => 2.5, 'is_tinta' => false,
        ]);

        DB::table('qc_inspeksi')->insert([
            'nomor' => 'QC-UJI-001', 'id_detail' => $idDetail, 'tanggal' => now()->toDateString(),
            'qty_diperiksa' => 1, 'qty_lolos' => 1, 'qty_reject' => 0, 'hasil' => 'Lulus',
            'id_user' => $this->admin->id_user, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $this->admin->id_user, 'user_label' => 'operator.uji', 'event' => 'updated',
            'auditable_type' => 'transaksi_detail', 'auditable_id' => $idDetail,
            'keterangan' => "SPK item #{$idDetail} diselesaikan", 'created_at' => now(),
        ]);

        return $idDetail;
    }

    public function test_bukti_selesai_memuat_identitas_item_bahan_dan_qc(): void
    {
        $idDetail = $this->buatSpk('Selesai');

        $response = $this->actingAs($this->admin)->get(route('produksi.bukti-selesai', [
            'id' => $idDetail, 'format' => 'thermal',
        ]));

        $response->assertOk();
        $response->assertSee('Bukti Penyelesaian SPK');
        $response->assertSee('SELESAI');
        $response->assertSee('#'.$idDetail);
        $response->assertSee('UJI-BUKTI-001');
        $response->assertSee('banner-bukti.jpg');
        $response->assertSee('KONSUMEN BUKTI SELESAI');
        $response->assertSee('Lem Uji');
        $response->assertSee('ml');
        $response->assertSee('operator.uji');
        $response->assertSee('Lulus');
        $response->assertSee('Bukti penyelesaian produksi', false);
    }

    public function test_bukti_selesai_ditolak_untuk_spk_yang_belum_selesai(): void
    {
        $idDetail = $this->buatSpk('Cetak');

        $this->actingAs($this->admin)
            ->get(route('produksi.bukti-selesai', ['id' => $idDetail, 'format' => 'thermal']))
            ->assertForbidden();
    }

    public function test_bukti_selesai_404_untuk_item_yang_tidak_ada(): void
    {
        $this->actingAs($this->admin)
            ->get(route('produksi.bukti-selesai', ['id' => 999999, 'format' => 'thermal']))
            ->assertNotFound();
    }
}
