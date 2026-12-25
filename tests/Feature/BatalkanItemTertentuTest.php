<?php

namespace Tests\Feature;

use App\Http\Controllers\KonsumenDepositController;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PEMBATALAN ITEM TERTENTU (khusus Administrator).
 *
 * Yang diuji:
 *  - Hanya Administrator (role non-admin ditolak 403, termasuk yang punya izin menu penjualan).
 *  - Validasi input (item_ids & alasan wajib; item_ids string JSON tetap diterima).
 *  - Hanya item yang dipilih yang berubah menjadi Batal; item lain (termasuk
 *    yang Selesai) tetap utuh status, stok, dan jurnalnya.
 *  - Stok, HPP, dan jurnal pendapatan dibalik selektif hanya untuk item terpilih.
 *  - Bila semua item dibatalkan: nota menjadi Dibatalkan dan uang terbayar
 *    dikreditkan menjadi saldo deposit pelanggan.
 *  - Pembatalan sebagian ditolak bila total baru lebih kecil dari uang terbayar.
 *  - Klik ganda / permintaan ulang tidak membalik stok & jurnal dua kali.
 */
class BatalkanItemTertentuTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasir;

    private int $idProduk;

    private int $idBahan;

    private int $idKonsumen;

    private int $idGolongan;

    protected function setUp(): void
    {
        parent::setUp();

        $rAdmin = Role::factory()->create(['nama_role' => 'Administrator']);
        DB::table('roles')->where('id_role', $rAdmin->id_role)->update(['boleh_lihat_harga' => true]);
        $this->admin = User::factory()->create(['id_role' => $rAdmin->id_role]);

        // Kasir punya izin menu penjualan supaya yang menolak adalah middleware
        // hanya.admin (bukan CheckMenuAccess).
        $rKasir = Role::factory()->create(['nama_role' => 'Kasir']);
        DB::table('menus')->insertOrIgnore(['id_menu' => 3, 'nama_menu' => 'Transaksi Baru', 'url_link' => 'penjualan', 'parent_id' => 0]);
        DB::table('role_permissions')->insert([
            'id_role' => $rKasir->id_role, 'id_menu' => 3,
            'can_view' => 1, 'can_add' => 1, 'can_edit' => 1, 'can_delete' => 1,
        ]);
        $this->kasir = User::factory()->create(['id_role' => $rKasir->id_role]);

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'MESIN UJI', 'tipe_mesin' => 'Direct Print']);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'K']);
        $m2 = DB::table('satuan')->insertGetId(['nama_satuan' => 'm2', 'nilai_konversi' => 1]);
        $this->idBahan = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'TC1', 'nama_bahan' => 'TC Textile Uji', 'id_mesin' => $mesin, 'id_kategori' => $kat,
            'stok' => 100, 'nilai_konversi' => 1, 'lebar_roll' => 1.2, 'satuan_stok' => 'm2',
            'id_satuan_hitung' => $m2, 'id_satuan_stok' => $m2, 'status' => 'aktif',
            'harga_rata_rata' => 1000,
        ]);
        $this->idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Batal', 'metode_hitung' => 'ukuran', 'status' => 'aktif',
        ]);
        DB::table('bom_detail')->insert([
            'id_produk' => $this->idProduk, 'id_bahan' => $this->idBahan, 'cara_hitung_pemakaian' => '(P*L)/10000',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->idGolongan = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $this->idKonsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Uji Batal', 'telepon' => '0812', 'alamat' => '-', 'id_golongan' => $this->idGolongan,
        ]);
        DB::table('setting_harga')->insert([
            'id_produk' => $this->idProduk, 'id_golongan' => $this->idGolongan,
            'range_min' => 0, 'range_max' => null, 'harga_jual' => 50000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Buat nota lengkap dengan item produk, snapshot bahan, kartu stok OUT,
     * dan jurnal penjualan (pendapatan + HPP) yang konsisten.
     *
     * @param  array<int, array{nama?: string, harga?: float, hpp?: float, status?: string, pakai?: float}>  $items
     * @param  array<string, mixed>  $override  kolom tambahan/penimpa transaksi
     * @return array{id_transaksi: int, id_details: array<int, int>}
     */
    private function buatNota(string $nomor, array $items, array $override = []): array
    {
        $total = 0.0;
        $totalHpp = 0.0;

        $idTransaksi = DB::table('transaksi')->insertGetId(array_merge([
            'nomor_nota' => $nomor, 'tipe_order' => 'Reguler', 'id_konsumen' => $this->idKonsumen,
            'id_user_kasir' => $this->admin->id_user, 'tgl_order' => now(), 'total_bayar' => 0,
            'status_pembayaran' => 'Belum Bayar', 'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir', 'status_collecting' => 'Belum Diambil',
            'diskon' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $override));

        $idDetails = [];
        $stokSekarang = (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok');

        foreach (array_values($items) as $i => $item) {
            $harga = (float) ($item['harga'] ?? 50000);
            $hpp = (float) ($item['hpp'] ?? 1000);
            $status = (string) ($item['status'] ?? 'Selesai');
            $pakai = (float) ($item['pakai'] ?? 1);

            $idDetail = DB::table('transaksi_detail')->insertGetId([
                'id_transaksi' => $idTransaksi, 'id_produk' => $this->idProduk,
                'nama_file' => (string) ($item['nama'] ?? "file{$i}.pdf"),
                'p_ukuran' => 100, 'l_ukuran' => 100, 'qty' => 1, 'subtotal' => $harga,
                'status_urgensi' => 'Normal', 'status_finishing' => 'Standar', 'status_spk' => $status,
                'biaya_cetak' => $harga, 'biaya_desain' => 0, 'biaya_finishing' => 0,
                'harga_jual_snapshot' => $harga, 'hpp_snapshot' => $hpp,
            ]);
            $idDetails[] = $idDetail;

            if ($pakai > 0) {
                DB::table('transaksi_detail_bahan_pakai')->insert([
                    'id_detail' => $idDetail, 'id_bahan' => $this->idBahan, 'qty_pakai' => $pakai, 'is_tinta' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $stokSebelum = $stokSekarang;
                $stokSekarang -= $pakai;
                DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->update(['stok' => $stokSekarang]);
                DB::table('kartu_stok')->insert([
                    'id_bahan' => $this->idBahan, 'tanggal' => now(), 'tipe' => 'OUT', 'qty' => $pakai,
                    'stok_sebelum' => $stokSebelum, 'stok_sesudah' => $stokSekarang,
                    'referensi' => $nomor, 'keterangan' => 'Pemakaian produksi order ' . $nomor,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $total += $harga;
            $totalHpp += $hpp;
        }

        DB::table('transaksi')->where('id_transaksi', $idTransaksi)->update(['total_bayar' => $total]);
        if ($total > 0) {
            AccountingService::postPenjualan($nomor, $total, $totalHpp);
        }

        return ['id_transaksi' => (int) $idTransaksi, 'id_details' => $idDetails];
    }

    private function bayar(int $idTransaksi, string $nomor, float $nominal): void
    {
        DB::table('pembayaran_riwayat')->insert([
            'id_transaksi' => $idTransaksi, 'nominal' => $nominal, 'metode' => 'Tunai',
            'tgl_bayar' => now(),
        ]);
        AccountingService::postPembayaran($nomor, $nominal, 'Tunai');
    }

    private function stok(): float
    {
        return (float) DB::table('bahan_baku')->where('id_bahan', $this->idBahan)->value('stok');
    }

    /** Saldo akun dalam konvensi debit - kredit. */
    private function saldo(string $kode): float
    {
        $r = DB::table('jurnal_umum')->where('kode_akun', $kode)
            ->selectRaw('COALESCE(SUM(debet), 0) AS d, COALESCE(SUM(kredit), 0) AS k')->first();

        return round((float) $r->d - (float) $r->k, 2);
    }

    private function jurnalSeimbang(): void
    {
        $this->assertEquals(
            round((float) DB::table('jurnal_umum')->sum('debet'), 2),
            round((float) DB::table('jurnal_umum')->sum('kredit'), 2),
            'Jurnal umum harus seimbang'
        );
    }

    public function test_non_admin_ditolak_403(): void
    {
        $nota = $this->buatNota('INV-BATAL-NA', [['nama' => 'a.pdf']]);

        $this->actingAs($this->kasir)
            ->postJson("/penjualan/{$nota['id_transaksi']}/batalkan-item", [
                'item_ids' => [$nota['id_details'][0]],
                'alasan' => 'Coba batalkan',
            ])
            ->assertForbidden();

        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $nota['id_details'][0])->value('status_spk'));
        $this->assertEquals(99.0, $this->stok());
    }

    public function test_validasi_item_ids_dan_alasan_wajib(): void
    {
        $nota = $this->buatNota('INV-BATAL-VAL', [['nama' => 'a.pdf']]);
        $url = "/penjualan/{$nota['id_transaksi']}/batalkan-item";

        $this->actingAs($this->admin)->postJson($url, ['item_ids' => [$nota['id_details'][0]]])
            ->assertStatus(422)->assertJsonValidationErrors(['alasan']);

        $this->actingAs($this->admin)->postJson($url, ['alasan' => 'Salah ukuran'])
            ->assertStatus(422)->assertJsonValidationErrors(['item_ids']);

        $this->actingAs($this->admin)->postJson($url, ['item_ids' => [], 'alasan' => 'Salah ukuran'])
            ->assertStatus(422)->assertJsonValidationErrors(['item_ids']);

        $this->actingAs($this->admin)->postJson($url, ['item_ids' => ['bukan-angka'], 'alasan' => 'Salah ukuran'])
            ->assertStatus(422);

        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $nota['id_details'][0])->value('status_spk'));
    }

    public function test_item_bukan_milik_nota_ditolak(): void
    {
        $nota = $this->buatNota('INV-BATAL-A', [['nama' => 'a.pdf']]);
        $notaLain = $this->buatNota('INV-BATAL-B', [['nama' => 'b.pdf']]);

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$nota['id_transaksi']}/batalkan-item", [
                'item_ids' => [$notaLain['id_details'][0]],
                'alasan' => 'Salah ukuran',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $notaLain['id_details'][0])->value('status_spk'));
        $this->assertEquals(98.0, $this->stok());
    }

    public function test_pembatalan_sebagian_hanya_menyentuh_item_terpilih(): void
    {
        $nota = $this->buatNota('INV-BATAL-PARSIAL', [
            ['nama' => 'dibatalkan.pdf', 'harga' => 50000, 'hpp' => 1000],
            ['nama' => 'tetap.pdf', 'harga' => 50000, 'hpp' => 1000],
        ]);
        [$idBatal, $idTetap] = $nota['id_details'];
        $id = $nota['id_transaksi'];

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$id}/batalkan-item", [
                'item_ids' => [$idBatal],
                'alasan' => 'Salah ukuran',
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'status_nota' => 'Aktif',
                'total_bayar' => 50000.0,
                'dibatalkan_item_count' => 1,
                'sisa_item_aktif' => 1,
            ]);

        // Status item: hanya item terpilih menjadi Batal; item Selesai lain utuh.
        $this->assertSame('Batal', DB::table('transaksi_detail')->where('id_detail', $idBatal)->value('status_spk'));
        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $idTetap)->value('status_spk'));

        // Stok hanya kembali 1 m2 (milik item yang dibatalkan). Snapshot item
        // yang tidak dipilih tetap ada.
        $this->assertEquals(99.0, $this->stok());
        $this->assertDatabaseHas('kartu_stok', [
            'id_bahan' => $this->idBahan, 'tipe' => 'IN',
            'referensi' => "BATAL-ITEM-{$id}-{$idBatal}", 'qty' => 1,
        ]);
        $this->assertSame(0, DB::table('kartu_stok')->where('tipe', 'IN')->where('referensi', "BATAL-ITEM-{$id}-{$idTetap}")->count());
        $this->assertDatabaseMissing('transaksi_detail_bahan_pakai', ['id_detail' => $idBatal]);
        $this->assertDatabaseHas('transaksi_detail_bahan_pakai', ['id_detail' => $idTetap]);

        // Nota tetap Aktif; total baru = subtotal item tersisa (tanpa diskon).
        $trx = DB::table('transaksi')->where('id_transaksi', $id)->first();
        $this->assertSame('Aktif', $trx->status_nota);
        $this->assertSame('Diterima Kasir', $trx->status_order);
        $this->assertEquals(50000.0, (float) $trx->total_bayar);
        $this->assertSame('Belum Bayar', $trx->status_pembayaran);
        $this->assertNull($trx->alasan_batal_nota);

        // Jurnal: pendapatan tinggal 50.000 (item tersisa), HPP tinggal 1.000.
        $this->assertEquals(-50000.0, $this->saldo('4000'));
        $this->assertEquals(50000.0, $this->saldo('1100'));
        $this->assertEquals(1000.0, $this->saldo('5000'));
        $this->assertEquals(-1000.0, $this->saldo('1200'));
        $this->jurnalSeimbang();

        // Jejak audit perubahan item dan nota tercatat.
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'updated', 'auditable_type' => 'transaksi_detail', 'auditable_id' => $idBatal,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'updated', 'auditable_type' => 'transaksi', 'auditable_id' => $id,
        ]);
    }

    public function test_item_ids_berupa_string_json_tetap_diterima(): void
    {
        $nota = $this->buatNota('INV-BATAL-JSON', [['nama' => 'a.pdf']]);
        $idDetail = $nota['id_details'][0];

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$nota['id_transaksi']}/batalkan-item", [
                'item_ids' => json_encode([$idDetail]),
                'alasan' => 'Salah input',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Batal', DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('status_spk'));
    }

    public function test_item_yang_sudah_batal_ditolak_tanpa_reversal_ganda(): void
    {
        $nota = $this->buatNota('INV-BATAL-DOBEL', [
            ['nama' => 'sudah-batal.pdf', 'status' => 'Batal'],
            ['nama' => 'aktif.pdf', 'status' => 'Selesai'],
        ]);
        [$idBatal, $idAktif] = $nota['id_details'];
        $id = $nota['id_transaksi'];

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$id}/batalkan-item", [
                'item_ids' => [$idBatal],
                'alasan' => 'Coba lagi',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Tidak ada stok yang dikembalikan, status item aktif tetap.
        $this->assertEquals(98.0, $this->stok());
        $this->assertSame(0, DB::table('kartu_stok')->where('tipe', 'IN')->count());
        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $idAktif)->value('status_spk'));
    }

    public function test_nota_sudah_diambil_atau_dibatalkan_ditolak(): void
    {
        $diambil = $this->buatNota('INV-BATAL-AMBIL', [['nama' => 'diambil.pdf']], ['status_collecting' => 'Sudah Diambil']);
        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$diambil['id_transaksi']}/batalkan-item", [
                'item_ids' => [$diambil['id_details'][0]],
                'alasan' => 'Salah ukuran',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $diambil['id_details'][0])->value('status_spk'));

        $dibatalkan = $this->buatNota('INV-BATAL-NOTA', [['nama' => 'batal.pdf']], ['status_nota' => 'Dibatalkan']);
        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$dibatalkan['id_transaksi']}/batalkan-item", [
                'item_ids' => [$dibatalkan['id_details'][0]],
                'alasan' => 'Salah ukuran',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Dua nota di atas masing-masing memotong 1 m2 saat dibuat.
        $this->assertEquals(98.0, $this->stok());
        $this->assertSame(0, DB::table('kartu_stok')->where('tipe', 'IN')->count());
    }

    public function test_pembatalan_sebagian_ditolak_bila_total_baru_lebih_kecil_dari_uang_terbayar(): void
    {
        $nota = $this->buatNota('INV-BATAL-LEBIH', [
            ['nama' => 'a.pdf', 'harga' => 50000],
            ['nama' => 'b.pdf', 'harga' => 50000],
        ]);
        $id = $nota['id_transaksi'];
        $this->bayar($id, 'INV-BATAL-LEBIH', 100000);

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$id}/batalkan-item", [
                'item_ids' => [$nota['id_details'][0]],
                'alasan' => 'Salah ukuran',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Semua utuh: tidak ada item batal, stok tetap, uang tidak jadi deposit.
        $this->assertSame('Selesai', DB::table('transaksi_detail')->where('id_detail', $nota['id_details'][0])->value('status_spk'));
        $this->assertEquals(98.0, $this->stok());
        $this->assertEquals(100000.0, (float) DB::table('transaksi')->where('id_transaksi', $id)->value('total_bayar'));
        $this->assertSame(0, DB::table('konsumen_deposit')->count());
        $this->assertSame(0, DB::table('kartu_stok')->where('tipe', 'IN')->count());
    }

    public function test_semua_item_dibatalkan_menjadi_nota_dibatalkan_dan_uang_jadi_deposit(): void
    {
        $nota = $this->buatNota('INV-BATAL-SEMUA', [
            ['nama' => 'a.pdf', 'harga' => 50000, 'hpp' => 1000],
            ['nama' => 'b.pdf', 'harga' => 50000, 'hpp' => 1000],
        ]);
        $id = $nota['id_transaksi'];
        $this->bayar($id, 'INV-BATAL-SEMUA', 100000);

        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$id}/batalkan-item", [
                'item_ids' => $nota['id_details'],
                'alasan' => 'Konsumen membatalkan semua',
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'status_nota' => 'Dibatalkan',
                'total_bayar' => 0.0,
                'dibatalkan_item_count' => 2,
                'sisa_item_aktif' => 0,
            ]);

        $trx = DB::table('transaksi')->where('id_transaksi', $id)->first();
        $this->assertSame('Dibatalkan', $trx->status_nota);
        $this->assertSame('Dibatalkan', $trx->status_order);
        $this->assertEquals(0.0, (float) $trx->total_bayar);
        $this->assertSame('Lunas', $trx->status_pembayaran);
        $this->assertSame('Konsumen membatalkan semua', $trx->alasan_batal_nota);
        $this->assertNotNull($trx->tgl_dibatalkan_nota);
        $this->assertEquals($this->admin->id_user, (int) $trx->id_user_pembatal_nota);

        // Semua item Batal, stok kembali penuh, tidak ada snapshot tersisa.
        $this->assertSame(2, DB::table('transaksi_detail')->where('id_transaksi', $id)->where('status_spk', 'Batal')->count());
        $this->assertEquals(100.0, $this->stok());
        $this->assertSame(0, DB::table('transaksi_detail_bahan_pakai')->count());
        $this->assertSame(2, DB::table('kartu_stok')->where('tipe', 'IN')->count());

        // Uang terbayar menjadi deposit pelanggan; Piutang nol; jurnal seimbang.
        $this->assertEquals(100000.0, KonsumenDepositController::saldoUntuk($this->idKonsumen, true));
        $this->assertDatabaseHas('konsumen_deposit', [
            'id_konsumen' => $this->idKonsumen, 'tipe' => 'Setoran', 'nominal' => 100000,
            'id_transaksi' => $id,
        ]);
        $this->assertEquals(0.0, $this->saldo('1100'));
        $this->assertEquals(-100000.0, $this->saldo('2100'));
        $this->assertEquals(0.0, $this->saldo('4000'));
        $this->assertEquals(0.0, $this->saldo('5000'));
        $this->assertEquals(0.0, $this->saldo('1200'));
        $this->jurnalSeimbang();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'created', 'auditable_type' => 'konsumen_deposit',
        ]);

        // Permintaan ulang (klik ganda) ditolak dan tidak menggandakan kredit/stok.
        $this->actingAs($this->admin)
            ->postJson("/penjualan/{$id}/batalkan-item", [
                'item_ids' => $nota['id_details'],
                'alasan' => 'Konsumen membatalkan semua',
            ])
            ->assertStatus(422);

        $this->assertEquals(100.0, $this->stok());
        $this->assertSame(1, DB::table('konsumen_deposit')->count());
        $this->assertSame(2, DB::table('kartu_stok')->where('tipe', 'IN')->count());
        $this->assertEquals(100000.0, KonsumenDepositController::saldoUntuk($this->idKonsumen, true));
    }

    public function test_klik_ganda_pembatalan_sebagian_tidak_membalik_stok_dua_kali(): void
    {
        $nota = $this->buatNota('INV-BATAL-GANDA', [
            ['nama' => 'a.pdf'],
            ['nama' => 'b.pdf'],
        ]);
        $id = $nota['id_transaksi'];
        $idBatal = $nota['id_details'][0];
        $payload = ['item_ids' => [$idBatal], 'alasan' => 'Salah ukuran'];

        $this->actingAs($this->admin)->postJson("/penjualan/{$id}/batalkan-item", $payload)->assertOk();
        $this->actingAs($this->admin)->postJson("/penjualan/{$id}/batalkan-item", $payload)->assertStatus(422);

        $this->assertEquals(99.0, $this->stok());
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'IN')->count());
        $this->assertEquals(-50000.0, $this->saldo('4000'));
        $this->jurnalSeimbang();
    }

    public function test_halaman_detail_admin_menampilkan_tombol_dan_data_item(): void
    {
        $nota = $this->buatNota('INV-BATAL-SHOW', [
            ['nama' => 'desain-banner.pdf', 'status' => 'Selesai'],
            ['nama' => 'sudah-batal.pdf', 'status' => 'Batal'],
        ]);

        $r = $this->actingAs($this->admin)->get("/penjualan/{$nota['id_transaksi']}");
        $r->assertOk();
        $r->assertSee('Batalkan Item Tertentu');
        $r->assertSee('desain-banner.pdf');
        $r->assertSee('sudah-batal.pdf');
        $r->assertSee('itemBatalData');
        $r->assertSee('batalkan-item');
    }
}
