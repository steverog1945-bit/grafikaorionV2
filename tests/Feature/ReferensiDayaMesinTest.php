<?php

namespace Tests\Feature;

use App\Services\ReferensiDayaMesin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Impor mesin + daya referensi harus:
 * - menambah mesin yang belum ada,
 * - mencocokkan nama yang sudah ada (termasuk typo "ESPON"),
 * - tidak menimpa daya non-zero milik operator,
 * - idempoten (tidak menambah duplikat saat dijalankan ulang).
 */
class ReferensiDayaMesinTest extends TestCase
{
    use RefreshDatabase;

    public function test_pasang_menambah_mesin_referensi_dan_idempoten(): void
    {
        $hasil = ReferensiDayaMesin::pasang();

        $this->assertContains('RHINOTEC DTF60 H2', $hasil['ditambah']);
        $this->assertContains('PENGDA PD1737C PRESS ROLL', $hasil['ditambah']);

        $dtf = DB::table('mesin')->where('nama_mesin', 'RHINOTEC DTF60 H2')->first();
        $this->assertNotNull($dtf);
        $this->assertSame(1000, (int) $dtf->printing_daya_watt);
        $this->assertSame(3200, (int) $dtf->curring_daya_watt);
        $this->assertSame(1000, (int) $dtf->daya_watt);

        $press = DB::table('mesin')->where('nama_mesin', 'PENGDA PD1737C PRESS ROLL')->first();
        $this->assertNotNull($press);
        $this->assertSame(21000, (int) $press->daya_watt);
        $this->assertSame(0, (int) $press->printing_daya_watt);
        $this->assertSame(0, (int) $press->curring_daya_watt);
        $this->assertSame(0, (int) $press->tampil_divisi);

        $jumlah = DB::table('mesin')->count();
        $lagi = ReferensiDayaMesin::pasang();

        $this->assertSame([], $lagi['ditambah'], 'Pemasangan kedua tidak boleh menambah mesin.');
        $this->assertSame($jumlah, DB::table('mesin')->count());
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

        ReferensiDayaMesin::pasang();

        $h4 = DB::table('mesin')->where('nama_mesin', 'RHINOTEC DTF60 H4')->first();
        $this->assertSame(4500, (int) $h4->curring_daya_watt);
        $this->assertSame(1000, (int) $h4->printing_daya_watt);

        $flora = DB::table('mesin')->where('nama_mesin', 'FLORA 512I')->first();
        $this->assertSame(0, (int) $flora->curring_daya_watt);
        $this->assertSame(3000, (int) $flora->printing_daya_watt);
    }
}
