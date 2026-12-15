<?php

namespace Tests\Feature;

use App\Models\JerseyOrder;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Biaya desain order jersey dipisah dari "Biaya Tambahan".
 *
 * Aturan: field hanya berlaku saat Status Desain = Perlu desain DAN Operator
 * Desain sudah dipilih. Server menolak (bukan hanya menyembunyikan field)
 * supaya angka desain tidak bisa diselundupkan lewat payload manual.
 */
class JerseyBiayaDesainTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $desainer;

    private int $idKons;

    private int $tipe;

    private int $kategori;

    private int $bahan;

    private int $ukuran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        $this->desainer = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Operator Desain'])->id_role,
        ]);

        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'G', 'keterangan' => '-']);
        $this->idKons = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(), 'nama_konsumen' => 'Klub Biaya Desain',
            'telepon' => '1', 'alamat' => '-', 'id_golongan' => $gol,
        ]);

        $now = now();
        $ambil = function (string $tabel, string $nama, array $tambahan = []) use ($now): int {
            $id = DB::table($tabel)->where('name', $nama)->value('id');

            return (int) ($id ?: DB::table($tabel)->insertGetId(array_merge(
                ['name' => $nama, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now], $tambahan
            )));
        };

        $this->tipe = $ambil('jersey_product_types', 'Jersey Biaya Desain', ['has_sleeve_collar' => 0]);
        $this->kategori = $ambil('jersey_categories', 'Futsal Biaya Desain');
        $this->bahan = $ambil('jersey_materials', 'Bahan Biaya Desain');

        DB::table('jersey_price_settings')->insert([
            'jersey_product_type_id' => $this->tipe, 'jersey_category_id' => null, 'jersey_material_id' => null,
            'kelompok' => 'dewasa', 'qty_min' => 1, 'qty_max' => null, 'price' => 100000, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('jersey_sizes')->updateOrInsert(['name' => 'M'], [
            'sort_order' => 10, 'is_active' => 1, 'price_surcharge' => 0, 'kelompok' => 'dewasa',
            'price_percent' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->ukuran = (int) DB::table('jersey_sizes')->where('name', 'M')->value('id');
    }

    private function payload(array $tambahan = []): array
    {
        return array_merge([
            'order_date' => now()->toDateString(),
            'id_konsumen' => $this->idKons,
            'team_name' => 'Klub Biaya Desain FC',
            'lines' => [[
                'nama_barang' => 'Jersey Home',
                'jersey_product_type_id' => $this->tipe,
                'jersey_category_id' => $this->kategori,
                'jersey_material_id' => $this->bahan,
                'thumbnail' => 'jersey_thumbnails/uji.jpg',
                'order_type' => 'quantity_only',
                'size_quantities' => [$this->ukuran => 2],
            ]],
        ], $tambahan);
    }

    private function order(): JerseyOrder
    {
        return JerseyOrder::firstOrFail();
    }

    public function test_biaya_desain_masuk_total_saat_perlu_desain_dan_desainer_dipilih(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
                'additional_charge' => '10.000',
                'biaya_desain' => '50.000',
            ]))
            ->assertSessionHasNoErrors();

        $order = $this->order();
        $this->assertEqualsWithDelta(50000, (float) $order->biaya_desain, 0.01);
        // 2 pcs x 100.000 + biaya tambahan 10.000 + desain 50.000.
        $this->assertEqualsWithDelta(260000, (float) $order->total, 0.01);
        $this->assertSame((int) $this->desainer->id_user, (int) $order->id_desainer);
        $this->assertFalse((bool) $order->file_siap_cetak);
    }

    public function test_biaya_desain_ditolak_saat_status_siap_cetak(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 1,
                'biaya_desain' => '50.000',
            ]))
            ->assertSessionHasErrors('biaya_desain');

        $this->assertSame(0, DB::table('jersey_orders')->count());
    }

    public function test_biaya_desain_ditolak_bila_desainer_belum_dipilih(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'biaya_desain' => '50.000',
            ]))
            ->assertSessionHasErrors('id_desainer');

        $this->assertSame(0, DB::table('jersey_orders')->count());
    }

    public function test_tanpa_biaya_desain_tetap_bisa_perlu_desain_dengan_desainer(): void
    {
        // Kolom baru tidak boleh memaksa setiap order perlu-desain diisi biaya.
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(0, (float) $this->order()->biaya_desain, 0.01);
        $this->assertEqualsWithDelta(200000, (float) $this->order()->total, 0.01);
    }

    public function test_update_menyimpan_biaya_desain_dan_menolak_saat_diubah_jadi_siap_cetak(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
            ]))
            ->assertSessionHasNoErrors();

        $order = $this->order();

        $this->actingAs($this->admin)
            ->put('/jersey/'.$order->id, [
                'status' => 'baru',
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
                'biaya_desain' => '25.000',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(25000, (float) $order->fresh()->biaya_desain, 0.01);
        $this->assertEqualsWithDelta(225000, (float) $order->fresh()->total, 0.01);

        // Pindah ke Siap cetak: desainer dikosongkan, biaya desain > 0 ditolak.
        $this->actingAs($this->admin)
            ->put('/jersey/'.$order->id, [
                'status' => 'baru',
                'file_siap_cetak' => 1,
                'biaya_desain' => '25.000',
            ])
            ->assertSessionHasErrors('biaya_desain');

        $this->assertEqualsWithDelta(25000, (float) $order->fresh()->biaya_desain, 0.01);
    }

    public function test_preview_harga_ikut_menghitung_biaya_desain(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/jersey/preview-harga', $this->payload([
            'discount' => '5.000',
            'additional_charge' => '10.000',
            'file_siap_cetak' => 0,
            'id_desainer' => $this->desainer->id_user,
            'biaya_desain' => '50.000',
        ]))->assertOk();

        // 200.000 - 5.000 + 10.000 + 50.000
        $this->assertEquals(255000, (float) $res->json('total_order'));
        $this->assertFalse((bool) $res->json('biaya_desain_ditolak'));
    }

    /** Preview memakai penjaga yang sama dengan store: fee tidak sah = 0. */
    public function test_preview_tanpa_desainer_atau_siap_cetak_tidak_menghitung_biaya(): void
    {
        // Siap cetak + biaya: preview harus sama dengan yang akan disimpan
        // bila store menerimanya (yaitu tanpa biaya), dan menandainya ditolak.
        $res = $this->actingAs($this->admin)->postJson('/jersey/preview-harga', $this->payload([
            'discount' => '5.000',
            'additional_charge' => '10.000',
            'file_siap_cetak' => 1,
            'biaya_desain' => '50.000',
        ]))->assertOk();
        $this->assertEquals(205000, (float) $res->json('total_order'));
        $this->assertTrue((bool) $res->json('biaya_desain_ditolak'));

        // Perlu desain tetapi belum ada desainer: sama.
        $res2 = $this->actingAs($this->admin)->postJson('/jersey/preview-harga', $this->payload([
            'file_siap_cetak' => 0,
            'biaya_desain' => '50.000',
        ]))->assertOk();
        $this->assertEquals(0, (float) $res2->json('biaya_desain_dihitung'));
        $this->assertTrue((bool) $res2->json('biaya_desain_ditolak'));
    }

    /**
     * Bypass lama: input disabled saat pindah ke Siap cetak membuat field
     * biaya_desain TIDAK ikut terkirim. Guard final-state harus tetap
     * menolak karena biaya lama yang efektif tidak memenuhi syarat.
     */
    public function test_update_tanpa_field_biaya_tetap_menolak_pindah_siap_cetak(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
                'biaya_desain' => '25.000',
            ]))
            ->assertSessionHasNoErrors();

        $order = $this->order();

        // Payload meniru form lama: status berubah, field biaya_desain absen.
        $this->actingAs($this->admin)
            ->put('/jersey/'.$order->id, [
                'status' => 'baru',
                'file_siap_cetak' => 1,
            ])
            ->assertSessionHasErrors('biaya_desain');

        $fresh = $order->fresh();
        $this->assertFalse((bool) $fresh->file_siap_cetak, 'penolakan tidak boleh mengubah status');
        $this->assertEqualsWithDelta(25000, (float) $fresh->biaya_desain, 0.01);
    }

    /** Format ribuan id-ID >= 1 juta diterima konsisten di store dan preview. */
    public function test_biaya_desain_format_jutaan_diterima(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
                'biaya_desain' => '1.000.000',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(1000000, (float) $this->order()->biaya_desain, 0.01);
        $this->assertEqualsWithDelta(1200000, (float) $this->order()->total, 0.01);
    }

    public function test_halaman_detail_menampilkan_biaya_desain(): void
    {
        $this->actingAs($this->admin)
            ->post('/jersey/store', $this->payload([
                'file_siap_cetak' => 0,
                'id_desainer' => $this->desainer->id_user,
                'biaya_desain' => '50.000',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get('/jersey/'.$this->order()->id)
            ->assertOk()
            ->assertSee('Biaya Desain')
            ->assertSee('50.000');
    }
}
