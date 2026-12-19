<?php

namespace Tests\Feature;

use App\Models\JerseyOrder;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Daftar Pesanan Jersey: kekurangan pembayaran DP / belum lunas harus terlihat
 * langsung di baris order, dan tiap order punya aksi cetak nota thermal (58mm)
 * tanpa harus membuka halaman detail dulu.
 */
class JerseyDaftarTagihanNotaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::factory()->create(['nama_role' => 'Administrator']);
        $this->admin = User::factory()->create(['id_role' => $role->id_role]);
        $this->actingAs($this->admin);
    }

    private function order(string $nomor, float $total, float $deposit, string $status): JerseyOrder
    {
        $o = JerseyOrder::create([
            'order_number' => $nomor,
            'order_date' => now()->toDateString(),
            'customer_name' => 'Tim ' . $nomor,
            'team_name' => 'Tim Uji',
        ]);

        // Kolom turunan diisi langsung supaya test ini murni memeriksa tampilan
        // daftar, bukan alur pembayaran (yang sudah diuji di JerseyAkuntansiTest).
        DB::table('jersey_orders')->where('id', $o->id)->update([
            'total' => $total,
            'deposit' => $deposit,
            'status_pembayaran' => $status,
        ]);

        return $o->fresh();
    }

    public function test_daftar_menampilkan_kekurangan_bayar_dp_dan_belum_bayar(): void
    {
        $belum = $this->order('JO-BELUM', 300000, 0, 'Belum Bayar');
        $dp = $this->order('JO-DP', 300000, 100000, 'DP');
        $lunas = $this->order('JO-LUNAS', 50000, 50000, 'Lunas');

        $r = $this->get('/jersey')->assertOk();

        $r->assertSee('jersey-order-shortfall', false);
        $r->assertSee('Belum bayar Rp 300.000');
        $r->assertSee('Kurang Rp 200.000');
        $r->assertDontSee('Kurang Rp 0');

        // Order lunas tidak boleh menampilkan teks kekurangan apa pun.
        $html = $r->getContent();
        $this->assertSame(2, substr_count($html, 'jersey-order-shortfall'));
        $this->assertNotSame(false, strpos($html, 'JO-LUNAS'));
    }

    public function test_daftar_menyediakan_aksi_cetak_nota_thermal_per_order(): void
    {
        $dp = $this->order('JO-DP', 300000, 100000, 'DP');

        $r = $this->get('/jersey')->assertOk();

        $url = route('jersey.orders.print', [$dp->id, 'thermal']);
        $r->assertSee('href="' . $url . '"', false);
        $r->assertSee('target="_blank"', false);
        $r->assertSee('Cetak Nota Thermal (58mm)');
    }

    public function test_nota_thermal_menampilkan_total_dp_dan_sisa_tagihan(): void
    {
        $dp = $this->order('JO-DP', 300000, 100000, 'DP');

        $r = $this->get(route('jersey.orders.print', [$dp->id, 'thermal']))->assertOk();
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));

        $r->assertSee('JO-DP');
        $r->assertSee('TOTAL');
        $r->assertSee('Deposit/DP');
        $r->assertSee('Rp 100.000');
        $r->assertSee('Sisa Tagihan');
        $r->assertSee('Rp 200.000');
    }
}
