<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pencarian nota di portal publik harus tak peka huruf besar/kecil TANPA membungkus kolom dengan fungsi
 * (LOWER/TRIM) - fungsi itu mematikan index dan memindai seluruh tabel transaksi pada halaman tanpa login.
 */
class LacakNotaPencarianTest extends TestCase
{
    use RefreshDatabase;

    private function buatNota(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('golongan_konsumen')->insert(['id_golongan' => 1, 'nama_golongan' => 'Umum']);
        $idK = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(), 'nama_konsumen' => 'Budi Uji',
            'telepon' => '081234567890', 'id_golongan' => 1,
        ]);
        DB::table('transaksi')->insert([
            'nomor_nota' => 'NT-20261118-001', 'id_konsumen' => $idK, 'id_user_kasir' => 1,
            'total_bayar' => 100000, 'status_pembayaran' => 'Belum Bayar', 'tgl_order' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
    }

    public function test_nomor_nota_huruf_kecil_dan_spasi_tetap_ditemukan(): void
    {
        $this->buatNota();

        $res = $this->post('/lacak-nota', ['nomor_nota' => '  nt-20261118-001 ', 'telepon' => '081234567890']);

        $res->assertSessionMissing('lacakError');
    }

    public function test_telepon_salah_ditolak_dengan_pesan_generik(): void
    {
        $this->buatNota();

        $res = $this->post('/lacak-nota', ['nomor_nota' => 'NT-20261118-001', 'telepon' => '089999999999']);

        $res->assertSessionHas('lacakError');
    }

    public function test_query_tidak_membungkus_kolom_dengan_fungsi(): void
    {
        $this->buatNota();
        DB::enableQueryLog();
        $this->post('/lacak-nota', ['nomor_nota' => 'nt-20261118-001', 'telepon' => '081234567890']);

        $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        $this->assertDoesNotMatchRegularExpression('/lower\(trim\(/i', $sql);
    }
}
