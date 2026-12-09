<?php

namespace Tests\Feature;

use App\Services\ReferensiDayaMesin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Referensi daya mesin harus:
 * - HANYA melengkapi mesin yang sudah ada (tidak pernah menambah aset),
 * - mencocokkan nama internal pemilik: Century Star = CSPMINI1200,
 *   Flora Outdoor = Flora 512i, typo "ESPON" tetap kena,
 * - tidak menimpa daya non-zero milik operator,
 * - idempoten (dijalankan berulang hasilnya sama).
 */
class ReferensiDayaMesinTest extends TestCase
{
    use RefreshDatabase;

    public function test_pasang_hanya_melengkapi_mesin_yang_sudah_ada(): void
    {
        // Daftar mesin nyata pemilik; tidak boleh ada yang ditambahkan.
        foreach ([
            ['nama_mesin' => 'EPSON S80670', 'tipe_mesin' => 'Eco-solvent'],
            ['nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent'],
            ['nama_mesin' => 'CENTURY STAR', 'tipe_mesin' => 'Direct Print'],
            ['nama_mesin' => 'RHINO DTF', 'tipe_mesin' => 'DTF'],
            ['nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'Sublime'],
            ['nama_mesin' => 'PENGDA', 'tipe_mesin' => 'Press Roll'],
            ['nama_mesin' => 'ROLAND G540', 'tipe_mesin' => 'Cutter'],
            ['nama_mesin' => 'MESIN LAMINASI ROLL A3 KECIL', 'tipe_mesin' => 'Laminating'],
        ] as $baris) {
            DB::table('mesin')->insert($baris);
        }

        $jumlahAwal = DB::table('mesin')->count();

        $hasil = ReferensiDayaMesin::pasang();

        $this->assertSame($jumlahAwal, DB::table('mesin')->count(), 'Referensi tidak boleh menambah mesin baru.');
        $this->assertContains('CENTURY STAR', $hasil['dilengkapi'], 'CSPMINI1200 harus dicocokkan ke Century Star.');
        $this->assertContains('FLORA OUTDOOR', $hasil['dilengkapi'], 'Flora 512i harus dicocokkan ke Flora Outdoor.');
        $this->assertContains('PENGDA', $hasil['dilengkapi']);
        $this->assertContains('ROLAND G540', $hasil['dilengkapi']);
        $this->assertContains('MESIN LAMINASI ROLL A3 KECIL', $hasil['dilengkapi']);
        $this->assertSame(0, DB::table('mesin')->where('nama_mesin', 'LIKE', '%CSPMINI%')->count());
        $this->assertSame(0, DB::table('mesin')->where('nama_mesin', 'LIKE', '%512%')->count());

        $this->assertSame(2000, (int) DB::table('mesin')->where('nama_mesin', 'CENTURY STAR')->value('printing_daya_watt'));
        $this->assertSame(3000, (int) DB::table('mesin')->where('nama_mesin', 'FLORA OUTDOOR')->value('printing_daya_watt'));
        $this->assertSame(21000, (int) DB::table('mesin')->where('nama_mesin', 'PENGDA')->value('daya_watt'));
        $this->assertSame(140, (int) DB::table('mesin')->where('nama_mesin', 'ROLAND G540')->value('daya_watt'));
        $this->assertSame(800, (int) DB::table('mesin')->where('nama_mesin', 'MESIN LAMINASI ROLL A3 KECIL')->value('daya_watt'));

        $lagi = ReferensiDayaMesin::pasang();
        $this->assertSame([], $lagi['dilengkapi'], 'Pemasangan kedua tidak boleh mengubah apa pun lagi.');
        $this->assertSame($jumlahAwal, DB::table('mesin')->count());
    }

    public function test_tabel_mesin_kosong_tidak_menghasilkan_aset_baru(): void
    {
        $this->assertSame(0, DB::table('mesin')->count());

        $hasil = ReferensiDayaMesin::pasang();

        $this->assertSame(0, DB::table('mesin')->count(), 'Referensi tidak boleh membuat mesin apa pun.');
        $this->assertSame([], $hasil['dilengkapi']);
        $this->assertCount(count(ReferensiDayaMesin::daftar()), $hasil['tidak_cocok']);
    }

    public function test_tidak_menimpa_daya_operator_dan_mencocokkan_nama_typo(): void
    {
        DB::table('mesin')->insert([
            'nama_mesin' => 'ESPON F7270',
            'tipe_mesin' => 'sublime',
            'daya_watt' => 999,
            'printing_daya_watt' => 888,
        ]);
        DB::table('mesin')->insert([
            'nama_mesin' => 'RHINO DTF',
            'tipe_mesin' => 'DTF',
            'curring_daya_watt' => 4500,
        ]);

        ReferensiDayaMesin::pasang();

        $epson = DB::table('mesin')->where('nama_mesin', 'ESPON F7270')->first();
        $this->assertSame(999, (int) $epson->daya_watt, 'Daya operator tidak boleh ditimpa.');
        $this->assertSame(888, (int) $epson->printing_daya_watt, 'Printing operator tidak boleh ditimpa.');
        $this->assertSame(1, DB::table('mesin')->where('nama_mesin', 'LIKE', '%F7270%')->count(), 'Tidak boleh menambah duplikat F7270.');

        $dtf = DB::table('mesin')->where('nama_mesin', 'RHINO DTF')->first();
        $this->assertSame(4500, (int) $dtf->curring_daya_watt, 'Curring operator tidak boleh ditimpa.');
        $this->assertSame(1000, (int) $dtf->daya_watt, 'Daya umum kosong boleh dilengkapi.');
        $this->assertSame(0, DB::table('mesin')->where('nama_mesin', 'LIKE', '%RHINOTEC%')->count(), 'RHINO DTF sudah ada; jangan tambah varian lain.');
    }

    public function test_curring_hanya_untuk_dtf_dan_varian_h4_tidak_memakai_angka_h2(): void
    {
        DB::table('mesin')->insert(['nama_mesin' => 'RHINOTEC DTF60 H4', 'tipe_mesin' => 'DTF']);
        DB::table('mesin')->insert(['nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent']);

        ReferensiDayaMesin::pasang();

        $h4 = DB::table('mesin')->where('nama_mesin', 'RHINOTEC DTF60 H4')->first();
        $this->assertSame(4500, (int) $h4->curring_daya_watt);
        $this->assertSame(1000, (int) $h4->printing_daya_watt);

        $flora = DB::table('mesin')->where('nama_mesin', 'FLORA OUTDOOR')->first();
        $this->assertSame(0, (int) $flora->curring_daya_watt);
        $this->assertSame(3000, (int) $flora->printing_daya_watt);
    }
}
