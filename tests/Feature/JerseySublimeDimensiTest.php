<?php

namespace Tests\Feature;

use App\Models\JerseyOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\JerseyStokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Input pemakaian sublime dengan panjang x lebar / m2 dan koreksi (edit).
 *
 * Produksi tidak perlu menghitung roll: 2 m x 3 m = 6 m2, dibagi konversi
 * roll (160 m2) menjadi 0,0375 roll. Bila order sudah memotong stok,
 * koreksi qty langsung menyesuaikan stok, kartu_stok, snapshot, dan HPP.
 */
class JerseySublimeDimensiTest extends TestCase
{
    use RefreshDatabase;

    private int $idOrder;

    private int $idPaper;

    private int $idTinta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]));

        $mesin = DB::table('mesin')->insertGetId(['nama_mesin' => 'ESPON F7270', 'tipe_mesin' => 'sublime']);
        $kat = DB::table('kategori')->insertGetId(['nama_kategori' => 'Sublime']);

        $this->idPaper = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'SUBLIME-PAPER', 'nama_bahan' => 'SUBLIME PAPER', 'id_mesin' => $mesin,
            'id_kategori' => $kat, 'stok' => 100, 'harga_rata_rata' => 500,
            'nilai_konversi' => 160, 'satuan_stok' => 'roll', 'status' => 'aktif',
        ]);
        $this->idTinta = DB::table('bahan_baku')->insertGetId([
            'kode_bahan' => 'TNT-SUBLIME', 'nama_bahan' => 'TINTA SUBLIME (CMYK)', 'id_mesin' => $mesin,
            'id_kategori' => $kat, 'stok' => 10, 'harga_rata_rata' => 20000,
            'nilai_konversi' => 1000, 'satuan_stok' => 'liter', 'status' => 'aktif',
        ]);

        $this->idOrder = DB::table('jersey_orders')->insertGetId([
            'order_number' => 'JRS-DIM-1', 'order_date' => now()->toDateString(), 'customer_name' => 'Tim Uji',
            'status' => 'baru', 'total' => 0, 'total_terjurnal' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('jersey_order_lines')->insert([
            'jersey_order_id' => $this->idOrder, 'nama_barang' => 'Jersey', 'thumbnail' => 'x.jpg',
            'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function stok(int $idBahan): float
    {
        return (float) DB::table('bahan_baku')->where('id_bahan', $idBahan)->value('stok');
    }

    private function potong(): void
    {
        DB::transaction(function () {
            $order = JerseyOrder::find($this->idOrder);
            $order->update(['status' => 'selesai']);
            JerseyStokService::selaraskan($order);
        });
    }

    public function test_panjang_kali_lebar_dikonversi_ke_roll_dan_luas_estimasi(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
            'panjang_m' => 2,
            'lebar_m' => 3,
            'luas_estimasi_m2' => 8,
            'catatan' => '6 m2',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $baris = DB::table('jersey_sublime_usage')->where('jersey_order_id', $this->idOrder)->first();
        $this->assertEqualsWithDelta(0.0375, (float) $baris->qty, 0.00001); // 6 / 160
        $this->assertEqualsWithDelta(6.0, (float) $baris->luas_m2, 0.0001);
        $this->assertEqualsWithDelta(2.0, (float) $baris->panjang_m, 0.0001);
        $this->assertEqualsWithDelta(3.0, (float) $baris->lebar_m, 0.0001);
        $this->assertEqualsWithDelta(0.05, (float) $baris->qty_estimasi, 0.00001); // 8 / 160
        $this->assertEqualsWithDelta(8.0, (float) $baris->luas_estimasi_m2, 0.0001);
    }

    public function test_input_luas_m2_langsung(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
            'luas_m2' => 80,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $baris = DB::table('jersey_sublime_usage')->where('jersey_order_id', $this->idOrder)->first();
        $this->assertEqualsWithDelta(0.5, (float) $baris->qty, 0.00001);
        $this->assertEqualsWithDelta(80.0, (float) $baris->luas_m2, 0.0001);
        $this->assertNull($baris->panjang_m);
    }

    public function test_tinta_non_roll_tetap_memakai_liter(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idTinta,
            'qty' => 0.25,
            'qty_estimasi' => 0.3,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $baris = DB::table('jersey_sublime_usage')->where('jersey_order_id', $this->idOrder)->first();
        $this->assertEqualsWithDelta(0.25, (float) $baris->qty, 0.0001);
        $this->assertEqualsWithDelta(0.3, (float) $baris->qty_estimasi, 0.0001);
        $this->assertNull($baris->luas_m2);
    }

    public function test_input_kosong_ditolak_tanpa_menyimpan_baris(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
        ])->assertSessionHasErrors('panjang_m');

        $this->assertSame(0, DB::table('jersey_sublime_usage')->count());
    }

    public function test_edit_sebelum_dipotong_hanya_mengubah_baris(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
            'luas_m2' => 160,
        ])->assertRedirect();

        $id = (int) DB::table('jersey_sublime_usage')->value('id');
        $this->put(route('jersey.orders.sublime-usage.update', [$this->idOrder, $id]), [
            'luas_m2' => 80,
            'catatan' => 'koreksi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $baris = DB::table('jersey_sublime_usage')->where('id', $id)->first();
        $this->assertEqualsWithDelta(0.5, (float) $baris->qty, 0.00001);
        $this->assertSame('koreksi', $baris->catatan);
        $this->assertEqualsWithDelta(100.0, $this->stok($this->idPaper), 0.0001);
        $this->assertSame(0, DB::table('jersey_sublime_potong_stok')->count());
    }

    public function test_edit_setelah_dipotong_menyesuaikan_stok_snapshot_dan_hpp_dua_arah(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
            'panjang_m' => 10,
            'lebar_m' => 16, // 160 m2 = 1 roll
        ])->assertRedirect();
        $id = (int) DB::table('jersey_sublime_usage')->value('id');

        $this->potong();
        $this->assertEqualsWithDelta(99.0, $this->stok($this->idPaper), 0.0001);
        $this->assertEqualsWithDelta(500.0, (float) DB::table('jersey_sublime_potong_stok')->value('biaya'), 0.01);

        // Turunkan qty jadi 0,5 roll: 0,5 roll dikembalikan.
        $this->put(route('jersey.orders.sublime-usage.update', [$this->idOrder, $id]), [
            'panjang_m' => 5,
            'lebar_m' => 16,
            'catatan' => 'salah input, dikoreksi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(99.5, $this->stok($this->idPaper), 0.0001);
        $this->assertEqualsWithDelta(0.5, (float) DB::table('jersey_sublime_potong_stok')->value('qty'), 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) DB::table('jersey_sublime_potong_stok')->value('biaya'), 0.01);
        $this->assertSame(1, DB::table('kartu_stok')->where('tipe', 'IN')->where('id_bahan', $this->idPaper)->count());

        // Naikkan lagi jadi 2 roll: 1,5 roll dipotong tambahan.
        $this->put(route('jersey.orders.sublime-usage.update', [$this->idOrder, $id]), [
            'panjang_m' => 20,
            'lebar_m' => 16,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(98.0, $this->stok($this->idPaper), 0.0001);
        $this->assertEqualsWithDelta(2.0, (float) DB::table('jersey_sublime_potong_stok')->value('qty'), 0.0001);
        $this->assertEqualsWithDelta(1000.0, (float) DB::table('jersey_sublime_potong_stok')->value('biaya'), 0.01);
        // OUT awal (1 roll) + OUT koreksi (1,5 roll).
        $this->assertSame(2, DB::table('kartu_stok')->where('tipe', 'OUT')->where('id_bahan', $this->idPaper)->count());

        // HPP total = 500 (awal) - 250 (turun) + 750 (naik) = 1000.
        $this->assertEqualsWithDelta(1000.0, (float) DB::table('jurnal_umum')->where('kode_akun', '5000')->sum(DB::raw('debet - kredit')), 0.01);
    }

    public function test_halaman_detail_menampilkan_input_dimensi_dan_form_edit(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idPaper,
            'panjang_m' => 2,
            'lebar_m' => 3,
            'catatan' => 'dimensi uji',
        ]);

        $this->get(route('jersey.orders.show', $this->idOrder))
            ->assertOk()
            ->assertSee('2,00 &times; 3,00 m', false)
            ->assertSee('Edit pemakaian')
            ->assertSee('Simpan Koreksi')
            // Baris roll tidak menampilkan input qty di form edit: qty
            // selalu diturunkan dari dimensi/luas supaya koreksi tidak
            // tertimpa nilai luas yang ikut terkirim.
            ->assertSee('Atau luas')
            ->assertSee('Isi panjang', false);
    }

    public function test_form_edit_tinta_tetap_memakai_qty_liter(): void
    {
        $this->post(route('jersey.orders.sublime-usage', $this->idOrder), [
            'id_bahan' => $this->idTinta,
            'qty' => 0.25,
            'qty_estimasi' => 0.3,
        ])->assertRedirect();

        $this->get(route('jersey.orders.show', $this->idOrder))
            ->assertOk()
            ->assertSee('Bahan ini tidak memakai dimensi')
            ->assertSee('Estimasi (liter)');
    }
}
