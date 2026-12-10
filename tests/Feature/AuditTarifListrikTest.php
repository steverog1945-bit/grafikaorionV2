<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\PenjualanCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Audit tarif listrik: tampilan, pembukuan, dan HPP.
 *
 * Semua angka di sini SINTETIS (data uji), bukan data pemilik/produksi.
 * Uji ini ditulis untuk membuktikan cacat sebelum diperbaiki:
 *  - halaman memakai <form> bersarang (tombol hapus overhead tidak berfungsi);
 *  - jumlah titik ditulis mati "(3 titik)";
 *  - edit nota tidak menghitung ulang hpp_printing/hpp_curring;
 *  - edit item yang tidak berubah tetap menghitung ulang overhead;
 *  - konversi penawaran menjadi nota tidak mengisi HPP listrik/overhead;
 *  - belum ada jalur impor data titik/overhead/pemetaan.
 */
class AuditTarifListrikTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);

        AppSetting::create(['nama_aplikasi' => 'Uji Audit Tarif Listrik']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function titik(string $nama, float $tagihan, float $kwh): int
    {
        return (int) DB::table('listrik_titik')->insertGetId([
            'nama' => $nama,
            'tagihan_per_bulan' => $tagihan,
            'kwh_per_bulan' => $kwh,
            'periode' => '2026-11',
            'catatan' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function mesin(string $nama, array $override = []): int
    {
        return (int) DB::table('mesin')->insertGetId(array_merge([
            'nama_mesin' => $nama,
            'tipe_mesin' => 'Uji',
            'printing_daya_watt' => 1000,
            'printing_faktor_beban_persen' => 100,
        ], $override));
    }

    private function item(int $idProduk, int $qty = 2, float $subtotal = 100000): array
    {
        return [
            'id_produk' => $idProduk,
            'nama_file' => 'uji.pdf',
            'thumbnail' => '',
            'thumbnail_preview' => '',
            'catatan_produksi' => '',
            'p' => 1,
            'l' => 1,
            'p_bahan' => 0,
            'l_bahan' => 0,
            'qty_input' => $qty,
            'id_finishing' => null,
            'biaya_finishing' => 0,
            'biaya_cetak' => 0,
            'biaya_minimum' => 0,
            'biaya_desain' => 0,
            'file_siap_cetak' => false,
            'id_desainer' => 0,
            'status_urgensi' => 'Normal',
            'status_finishing' => 'Standar',
            'subtotal' => $subtotal,
            'finishing_list' => [],
            'is_minimum_order' => false,
        ];
    }

    private function transaksi(string $nomor, string $tanggal, int $idKonsumen): int
    {
        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $this->admin->id_user,
            'tgl_order' => $tanggal,
            'total_bayar' => 500000,
            'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif',
            'status_collecting' => 'Belum Diambil',
        ]);
    }

    private function konsumen(): int
    {
        $idGol = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail']);

        return (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Pelanggan Uji',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGol,
        ]);
    }

    /** Apakah HTML punya <form> di dalam <form> (HTML tidak mengizinkannya). */
    private function adaFormBersarang(string $html): bool
    {
        preg_match_all('/<\/?form\b/i', $html, $cocok);

        $kedalaman = 0;
        foreach ($cocok[0] as $tag) {
            if (str_starts_with($tag, '</')) {
                $kedalaman--;
                continue;
            }

            $kedalaman++;
            if ($kedalaman > 1) {
                return true;
            }
        }

        return false;
    }

    public function test_halaman_tarif_tidak_memakai_form_bersarang_dan_jumlah_titik_dinamis(): void
    {
        $this->titik('Titik Uji A', 1200000, 1000);
        $this->titik('Titik Uji B', 800000, 500);

        $html = $this->get(route('tarif-listrik.index'))->assertOk()->getContent();

        $this->assertFalse(
            $this->adaFormBersarang($html),
            'Halaman tarif listrik tidak boleh memakai <form> bersarang; tombol hapus di dalam form simpan tidak akan mengirim ke rute hapus.'
        );

        $this->assertStringContainsString(
            'Listrik (2 titik)',
            $html,
            'Jumlah titik harus mengikuti data, bukan angka mati.'
        );
        $this->assertStringNotContainsString('Listrik (3 titik)', $html);
    }

    public function test_edit_item_menghitung_ulang_hpp_printing_dan_curring(): void
    {
        $idMesin = $this->mesin('Mesin DTF Uji', [
            'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000,
            'curring_daya_watt' => 2000,
            'curring_faktor_beban_persen' => 100,
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Edit',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 1,
            'curring_jam_per_unit' => 1,
            'status' => 'aktif',
        ]);

        // Tarif default Rp 1.000/kWh -> printing Rp 1.000/jam, curring Rp 2.000/jam.
        AppSetting::current()->update(['tarif_listrik_per_kwh' => 1000]);

        $idTransaksi = $this->transaksi('INV-AUDIT-EDIT', '2026-12-09 09:00:00', $this->konsumen());
        $item = $this->item($idProduk, 2);

        [$idDetail] = app(PenjualanCheckoutService::class)->tulisItemProduk(
            $item, $idTransaksi, 'AUDIT-EDIT', 'Uji audit', false
        );

        $this->assertSame(2000.0, (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_printing'));
        $this->assertSame(4000.0, (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_curring'));

        // Qty 2 -> 4 saat koreksi nota. HPP listrik WAJIB ikut qty baru.
        $itemBaru = $this->item($idProduk, 4, 200000);
        app(PenjualanCheckoutService::class)->perbaruiBarisItemProduk(
            $itemBaru, $idDetail, ['persen' => 0, 'komisi' => 0], 4
        );

        $baris = DB::table('transaksi_detail')->where('id_detail', $idDetail)->first();
        $this->assertSame(4000.0, (float) $baris->hpp_printing, 'hpp_printing harus dihitung ulang setelah qty berubah.');
        $this->assertSame(8000.0, (float) $baris->hpp_curring, 'hpp_curring harus dihitung ulang setelah qty berubah.');
    }

    public function test_item_tetap_tidak_menghitung_ulang_overhead(): void
    {
        $idMesin = $this->mesin('Mesin Overhead Uji');
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Overhead Tetap',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 1,
            'curring_jam_per_unit' => 0,
            'status' => 'aktif',
        ]);
        $idKonsumen = $this->konsumen();

        // Overhead Rp 1.000.000; November 10 jam mesin -> Rp 100.000/jam.
        DB::table('biaya_overhead_bulanan')->insert([
            'nama' => 'Overhead Uji', 'kategori' => 'uji', 'nominal' => 1000000, 'aktif' => true,
        ]);
        $idNov = $this->transaksi('INV-AUDIT-NOV', '2026-11-10 09:00:00', $idKonsumen);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idNov, 'id_produk' => $idProduk, 'nama_file' => 'nov.pdf',
            'p_ukuran' => 1, 'l_ukuran' => 1, 'qty' => 10, 'subtotal' => 100000, 'status_spk' => 'Selesai',
        ]);

        $idDes = $this->transaksi('INV-AUDIT-DES', '2026-12-09 09:00:00', $idKonsumen);
        $item = $this->item($idProduk, 2);

        [$idDetail] = app(PenjualanCheckoutService::class)->tulisItemProduk(
            $item, $idDes, 'AUDIT-OVH', 'Uji audit', false
        );

        $this->assertSame(200000.0, (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_overhead'));

        // Nominal overhead berubah SETELAH nota tersimpan. Item yang tidak
        // berubah tidak boleh ikut berubah (order lama tidak dihitung ulang).
        DB::table('biaya_overhead_bulanan')->update(['nominal' => 2000000]);

        app(PenjualanCheckoutService::class)->perbaruiBarisItemProduk(
            $item, $idDetail, ['persen' => 0, 'komisi' => 0], 2, false
        );

        $this->assertSame(
            200000.0,
            (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_overhead'),
            'Item yang tidak berubah tidak boleh memakai tarif overhead baru.'
        );
    }

    public function test_konversi_penawaran_menjadi_nota_mengisi_hpp_printing(): void
    {
        $idMesin = $this->mesin('Mesin Penawaran Uji');
        $idGol = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail']);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Pelanggan Penawaran',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGol,
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Penawaran Uji',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 1,
            'curring_jam_per_unit' => 0,
            'status' => 'aktif',
        ]);
        DB::table('setting_harga')->insert([
            'id_produk' => $idProduk, 'id_golongan' => $idGol, 'harga_jual' => 100000,
        ]);
        AppSetting::current()->update(['tarif_listrik_per_kwh' => 1000]);

        // Kas wajib open untuk membuat nota dari penawaran.
        DB::table('kas_harian')->insert([
            'tgl_kas' => '2026-12-09', 'id_user' => $this->admin->id_user,
            'saldo_awal' => 500000, 'saldo_akhir' => 500000, 'status_lock' => 'open',
        ]);

        $quotation = \App\Services\QuotationService::simpan([
            'tanggal' => now()->toDateString(),
            'berlaku_sampai' => now()->addDays(7)->toDateString(),
            'id_konsumen' => $idKonsumen,
            'nama_pelanggan' => '',
            'diskon' => 0,
            'items' => [[
                'tipe' => 'Produk', 'id_produk' => $idProduk, 'p' => 0, 'l' => 0, 'qty' => 2,
            ]],
        ]);
        \App\Services\QuotationService::kirim($quotation);
        \App\Services\QuotationService::tanggapi($quotation->fresh(), 'Disetujui');

        $this->post(route('quotation.buat-nota', $quotation->id))->assertRedirect();

        $detail = DB::table('transaksi_detail')->orderByDesc('id_detail')->first();
        $this->assertNotNull($detail, 'Nota dari penawaran harus terbentuk.');
        $this->assertSame(
            2000.0,
            (float) $detail->hpp_printing,
            'Nota dari penawaran harus mengisi HPP listrik (1.000 W x 1 jam x Rp 1.000 x 2 unit).'
        );
    }

    public function test_impor_data_tarif_listrik_tanpa_membuat_mesin_baru(): void
    {
        $idMesinA = $this->mesin('Mesin Impor A');
        $idMesinB = $this->mesin('Mesin Impor B');
        $jumlahMesin = (int) DB::table('mesin')->count();

        $isi = [
            'periode' => '2026-11',
            'titik' => [
                ['nama' => 'Titik Impor A', 'tagihan_per_bulan' => 1200000, 'kwh_per_bulan' => 1000],
                ['nama' => 'Titik Impor B', 'tagihan_per_bulan' => 800000, 'kwh_per_bulan' => 500],
            ],
            'mesin' => [
                'Mesin Impor A' => 'Titik Impor A',
                'Mesin Impor B' => 'Titik Impor B',
                'Mesin Tidak Ada' => 'Titik Impor A',
            ],
            'overhead' => [
                ['nama' => 'Overhead Impor', 'kategori' => 'uji', 'nominal' => 500000, 'aktif' => true],
            ],
            'terapkan_tarif' => true,
        ];

        $berkas = UploadedFile::fake()->createWithContent('tarif.json', json_encode($isi));

        $res = $this->post(route('tarif-listrik.impor'), ['berkas' => $berkas]);

        $res->assertRedirect();
        $res->assertSessionHas('success');
        $res->assertSessionHas('peringatan');

        $this->assertSame($jumlahMesin, (int) DB::table('mesin')->count(), 'Impor tidak boleh membuat mesin baru.');
        $this->assertSame(2, (int) DB::table('listrik_titik')->count());
        $this->assertSame(1, (int) DB::table('biaya_overhead_bulanan')->count());

        $titikA = (int) DB::table('listrik_titik')->where('nama', 'Titik Impor A')->value('id');
        $this->assertSame($titikA, (int) DB::table('mesin')->where('id_mesin', $idMesinA)->value('titik_listrik_id'));
        $this->assertSame(1200.0, (float) DB::table('mesin')->where('id_mesin', $idMesinA)->value('tarif_listrik_per_kwh'));
        $this->assertSame(1600.0, (float) DB::table('mesin')->where('id_mesin', $idMesinB)->value('tarif_listrik_per_kwh'));

        $this->assertStringContainsString(
            'Mesin Tidak Ada',
            (string) session('peringatan'),
            'Nama mesin yang tidak ada harus dilaporkan, bukan dibuat otomatis.'
        );
    }

    /**
     * Berkas data pemilik (docs/reviews/assets/tarif-listrik-2026-11.json)
     * diimpor apa adanya ke DB SINTETIS. Membuktikan angka survey benar-benar
     * masuk lewat jalur operator (bukan konstanta kode) dan tarif titik
     * dihitung dari tagihan/kWh, tanpa membuat mesin baru.
     */
    public function test_impor_berkas_data_pemilik_menghasilkan_tarif_titik(): void
    {
        foreach (['Pengda', 'Rhino DTF', 'Epson F7270', 'Century Star', 'Epson S80670', 'Roland G540', 'Konica Minolta', 'Laminasi Roll A3', 'Flora Outdoor'] as $nama) {
            $this->mesin($nama);
        }
        $jumlahMesin = (int) DB::table('mesin')->count();

        $berkas = new UploadedFile(
            base_path('docs/reviews/assets/tarif-listrik-2026-11.json'),
            'tarif-listrik-2026-11.json',
            'application/json',
            null,
            true
        );

        $res = $this->post(route('tarif-listrik.impor'), ['berkas' => $berkas]);

        $res->assertRedirect();
        $res->assertSessionHas('success');
        $res->assertSessionMissing('peringatan');

        $this->assertSame($jumlahMesin, (int) DB::table('mesin')->count(), 'Impor tidak boleh membuat mesin baru.');
        $this->assertSame(3, (int) DB::table('listrik_titik')->count());
        $this->assertSame(2, (int) DB::table('biaya_overhead_bulanan')->count());
        $this->assertSame(
            11835000.0,
            (float) DB::table('biaya_overhead_bulanan')->where('aktif', true)->sum('nominal'),
            'Air PAM + Gaji Staf sesuai berkas pemilik.'
        );

        // Tarif efektif = tagihan / kWh rekening (dibulatkan 2 desimal).
        $this->assertSame(1449.33, (float) DB::table('mesin')->where('nama_mesin', 'Pengda')->value('tarif_listrik_per_kwh'));
        $this->assertSame(1445.66, (float) DB::table('mesin')->where('nama_mesin', 'Epson S80670')->value('tarif_listrik_per_kwh'));
        $this->assertSame(1557.63, (float) DB::table('mesin')->where('nama_mesin', 'Flora Outdoor')->value('tarif_listrik_per_kwh'));

        // Pemetaan memakai nama titik di berkas, tanpa membuat titik baru.
        $idTitik3 = (int) DB::table('listrik_titik')->where('nama', 'Titik 3')->value('id');
        $this->assertSame(
            $idTitik3,
            (int) DB::table('mesin')->where('nama_mesin', 'Flora Outdoor')->value('titik_listrik_id')
        );
    }
}
