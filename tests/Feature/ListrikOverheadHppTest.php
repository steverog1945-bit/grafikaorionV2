<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\BiayaOverheadHpp;
use App\Services\ListrikHpp;
use App\Services\PenjualanCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tagihan listrik per titik (meteran) + overhead tetap (mis. air, gaji)
 * harus benar-benar masuk HPP, dan SEMUANYA dari data:
 * - tidak ada nama mesin / nominal / kWh / tarif hardcode di kode;
 * - pemetaan mesin→titik diisi manual lewat `mesin.titik_listrik_id`;
 * - tarif titik = tagihan / kWh (rekening atau estimasi pemakaian);
 * - overhead dibagi jam mesin dan dibebankan ke baris nota.
 */
class ListrikOverheadHppTest extends TestCase
{
    use RefreshDatabase;

    private function pasangMesin(int $jumlah = 1): array
    {
        $id = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $id[] = (int) DB::table('mesin')->insertGetId([
                'nama_mesin' => 'Mesin Uji ' . $i,
                'tipe_mesin' => 'Uji',
            ]);
        }

        return $id;
    }

    private function titik(string $nama, float $tagihan, float $kwh, string $periode): object
    {
        $id = (int) DB::table('listrik_titik')->insertGetId([
            'nama' => $nama,
            'tagihan_per_bulan' => $tagihan,
            'kwh_per_bulan' => $kwh,
            'periode' => $periode,
            'catatan' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('listrik_titik')->where('id', $id)->first();
    }

    private function transaksi(string $nomor, string $tanggal, int $idKonsumen, int $idUser): int
    {
        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $idUser,
            'tgl_order' => $tanggal,
            'total_bayar' => 100000,
            'status_pembayaran' => 'Lunas',
            'status_nota' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_pemetaan_manual_tidak_menambah_mesin(): void
    {
        $idMesin = $this->pasangMesin(3);
        $jumlahMesin = DB::table('mesin')->count();

        $titikA = $this->titik('Titik A', 1200000, 0, '2026-11');
        $titikB = $this->titik('Titik B', 800000, 0, '2026-11');

        // Semua awalnya kosong; operator memetakan sendiri. Mesin ketiga
        // sengaja tidak dipetakan.
        $this->assertSame(0, (int) DB::table('mesin')->whereNotNull('titik_listrik_id')->count());

        DB::table('mesin')->where('id_mesin', $idMesin[0])->update(['titik_listrik_id' => $titikA->id]);
        DB::table('mesin')->where('id_mesin', $idMesin[1])->update(['titik_listrik_id' => $titikB->id]);

        $this->assertSame($jumlahMesin, DB::table('mesin')->count(), 'Pemetaan tidak boleh menambah mesin.');
        $this->assertSame(2, (int) DB::table('mesin')->whereNotNull('titik_listrik_id')->count());
    }

    public function test_tarif_titik_dari_kwh_rekening_diterapkan_ke_mesin(): void
    {
        $idMesin = $this->pasangMesin(3);
        $titik = $this->titik('Titik Uji', 1500000, 1200, '2026-11');

        DB::table('mesin')->whereIn('id_mesin', [$idMesin[0], $idMesin[1]])
            ->update(['titik_listrik_id' => $titik->id]);

        $info = ListrikHpp::tarifTitik($titik);
        $this->assertSame('rekening', $info['sumber']);
        $this->assertSame(1250.0, $info['tarif']);

        $this->assertSame(2, ListrikHpp::terapkanKeMesin($titik));
        $this->assertSame(1250.0, (float) DB::table('mesin')->where('id_mesin', $idMesin[0])->value('tarif_listrik_per_kwh'));
        $this->assertSame(1250.0, (float) DB::table('mesin')->where('id_mesin', $idMesin[1])->value('tarif_listrik_per_kwh'));
        $this->assertSame(0.0, (float) DB::table('mesin')->where('id_mesin', $idMesin[2])->value('tarif_listrik_per_kwh'));
    }

    public function test_tanpa_kwh_rekening_dipakai_estimasi_pemakaian_transaksi(): void
    {
        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Estimasi kWh',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGolongan,
        ]);

        $idMesin = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'Mesin Uji 1000W',
            'tipe_mesin' => 'Uji',
            'printing_daya_watt' => 1000,
            'printing_faktor_beban_persen' => 100,
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji kWh',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 1,
            'curring_jam_per_unit' => 0,
            'status' => 'aktif',
        ]);

        $titik = $this->titik('Titik Estimasi', 100000, 0, '2026-11');
        DB::table('mesin')->where('id_mesin', $idMesin)->update(['titik_listrik_id' => $titik->id]);

        // 1 kWh/jam × 10 jam = 10 kWh.
        $idTransaksi = $this->transaksi('N-EST-001', '2026-11-10 09:00:00', $idKonsumen, $user->id_user);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idTransaksi,
            'id_produk' => $idProduk,
            'nama_file' => 'uji.pdf',
            'p_ukuran' => 1,
            'l_ukuran' => 1,
            'qty' => 10,
            'subtotal' => 100000,
            'status_spk' => 'Antre',
        ]);

        $this->assertSame(10.0, ListrikHpp::jamMesinPeriode($idMesin, '2026-11'));

        $info = ListrikHpp::tarifTitik($titik);
        $this->assertSame('estimasi', $info['sumber']);
        $this->assertSame(10.0, $info['kwh']);
        $this->assertSame(10000.0, $info['tarif']);
    }

    public function test_overhead_per_jam_dan_masuk_hpp_checkout(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));

        AppSetting::create(['nama_aplikasi' => 'Uji Overhead HPP']);

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $user = User::factory()->create(['id_role' => $role->id_role]);
        $idGolongan = (int) DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'Retail', 'keterangan' => '-']);
        $idKonsumen = (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Uji Overhead',
            'telepon' => '1',
            'alamat' => '-',
            'id_golongan' => $idGolongan,
        ]);

        // Nama biaya & nominal dari data, tidak ada angka bawaan kode.
        $biaya = [
            ['nama' => 'Biaya A', 'kategori' => 'a', 'nominal' => 335000, 'aktif' => true],
            ['nama' => 'Biaya B', 'kategori' => 'b', 'nominal' => 11500000, 'aktif' => true],
        ];
        foreach ($biaya as $b) {
            DB::table('biaya_overhead_bulanan')->insert($b);
        }

        $idMesin = (int) DB::table('mesin')->insertGetId([
            'nama_mesin' => 'Mesin DTF Uji',
            'tipe_mesin' => 'DTF',
            'printing_daya_watt' => 1000,
            'curring_daya_watt' => 3200,
            'printing_faktor_beban_persen' => 100,
            'curring_faktor_beban_persen' => 100,
        ]);
        $idProduk = (int) DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Overhead',
            'id_mesin' => $idMesin,
            'metode_hitung' => 'quantity',
            'printing_jam_per_unit' => 0.2,
            'curring_jam_per_unit' => 0.3,
            'status' => 'aktif',
        ]);

        // November: 200 unit × 0,5 jam = 100 jam mesin.
        $idNov = $this->transaksi('N-OVH-NOV', '2026-11-10 09:00:00', $idKonsumen, $user->id_user);
        DB::table('transaksi_detail')->insert([
            'id_transaksi' => $idNov,
            'id_produk' => $idProduk,
            'nama_file' => 'nov.pdf',
            'p_ukuran' => 1,
            'l_ukuran' => 1,
            'qty' => 200,
            'subtotal' => 100000,
            'status_spk' => 'Selesai',
        ]);

        $this->assertSame(100.0, ListrikHpp::jamSemuaMesinPeriode('2026-11'));
        $this->assertSame(11835000.0, BiayaOverheadHpp::totalBulanan());
        $this->assertSame(118350.0, BiayaOverheadHpp::tarifPerJam('2026-11'));
        $this->assertSame(118350.0, BiayaOverheadHpp::tarifUntukTanggal('2026-12-05'));

        $idDes = $this->transaksi('N-OVH-DES', '2026-12-05 09:00:00', $idKonsumen, $user->id_user);

        $item = [
            'id_produk' => $idProduk,
            'nama_file' => 'des.pdf',
            'thumbnail' => '',
            'thumbnail_preview' => '',
            'catatan_produksi' => '',
            'p' => 1,
            'l' => 1,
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
            'subtotal' => 300000,
            'finishing_list' => [],
            'is_minimum_order' => false,
        ];

        [$idDetail] = app(PenjualanCheckoutService::class)->tulisItemProduk(
            $item, $idDes, 'UJI-OVERHEAD', 'Uji', false
        );

        // 0,5 jam/unit × 3 unit × Rp 118.350/jam = Rp 177.525
        $this->assertSame(177525.0, (float) DB::table('transaksi_detail')->where('id_detail', $idDetail)->value('hpp_overhead'));
    }
}
