<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\BiayaMesinHpp;
use App\Services\PenjualanCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrintingCurringHppTest extends TestCase
{
    use RefreshDatabase;

    public function test_h2_formula_printing_curring_per_unit_qty(): void
    {
        // Rhinotec DTF60 H2, synthetic nameplate + per-unit test data.
        $produk = (object) [
            'printing_jam_per_unit' => 0.2,
            'curring_jam_per_unit' => 0.3,
        ];
        $mesin = (object) [
            'nama_mesin' => 'RHINOTEC DTF60 H2',
            'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000,
            'curring_daya_watt' => 3200, // DTF60 H2; actual nameplate must be verified
            'printing_faktor_beban_persen' => 100,
            'curring_faktor_beban_persen' => 100,
        ];

        $hasil = BiayaMesinHpp::hitungItem($produk, $mesin, 3, 1444.70);

        $this->assertSame(866.82, $hasil['hpp_printing']);
        $this->assertSame(4160.74, $hasil['hpp_curring']);
        $this->assertSame(5027.56, $hasil['hpp_tambahan']);
        $this->assertSame(1.0, $hasil['printing_kwh_per_jam']);
        $this->assertSame(3.2, $hasil['curring_kwh_per_jam']);
        $this->assertSame(1444.70, $hasil['printing_rp_per_jam']);
        $this->assertSame(4623.04, $hasil['curring_rp_per_jam']);
    }

    public function test_checkout_adds_printing_curring_without_changing_hpp_snapshot_subtotal_or_journal_input(): void
    {
        AppSetting::create(['nama_aplikasi' => 'Uji HPP Printing Curring']);
        $setting = AppSetting::current();
        $setting->tarif_listrik_per_kwh = 1444.70;
        $setting->save();
        AppSetting::clearCache();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);

        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId([
            'nama_golongan' => 'Retail',
            'keterangan' => '-',
        ]);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Printing Curring',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGolongan,
        ]);
        $idTransaksi = (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'N-PRINT-CURRING-001',
            'tipe_order' => 'Reguler',
            'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $user->id_user,
            'tgl_order' => now(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'Lunas',
            'status_nota' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idMesin = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'RHINOTEC DTF60 H2',
            'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000,
            'curring_daya_watt' => 3200,
            'printing_faktor_beban_persen' => 100,
            'curring_faktor_beban_persen' => 100,
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'DTF60 H2 Uji',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 0.2,
            'curring_jam_per_unit' => 0.3,
            'status' => 'aktif',
        ]);

        $item = [
            'id_produk' => $idProduk,
            'nama_file' => 'uji.dtf',
            'thumbnail' => '',
            'thumbnail_preview' => '',
            'catatan_produksi' => '',
            'p' => 0,
            'l' => 0,
            'p_bahan' => 0,
            'l_bahan' => 0,
            'qty_input' => 3,
            'id_finishing' => null,
            'biaya_finishing' => 0,
            'biaya_cetak' => 0,
            'biaya_minimum' => 0,
            'biaya_desain' => 0,
            'file_siap_cetak' => false,
            'id_desainer' => 0,
            'status_urgensi' => 'Normal',
            'status_finishing' => 'Standar',
            'subtotal' => 100000,
            'finishing_list' => [],
            'is_minimum_order' => false,
        ];

        [$idDetail, $hppMaterialReturned] = app(PenjualanCheckoutService::class)->tulisItemProduk(
            $item, $idTransaksi, 'UJI-PRINTING-CURRING', 'Uji', false
        );

        $baris = DB::table('transaksi_detail')->where('id_detail', $idDetail)->first();

        $this->assertSame(866.82, (float) $baris->hpp_printing);
        $this->assertSame(4160.74, (float) $baris->hpp_curring);
        $this->assertSame(0.0, (float) $baris->hpp_snapshot);
        $this->assertSame(100000.0, (float) $baris->subtotal);
        $this->assertSame(0.0, $hppMaterialReturned); // returned accumulator masih material only; printing + curring tidak di-jurnal ganda
        $this->assertSame(5027.56, round((float) $baris->hpp_snapshot + (float) $baris->hpp_printing + (float) $baris->hpp_curring, 2));
    }

    public function test_master_mesin_produk_dan_tarif_printing_curring_disimpan(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($user);

        $this->post(url('mesin'), [
            'nama_mesin' => 'RHINOTEC DTF60 H2',
            'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000,
            'curring_daya_watt' => 3200,
            'printing_faktor_beban_persen' => 100,
            'curring_faktor_beban_persen' => 100,
            'tampil_divisi' => 1,
        ])->assertRedirect();

        $idMesin = (int) DB::table('mesin')->where('nama_mesin', 'RHINOTEC DTF60 H2')->value('id_mesin');
        $this->assertGreaterThan(0, $idMesin);
        $this->assertSame(1000, (int) DB::table('mesin')->where('id_mesin', $idMesin)->value('printing_daya_watt'));
        $this->assertSame(3200, (int) DB::table('mesin')->where('id_mesin', $idMesin)->value('curring_daya_watt'));
        $this->assertSame(100.0, (float) DB::table('mesin')->where('id_mesin', $idMesin)->value('printing_faktor_beban_persen'));

        $this->post(url('produk'), [
            'nama_produk' => 'DTF60 H2 Uji Master',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 0.2,
            'curring_jam_per_unit' => 0.3,
            'id_bahan' => [0],
            'barcode' => 'DTF60-H2-TEST',
        ])->assertRedirect();

        $produk = DB::table('produk')->where('nama_produk', 'DTF60 H2 Uji Master')->first();
        $this->assertNotNull($produk, 'Produk tidak tersimpan');
        $this->assertSame(0.2, (float) $produk->printing_jam_per_unit);
        $this->assertSame(0.3, (float) $produk->curring_jam_per_unit);

        AppSetting::create(['nama_aplikasi' => 'Uji Tarif']);
        AppSetting::clearCache();
        $this->post(route('pengaturan-aplikasi.update'), [
            'nama_aplikasi' => 'Uji Tarif',
            'tarif_listrik_per_kwh' => 1444.70,
        ])->assertRedirect();
        $this->assertSame(1444.70, (float) DB::table('app_settings')->value('tarif_listrik_per_kwh'));
    }

    public function test_mesin_non_dtf_selalu_disimpan_tanpa_curring(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($user);

        // Curring dikirim walau mesin bukan DTF: harus dibuang.
        $this->post(url('mesin'), [
            'nama_mesin' => 'MESIN OFFSET UJI',
            'tipe_mesin' => 'Offset',
            'daya_watt' => 2000,
            'faktor_beban_persen' => 50,
            'printing_daya_watt' => 0,
            'curring_daya_watt' => 3200,
            'curring_faktor_beban_persen' => 100,
        ])->assertRedirect();

        $id = (int) DB::table('mesin')->where('nama_mesin', 'MESIN OFFSET UJI')->value('id_mesin');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(2000, (int) DB::table('mesin')->where('id_mesin', $id)->value('daya_watt'));
        $this->assertSame(50.0, (float) DB::table('mesin')->where('id_mesin', $id)->value('faktor_beban_persen'));
        $this->assertSame(0, (int) DB::table('mesin')->where('id_mesin', $id)->value('curring_daya_watt'));
        $this->assertSame(0.0, (float) DB::table('mesin')->where('id_mesin', $id)->value('curring_faktor_beban_persen'));

        // Mesin DTF diubah menjadi non-DTF: curring lama harus ikut dihapus.
        $this->post(url('mesin'), [
            'nama_mesin' => 'RHINOTEC DTF60 H2 UJI',
            'tipe_mesin' => 'DTF',
            'curring_daya_watt' => 3200,
            'curring_faktor_beban_persen' => 100,
        ])->assertRedirect();

        $idDtf = (int) DB::table('mesin')->where('nama_mesin', 'RHINOTEC DTF60 H2 UJI')->value('id_mesin');
        $this->assertSame(3200, (int) DB::table('mesin')->where('id_mesin', $idDtf)->value('curring_daya_watt'));

        $this->put(url('mesin/' . $idDtf), [
            'nama_mesin' => 'MESIN DIGITAL UJI',
            'tipe_mesin' => 'Digital',
            'curring_daya_watt' => 3200,
            'curring_faktor_beban_persen' => 100,
        ])->assertRedirect();

        $this->assertSame(0, (int) DB::table('mesin')->where('id_mesin', $idDtf)->value('curring_daya_watt'));
    }

    public function test_tombol_lengkapi_daya_mengisi_pengda_roland_dan_laminasi(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($user);

        // Tiga mesin yang sudah ada tetapi dayanya masih 0.
        foreach ([
            ['nama_mesin' => 'PENGDA', 'tipe_mesin' => 'Press Roll'],
            ['nama_mesin' => 'ROLAND G540', 'tipe_mesin' => 'Cutter'],
            ['nama_mesin' => 'MESIN LAMINASI ROLL A3 KECIL', 'tipe_mesin' => 'Laminating'],
        ] as $baris) {
            DB::table('mesin')->insert($baris);
        }

        $this->post(route('mesin.lengkapi-daya'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(21000, (int) DB::table('mesin')->where('nama_mesin', 'PENGDA')->value('daya_watt'));
        $this->assertSame(140, (int) DB::table('mesin')->where('nama_mesin', 'ROLAND G540')->value('daya_watt'));
        $this->assertSame(800, (int) DB::table('mesin')->where('nama_mesin', 'MESIN LAMINASI ROLL A3 KECIL')->value('daya_watt'));

        // Tidak boleh menimpa yang sudah diisi dan tidak menambah duplikat.
        $this->post(route('mesin.lengkapi-daya'))->assertRedirect();
        $this->assertSame(1, DB::table('mesin')->where('nama_mesin', 'PENGDA')->count());
        $this->assertSame(1, DB::table('mesin')->where('nama_mesin', 'ROLAND G540')->count());
    }

    public function test_tarif_listrik_per_divisi_dipakai_saat_checkout_dan_default_jadi_fallback(): void
    {
        // Tarif per divisi (mesin): mesin A punya tarif sendiri, mesin B
        // kosong sehingga memakai tarif default. Nilai printing 1000 W,
        // faktor 100%, 1 jam/unit, qty 1 -> 1 kWh per unit.
        AppSetting::create(['nama_aplikasi' => 'Uji Tarif Divisi']);
        AppSetting::current()->update(['tarif_listrik_per_kwh' => 1000]);
        AppSetting::clearCache();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);

        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Tarif Divisi', 'telepon' => '1', 'alamat' => '-', 'id_golongan' => $idGolongan,
        ]);
        $idTransaksi = (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'N-TARIF-DIVISI-001', 'tipe_order' => 'Reguler', 'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $user->id_user, 'tgl_order' => now(), 'total_bayar' => 100000,
            'status_pembayaran' => 'Lunas', 'status_nota' => 'Aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $idMesinKhusus = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'DIVISI TARIF KHUSUS', 'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000, 'curring_daya_watt' => 0,
            'printing_faktor_beban_persen' => 100, 'curring_faktor_beban_persen' => 100,
            'tarif_listrik_per_kwh' => 1500,
        ]);
        $idMesinDefault = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'DIVISI TARIF DEFAULT', 'tipe_mesin' => 'Digital',
            'printing_daya_watt' => 1000, 'curring_daya_watt' => 0,
            'printing_faktor_beban_persen' => 100, 'curring_faktor_beban_persen' => 100,
            'tarif_listrik_per_kwh' => 0,
        ]);

        $buatItem = function (int $idProduk): array {
            return [
                'id_produk' => $idProduk, 'nama_file' => 'uji.dtf', 'thumbnail' => '', 'thumbnail_preview' => '',
                'catatan_produksi' => '', 'p' => 0, 'l' => 0, 'p_bahan' => 0, 'l_bahan' => 0, 'qty_input' => 1,
                'id_finishing' => null, 'biaya_finishing' => 0, 'biaya_cetak' => 0, 'biaya_minimum' => 0,
                'biaya_desain' => 0, 'file_siap_cetak' => false, 'id_desainer' => 0, 'status_urgensi' => 'Normal',
                'status_finishing' => 'Standar', 'subtotal' => 50000, 'finishing_list' => [], 'is_minimum_order' => false,
            ];
        };

        $buatProduk = function (int $idMesin, string $nama): int {
            return (int) DB::table('produk')->insertGetId([
                'nama_produk' => $nama, 'id_mesin' => $idMesin, 'metode_hitung' => 'quantity',
                'printing_jam_per_unit' => 1, 'curring_jam_per_unit' => 0, 'status' => 'aktif',
            ]);
        };

        $service = app(PenjualanCheckoutService::class);
        [$idDetailKhusus] = $service->tulisItemProduk(
            $buatItem($buatProduk($idMesinKhusus, 'Produk Tarif Khusus')), $idTransaksi, 'UJI-TARIF-A', 'Uji', false
        );
        [$idDetailDefault] = $service->tulisItemProduk(
            $buatItem($buatProduk($idMesinDefault, 'Produk Tarif Default')), $idTransaksi, 'UJI-TARIF-B', 'Uji', false
        );

        $khusus = DB::table('transaksi_detail')->where('id_detail', $idDetailKhusus)->first();
        $default = DB::table('transaksi_detail')->where('id_detail', $idDetailDefault)->first();

        $this->assertSame(1500.0, (float) $khusus->hpp_printing); // 1 kWh x Rp 1.500
        $this->assertSame(1000.0, (float) $default->hpp_printing); // 1 kWh x default Rp 1.000
        $this->assertSame(0.0, (float) $khusus->hpp_curring);
        $this->assertSame(50000.0, (float) $khusus->subtotal);
    }

    public function test_non_dtf_tidak_punya_curring_dan_daya_umum_jadi_fallback_printing(): void
    {
        // Mesin offset: curring watt diisi pun harus diabaikan. Daya umum
        // 2000 W dipakai sebagai printing karena printing_daya_watt = 0.
        $produk = (object) [
            'printing_jam_per_unit' => 0.5,
            'curring_jam_per_unit' => 1, // sengaja diisi; tidak boleh menambah
        ];
        $mesin = (object) [
            'nama_mesin' => 'MESIN OFFSET',
            'tipe_mesin' => 'Offset',
            'daya_watt' => 2000,
            'faktor_beban_persen' => 50,
            'printing_daya_watt' => 0,
            'curring_daya_watt' => 3200,
            'curring_faktor_beban_persen' => 100,
        ];

        $hasil = BiayaMesinHpp::hitungItem($produk, $mesin, 2, 1000);

        // 2000 W x 50% = 1 kWh/jam x Rp 1.000 = Rp 1.000/jam x 0,5 jam x 2 qty.
        $this->assertSame(1000.0, $hasil['hpp_printing']);
        $this->assertSame(0.0, $hasil['hpp_curring']);
        $this->assertSame(1.0, $hasil['printing_kwh_per_jam']);
        $this->assertSame(0.0, $hasil['curring_kwh_per_jam']);
        $this->assertFalse(BiayaMesinHpp::adalahDtf($mesin));
    }

    public function test_pengaturan_tarif_listrik_per_divisi_tersimpan_per_mesin_dan_terpisah_dari_pengaturan_umum(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($user);

        $idMesinA = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'DIVISI A', 'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000, 'curring_daya_watt' => 3200,
            'printing_faktor_beban_persen' => 100, 'curring_faktor_beban_persen' => 100,
        ]);
        $idMesinB = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'DIVISI B', 'tipe_mesin' => 'Offset',
        ]);
        AppSetting::create(['nama_aplikasi' => 'Uji Pengaturan Tarif']);
        AppSetting::clearCache();

        $this->get(route('tarif-listrik.index'))
            ->assertOk()
            ->assertSee('Tarif Listrik per Divisi')
            ->assertSee('DIVISI A');

        $this->post(route('tarif-listrik.update'), [
            'tarif' => [
                $idMesinA => '1500.50',
                $idMesinB => '',
            ],
            'tarif_default' => '1444.70',
        ])->assertRedirect(route('tarif-listrik.index'));

        $this->assertSame(1500.50, (float) DB::table('mesin')->where('id_mesin', $idMesinA)->value('tarif_listrik_per_kwh'));
        $this->assertSame(0.0, (float) DB::table('mesin')->where('id_mesin', $idMesinB)->value('tarif_listrik_per_kwh'));
        $this->assertSame(1444.70, (float) DB::table('app_settings')->value('tarif_listrik_per_kwh'));

        // Halaman pengaturan umum tidak lagi menampilkan input tarif listrik.
        $umum = $this->get(route('pengaturan-aplikasi.edit'))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="tarif_listrik_per_kwh"', $umum);
        $this->assertStringContainsString(route('tarif-listrik.index'), $umum);
    }

    public function test_laporan_view_renders_printing_curring_when_nonzero(): void
    {
        // Reuse checkout scenario is covered above; this test verifies actual
        // rendered + printed output when printing + curring snapshot > 0.
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Laporan', 'telepon' => '1', 'alamat' => '-', 'id_golongan' => $idGolongan,
        ]);
        $idTransaksi = (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => 'N-PRINT-CURRING-REPORT',
            'tipe_order' => 'Reguler', 'id_konsumen' => $idKonsumen, 'id_user_kasir' => $user->id_user,
            'tgl_order' => now(), 'total_bayar' => 100000, 'status_pembayaran' => 'Lunas',
            'status_nota' => 'Aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'DTF60 H2 Laporan', 'metode_hitung' => 'quantity', 'status' => 'aktif',
        ]);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idTransaksi, 'id_produk' => $idProduk, 'nama_file' => 'uji.dtf',
            'p_ukuran' => 0, 'l_ukuran' => 0, 'thumbnail' => '', 'thumbnail_preview' => '', 'catatan_produksi' => '',
            'qty' => 1, 'subtotal' => 100000, 'harga_jual_snapshot' => 100000,
            'hpp_snapshot' => 10000, 'hpp_printing' => 1444.70, 'hpp_curring' => 4623.04,
            'status_finishing' => 'Standar', 'status_urgensi' => 'Normal',
        ]);

        $res = $this->actingAs($user)->get(route('laporan.hpp', [
            'tgl_dari' => now()->toDateString(), 'tgl_sampai' => now()->toDateString(),
        ]));
        $res->assertOk();

        $this->assertSame(1444.70, (float) $res->viewData('totalHppPrinting'));
        $this->assertSame(4623.04, (float) $res->viewData('totalHppCurring'));
        $this->assertSame(16067.74, (float) $res->viewData('totalHppFull')); // hpp_snapshot + printing + curring
        $this->assertSame(83932.26, round((float) $res->viewData('totalMarginFull'), 2));
        $this->assertStringContainsString('Printing + Curring + HPP Total', $res->getContent());
        $this->assertStringContainsString('Detail Printing + Curring', $res->getContent());
        $this->assertStringContainsString('HPP Printing', $res->getContent());
        $this->assertStringContainsString('HPP Curring', $res->getContent());
    }

    public function test_laporan_view_printing_curring_tidak_aktif_bila_semua_nol(): void
    {
        // Source contract: separate section + printed output only render when
        // printing + curring totals are nonzero; legacy output remains.
        $view = file_get_contents(resource_path('views/laporan/hpp.blade.php'));

        $this->assertStringContainsString('@if($hppPrintingCurringAktif)', $view);
        $this->assertStringContainsString('Printing + Curring + HPP Total', $view);
        $this->assertStringContainsString('Detail Printing + Curring', $view);
        $this->assertStringContainsString("'Total HPP Bahan'", $view);
        $this->assertStringContainsString('Detail Per Item', $view);
    }
}
