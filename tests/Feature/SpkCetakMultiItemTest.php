<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Halaman SPK: aksi cetak untuk nota multi-item.
 *
 * Sebelumnya setiap baris nota (juga nota 3 item) menampilkan dua aksi cetak:
 * tautan "daftar SPK" kecil di bawah nama file DAN tombol cetak per item di
 * kolom Aksi. Untuk nota multi-item sekarang hanya boleh ada SATU aksi cetak:
 * tombol "Cetak N item" di sel konsumen baris pertama nota itu. Nota satu item
 * tetap memakai tombol cetak per item seperti sebelumnya.
 */
class SpkCetakMultiItemTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idProduk;

    private int $idKonsumen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN UJI MULTI', 'tipe_mesin' => 'Direct Print']);
        $this->idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Multi', 'metode_hitung' => 'ukuran', 'status' => 'Aktif',
            'id_mesin' => $mesin, 'spk_lengkap' => 1,
        ]);

        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $this->idKonsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Uji Multi', 'telepon' => '0812', 'alamat' => '-', 'id_golongan' => $gol,
        ]);
    }

    /** @return array{0:int,1:array<int>} id transaksi + daftar id_detail */
    private function buatNota(string $nomor, array $namaFile): array
    {
        $idTransaksi = DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor, 'tipe_order' => 'Reguler', 'id_konsumen' => $this->idKonsumen,
            'id_user_kasir' => $this->admin->id_user, 'tgl_order' => now(), 'total_bayar' => 100000,
            'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif', 'status_order' => 'Diterima Kasir',
        ]);

        $details = [];
        foreach ($namaFile as $nama) {
            $details[] = DB::table('transaksi_detail')->insertGetId([
                'id_transaksi' => $idTransaksi, 'id_produk' => $this->idProduk, 'nama_file' => $nama,
                'p_ukuran' => 100, 'l_ukuran' => 100, 'qty' => 1, 'subtotal' => 100000,
                'status_spk' => 'Antre',
            ]);
        }

        return [$idTransaksi, $details];
    }

    public function test_nota_multi_item_hanya_satu_aksi_cetak_di_kolom_aksi(): void
    {
        [$idMulti, $detailMulti] = $this->buatNota('MULTI-1', ['multi-a.jpg', 'multi-b.jpg', 'multi-c.jpg']);
        [$idTunggal, $detailTunggalArr] = $this->buatNota('TUNGGAL-1', ['solo.jpg']);
        $detailTunggal = $detailTunggalArr[0];

        $html = $this->actingAs($this->admin)->get('/spk?status_spk=Antre')->assertOk()->getContent();

        // Nota 3 item: tepat satu tautan daftar SPK, di kolom Aksi.
        $cetakSemua = route('spk.print-nota', ['id' => $idMulti, 'format' => 'thermal']);
        $this->assertSame(1, substr_count($html, $cetakSemua), 'nota multi-item hanya boleh punya satu tautan cetak daftar SPK');
        $this->assertSame(1, substr_count($html, 'Cetak 3 item'), 'satu tombol cetak 3 item di kolom Aksi');
        $this->assertSame(4, substr_count($html, 'spk-nota-row'), 'empat baris: 3 item satu nota + 1 nota tunggal');
        $this->assertSame(1, substr_count($html, 'spk-nota-start'), 'satu awal grup nota multi-item');
        $this->assertSame(1, substr_count($html, 'spk-nota-mid'), 'satu baris tengah grup nota multi-item');
        $this->assertSame(1, substr_count($html, 'spk-nota-end'), 'satu akhir grup nota multi-item');

        // Tidak ada lagi cetak per item untuk nota multi-item.
        foreach ($detailMulti as $idDetail) {
            $this->assertStringNotContainsString(
                route('spk.print', ['id' => $idDetail, 'format' => 'thermal']),
                $html,
                "cetak per item SPK #{$idDetail} tidak boleh tampil pada nota multi-item"
            );
        }

        // Nota satu item tetap memakai tombol cetak per item dan tidak punya tautan daftar.
        $this->assertStringContainsString(route('spk.print', ['id' => $detailTunggal, 'format' => 'thermal']), $html);
        $this->assertStringNotContainsString(route('spk.print-nota', ['id' => $idTunggal, 'format' => 'thermal']), $html);
    }
}
