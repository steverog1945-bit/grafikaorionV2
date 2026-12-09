<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\BiayaMesinHpp;
use App\Services\BiayaOverheadHpp;
use App\Services\ListrikHpp;
use App\Services\PenjualanCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Uji presisi sen-per-sen & rekonsiliasi HPP. Semua data sintetis
 * (BUKAN data produksi/lapangan); yang diverifikasi adalah apakah perhitungan
 * menghasilkan angka tepat, bukan apakah angka input cocok dengan rekening
 * nyata pemilik.
 */
class HppAkurasiPresisiTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);

        return User::factory()->create(['id_role' => $role->id_role]);
    }

    private function konsumen(int $idUser): int
    {
        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);

        return (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Presisi',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGolongan,
        ]);
    }

    public function test_rekonsiliasi_tepat_sen_skenario_lapangan_sintetis(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 10:00:00'));
        AppSetting::create(['nama_aplikasi' => 'Uji Presisi HPP']);

        $user = $this->user();
        $idKonsumen = $this->konsumen($user->id_user);

        // ---------- Titik listrik (nilai contoh, bukan data produksi) ----------
        // Titik A: tagihan 2.174.000, kWh rekening 1.500 kWh (bulan 2026-11)
        // Titik B: tagihan 1.698.645, kWh rekening 1.175 kWh (bulan 2026-11)
        // Titik C: tagihan   500.000, kWh rekening   321 kWh (bulan 2026-11)
        $idTitikA = (int) DB::table('listrik_titik')->insertGetId([
            'nama' => 'Titik A', 'tagihan_per_bulan' => 2174000, 'kwh_per_bulan' => 1500,
            'periode' => '2026-11', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $idTitikB = (int) DB::table('listrik_titik')->insertGetId([
            'nama' => 'Titik B', 'tagihan_per_bulan' => 1698645, 'kwh_per_bulan' => 1175,
            'periode' => '2026-11', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $idTitikC = (int) DB::table('listrik_titik')->insertGetId([
            'nama' => 'Titik C', 'tagihan_per_bulan' => 500000, 'kwh_per_bulan' => 321,
            'periode' => '2026-11', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Tarif dihitung persis, dibulatkan 2 desimal (sen).
        $tarifA = round(2174000 / 1500, 2);   // 1.449,33
        $tarifB = round(1698645 / 1175, 2);   // 1.444,81... dihitung, bukan ditebak
        $tarifC = round(500000 / 321, 2);
        $this->assertSame(1449.33, $tarifA);

        foreach ([[$idTitikA, $tarifA], [$idTitikB, $tarifB], [$idTitikC, $tarifC]] as [$idTitik, $_]) {
            $titik = DB::table('listrik_titik')->where('id', $idTitik)->first();
            $info = ListrikHpp::tarifTitik($titik);
            $this->assertSame('rekening', $info['sumber']);
            $kwh = (float) $titik->kwh_per_bulan;
            $this->assertSame(round((float) $titik->tagihan_per_bulan / $kwh, 2), $info['tarif']);
            $this->assertSame(round((float) $titik->tagihan_per_bulan / $kwh, 2), round((float) $info['tarif'], 2));
        }

        // ---------- Mesin ----------
        $idMesinA = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'Mesin A DTF Uji', 'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000, 'curring_daya_watt' => 3200,
            'printing_faktor_beban_persen' => 100, 'curring_faktor_beban_persen' => 100,
            'titik_listrik_id' => $idTitikA,
        ]);
        $idMesinB = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'Mesin B Uji', 'tipe_mesin' => 'Sublime',
            'printing_daya_watt' => 500, 'printing_faktor_beban_persen' => 80,
            'titik_listrik_id' => $idTitikB,
        ]);

        // Terapkan tarif titik → tarif mesin persis.
        $jumlahA = ListrikHpp::terapkanKeMesin(DB::table('listrik_titik')->where('id', $idTitikA)->first());
        $this->assertSame(1, $jumlahA);
        $tarifMesinA = (float) DB::table('mesin')->where('id_mesin', $idMesinA)->value('tarif_listrik_per_kwh');
        $this->assertSame($tarifA, $tarifMesinA);
        $this->assertSame($tarifA, round(2174000 / 1500, 2));

        // ---------- Produk + transaksi + overhead ----------
        $idProdukA = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk A', 'id_mesin' => $idMesinA, 'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 0.25, 'curring_jam_per_unit' => 0.25, 'status' => 'aktif',
        ]);

        // Overhead bulanan: air 335.000 + gaji 11.500.000 + lain 150.000 = 11.985.000
        DB::table('biaya_overhead_bulanan')->insert([
            ['nama' => 'Air PAM', 'kategori' => 'air', 'nominal' => 335000, 'aktif' => true],
            ['nama' => 'Gaji Staf', 'kategori' => 'gaji', 'nominal' => 11500000, 'aktif' => true],
            ['nama' => 'Internet', 'kategori' => 'lain', 'nominal' => 150000, 'aktif' => true],
            ['nama' => 'Pajak Bengkel', 'kategori' => 'lain', 'nominal' => 999999, 'aktif' => false],
        ]);
        $totalOverhead = 335000 + 11500000 + 150000;
        $this->assertSame((float) $totalOverhead, BiayaOverheadHpp::totalBulanan());

        // Jam mesin November tercatat:
        // Mesin A: 100 unit × (0,25 printing + 0,25 curring) = 50 jam
        // Mesin B: 200 unit × 0,5 = 100 jam → total 150 jam
        $idNovA = $this->transaksi('N-NOV-A', '2026-11-10 09:00:00', $idKonsumen, $user->id_user);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idNovA, 'id_produk' => $idProdukA, 'nama_file' => 'a.pdf',
            'p_ukuran' => 1, 'l_ukuran' => 1, 'qty' => 100, 'subtotal' => 500000, 'status_spk' => 'Selesai',
        ]);
        // produk mesin B jam 0,5 printing saja
        $idProdukB = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk B', 'id_mesin' => $idMesinB, 'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 0.5, 'curring_jam_per_unit' => 0, 'status' => 'aktif',
        ]);
        $idNovB = $this->transaksi('N-NOV-B', '2026-11-12 09:00:00', $idKonsumen, $user->id_user);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idNovB, 'id_produk' => $idProdukB, 'nama_file' => 'b.pdf',
            'p_ukuran' => 1, 'l_ukuran' => 1, 'qty' => 200, 'subtotal' => 500000, 'status_spk' => 'Selesai',
        ]);

        $jamMesinA = ListrikHpp::jamMesinPeriode($idMesinA, '2026-11');
        $jamMesinB = ListrikHpp::jamMesinPeriode($idMesinB, '2026-11');
        $this->assertSame(50.0, $jamMesinA);
        $this->assertSame(100.0, $jamMesinB);
        $totalJam = ListrikHpp::jamSemuaMesinPeriode('2026-11');
        $this->assertSame(150.0, $totalJam);

        $tarifOverheadPerJam = BiayaOverheadHpp::tarifPerJam('2026-11');
        $this->assertSame(round($totalOverhead / 150, 2), $tarifOverheadPerJam);   // 79.900
        $this->assertSame(79900.0, $tarifOverheadPerJam);

        // Tarif checkout order Desember memakai bulan lalu (November).
        $this->assertSame($tarifOverheadPerJam, BiayaOverheadHpp::tarifUntukTanggal('2026-12-05'));

        // ---------- Checkout baris nota Desember ----------
        $idDes = $this->transaksi('N-DES', '2026-12-05 09:00:00', $idKonsumen, $user->id_user);
        $qty = 4;

        $item = [
            'id_produk' => $idProdukA, 'nama_file' => 'des.pdf', 'thumbnail' => '', 'thumbnail_preview' => '',
            'catatan_produksi' => '', 'p' => 1, 'l' => 1, 'p_bahan' => 0, 'l_bahan' => 0,
            'qty_input' => $qty, 'id_finishing' => null, 'biaya_finishing' => 0, 'biaya_cetak' => 0,
            'biaya_minimum' => 0, 'biaya_desain' => 0, 'file_siap_cetak' => false, 'id_desainer' => 0,
            'status_urgensi' => 'Normal', 'status_finishing' => 'Standar', 'subtotal' => 1000000,
            'finishing_list' => [], 'is_minimum_order' => false,
        ];

        [$idDetail] = app(PenjualanCheckoutService::class)->tulisItemProduk($item, $idDes, 'UJI-PRESISI', 'Uji', false);

        $mesinA = DB::table('mesin')->where('id_mesin', $idMesinA)->first();
        $produkA = DB::table('produk')->where('id_produk', $idProdukA)->first();

        $biayaMesin = BiayaMesinHpp::hitungItem($produkA, $mesinA, $qty, $tarifMesinA);

        // Biaya listrik mesin:
        // printing 1 kWh/jam × 0,25 jam × 4 × 1.449,33 + curring 3,2 kWh/jam × 0,25 × 4 × 1.449,33
        // = printing 1.449,33 + curring 4.637,86 (dibulatkan per komponen)
        $printingKwhPerJam = BiayaMesinHpp::kwhPerJam(1000, 100);   // 1,0
        $curringKwhPerJam = BiayaMesinHpp::kwhPerJam(3200, 100);   // 3,2

        // Catatan: BiayaMesinHpp membulatkan rpPerJam dulu: rpPerJam = round(kwhPerJam × tarif)
        $printingRpPerJam = round($printingKwhPerJam * $tarifMesinA, 2);
        $curringRpPerJam = round($curringKwhPerJam * $tarifMesinA, 2);
        $hppPrintingExpected = round($printingRpPerJam * 0.25 * $qty, 2);
        $hppCurringExpected = round($curringRpPerJam * 0.25 * $qty, 2);

        $hppPrintingDb = (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_printing');
        $hppCurringDb = (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_curring');
        $hppOverheadDb = (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_overhead');

        // Tepat sen dengan rumus aplikasi (round per jam mesin × jam × qty).
        $this->assertSame(round($biayaMesin['hpp_printing'], 2), $hppPrintingDb);
        $this->assertSame(round($biayaMesin['hpp_curring'], 2), $hppCurringDb);
        $this->assertSame($hppPrintingExpected, $hppPrintingDb);
        $this->assertSame($hppCurringExpected, $hppCurringDb);

        // Jam mesin per unit termasuk curring karena mesin DTF.
        $jamPerUnit = 0.25 + 0.25;
        $hppOverheadExpected = BiayaOverheadHpp::hitungItem($jamPerUnit, $qty, $tarifOverheadPerJam);
        $this->assertSame($hppOverheadExpected, $hppOverheadDb);
        // 0,5 jam × 4 × 79.900 = 159.800
        $this->assertSame(159800.0, $hppOverheadDb);

        // ---------- Rekonsiliasi Laporan HPP ----------
        // Beri hpp_snapshot bahan pada baris Desember + baris November terpisah.
        DB::table('transaksi_detail')->where('id_detail', $idDetail)->update(['hpp_snapshot' => 20000]);
        DB::table('transaksi_detail')->where('id_detail', $idDetail)->update(['subtotal' => 1000000]);

        $this->actingAs($user);

        $res = $this->get(route('laporan.hpp', ['tgl_dari' => '2026-12-01', 'tgl_sampai' => '2026-12-31']));
        $res->assertOk();

        $totalHppBahan = (float) $res->viewData('totalHpp');
        $totalHppPrinting = (float) $res->viewData('totalHppPrinting');
        $totalHppCurring = (float) $res->viewData('totalHppCurring');
        $totalHppOverhead = (float) $res->viewData('totalHppOverhead');
        $totalHppFull = (float) $res->viewData('totalHppFull');
        $totalOmzet = (float) $res->viewData('totalOmzet');
        $totalMarginFull = (float) $res->viewData('totalMarginFull');
        $marginPersenFull = (float) $res->viewData('marginPersenFull');

        // Filter periode tgl_dari/tgl_sampai.
        // Rekonsiliasi identitas (harus tepat sen bila filter periode mencakup baris ini).
        $this->assertEqualsWithDelta($totalHppFull, round($totalHppBahan + $totalHppPrinting + $totalHppCurring + $totalHppOverhead, 2), 0.01);
        $this->assertEqualsWithDelta($totalMarginFull, round($totalOmzet - $totalHppFull, 2), 0.01);
        if ($totalOmzet > 0) {
            $this->assertEqualsWithDelta($marginPersenFull, ($totalMarginFull / $totalOmzet) * 100, 0.01);
        }

        // Filter harus membuang transaksi November; hanya baris Desember ini.
        $this->assertSame(1, $res->viewData('data')->total());

        // Rekonsiliasi nilai total terhadap komponen tersimpan per baris (hanya 1 baris).
        $this->assertEqualsWithDelta(round(20000 + $hppPrintingDb + $hppCurringDb + $hppOverheadDb, 2), $totalHppFull, 0.01);
        $this->assertEqualsWithDelta($hppPrintingDb, $totalHppPrinting, 0.01);
        $this->assertEqualsWithDelta($hppCurringDb, $totalHppCurring, 0.01);
        $this->assertEqualsWithDelta($hppOverheadDb, $totalHppOverhead, 0.01);
        $this->assertEqualsWithDelta(20000.0, $totalHppBahan, 0.01);

        // Baris ini harus muncul pada rekap paginated; verifikasi komponen per item dari query terpisah.
        $row = DB::table('transaksi_detail')->where('id_detail', $idDetail)->first();
        $sumKomponen = round((float) $row->hpp_snapshot + (float) $row->hpp_printing + (float) $row->hpp_curring + (float) $row->hpp_overhead, 2);
        $this->assertEqualsWithDelta($sumKomponen, round((float) $row->hpp_snapshot + $hppPrintingDb + $hppCurringDb + $hppOverheadDb, 2), 0.01);
    }

    public function test_rumus_dasar_sen_tepat(): void
    {
        // kWh/jam persis
        $this->assertSame(1.0, BiayaMesinHpp::kwhPerJam(1000, 100));
        $this->assertSame(0.5, BiayaMesinHpp::kwhPerJam(500, 100));
        $this->assertSame(0.4, BiayaMesinHpp::kwhPerJam(500, 80));
        $this->assertSame(3.2, BiayaMesinHpp::kwhPerJam(3200, 100));

        // Rp/jam = kWh/jam × tarif, dibulatkan sen
        $this->assertSame(1449.33, BiayaMesinHpp::rpPerJam(1000, 100, 1449.33));
        $this->assertSame(4637.86, BiayaMesinHpp::rpPerJam(3200, 100, 1449.33));  // 3,2 × 1.449,33 = 4.637,856 → 4.637,86

        // Rp/baris printing+curring per unit × qty, sen
        $hppPrinting = BiayaMesinHpp::rpPerUnit(1000, 100, 1449.33, 0.25);   // per unit
        $this->assertSame(round(1449.33 * 0.25, 2), $hppPrinting);            // rpPerUnit membulatkan rpPerJam lebih dulu: sama
    }

    private function transaksi(string $nomor, string $tanggal, int $idKonsumen, int $idUser): int
    {
        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor, 'tipe_order' => 'Reguler', 'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $idUser, 'tgl_order' => $tanggal, 'total_bayar' => 1000000,
            'status_pembayaran' => 'Lunas', 'status_nota' => 'Aktif',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
