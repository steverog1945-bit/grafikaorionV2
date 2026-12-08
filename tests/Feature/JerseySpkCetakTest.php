<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cetak SPK Jersey: pilihan kertas dan tabel yang tidak terpotong.
 *
 * Keluhan yang memicu test ini: SPK jersey dicetak ke A4 lalu sisi kanan
 * tabel (Kerah / Keterangan) terpotong, dan tidak ada cara mencetak ke A5.
 * Penyebabnya dua - halaman cetak tidak punya aturan @page sama sekali, dan
 * tabel memakai layout otomatis sehingga bisa melebar melebihi kertas.
 *
 * Test ini memeriksa halaman cetak SUNGGUHAN (HTTP ke route print), bukan
 * potongan CSS: aturan @page, kelas lebar pratinjau, toolbar pilihan kertas,
 * dan layout tabel tetap. Nilai query string yang aneh juga harus tidak
 * pernah masuk ke CSS.
 */
class JerseySpkCetakTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idKons;

    private int $tipe;

    private int $kategori;

    private int $bahan;

    private int $lengan;

    private int $kerah;

    private int $idOrder;

    private int $idLine;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $gol = DB::table('golongan_konsumen')->insertGetId(['nama_golongan' => 'G', 'keterangan' => '-']);
        $this->idKons = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Klub Uji', 'telepon' => '1', 'alamat' => '-', 'id_golongan' => $gol,
        ]);

        $now = now();
        $ambil = function (string $tabel, string $nama, array $tambahan = []) use ($now): int {
            $id = DB::table($tabel)->where('name', $nama)->value('id');

            return (int) ($id ?: DB::table($tabel)->insertGetId(array_merge(
                ['name' => $nama, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                $tambahan
            )));
        };

        $this->tipe = $ambil('jersey_product_types', 'Jersey Uji', ['has_sleeve_collar' => 1]);
        $this->kategori = $ambil('jersey_categories', 'Futsal Uji');
        $this->bahan = $ambil('jersey_materials', 'Brazil Uji');
        $this->lengan = $ambil('jersey_sleeve_types', 'Pendek', ['price_surcharge' => 0, 'sort_order' => 1]);
        $this->kerah = $ambil('jersey_collar_types', 'O-Neck', ['price_surcharge' => 0, 'sort_order' => 1]);

        DB::table('jersey_price_settings')->insert([
            'jersey_product_type_id' => $this->tipe, 'jersey_category_id' => null, 'jersey_material_id' => null,
            'kelompok' => 'dewasa', 'qty_min' => 1, 'qty_max' => null, 'price' => 100000, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach (['S', 'M', 'L'] as $i => $u) {
            if (! DB::table('jersey_sizes')->where('name', $u)->exists()) {
                DB::table('jersey_sizes')->insert([
                    'name' => $u, 'sort_order' => $i + 1, 'is_active' => 1, 'price_surcharge' => 0,
                    'kelompok' => 'dewasa', 'price_percent' => 0, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        $this->buatOrder();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buatOrder(): void
    {
        $items = [];
        for ($n = 1; $n <= 14; $n++) {
            $items[] = [
                'player_name' => 'Pemain ' . $n,
                'player_number' => (string) $n,
                'size' => ['S', 'M', 'L'][$n % 3],
                'gender' => $n % 2 ? 'L' : 'P',
                'jersey_sleeve_type_id' => $this->lengan,
                'jersey_collar_type_id' => $this->kerah,
            ];
        }

        $this->actingAs($this->admin)->post('/jersey/store', [
            'order_date' => now()->toDateString(),
            'id_konsumen' => $this->idKons,
            'team_name' => 'Klub Uji FC',
            'lines' => [[
                'nama_barang' => 'Jersey Home Dengan Nama Barang Yang Sengaja Panjang',
                'jersey_product_type_id' => $this->tipe,
                'jersey_category_id' => $this->kategori,
                'jersey_material_id' => $this->bahan,
                'jersey_sleeve_type_id' => $this->lengan,
                'jersey_collar_type_id' => $this->kerah,
                'thumbnail' => 'jersey_thumbnails/uji.jpg',
                'order_type' => 'player_list',
                'items' => $items,
            ]],
        ])->assertSessionHasNoErrors();

        $this->idOrder = (int) DB::table('jersey_orders')->value('id');
        $this->idLine = (int) DB::table('jersey_order_lines')->value('id');
        $this->assertGreaterThan(0, $this->idOrder);
        $this->assertGreaterThan(0, $this->idLine);
    }

    protected function spkPerBarang(string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)
            ->get('/jersey/' . $this->idOrder . '/lines/' . $this->idLine . '/spk' . $query);
    }

    protected function spkSemua(string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->get('/jersey/' . $this->idOrder . '/spk' . $query);
    }

    /** Isi aturan @page yang dirender server, tanpa JS toolbar. */
    protected function isiAturanHalaman(string $html): string
    {
        $this->assertSame(1, preg_match('/<style id="spk-page-opsi">(.*?)<\/style>/s', $html, $m));

        return trim($m[1]);
    }

    public function test_spk_per_barang_default_a4_dan_tabel_tidak_bisa_melebar(): void
    {
        $html = $this->spkPerBarang()->assertOk()->getContent();

        // Ada aturan @page sekarang - sebelumnya tidak ada sama sekali.
        $this->assertStringContainsString('id="spk-page-opsi"', $html);
        $this->assertStringContainsString('@page { size: A4 portrait; margin: 10mm; }', $html);

        // Pratinjau mengikuti ukuran kertas.
        $this->assertStringContainsString('class="sheet kertas-a4"', $html);
        $this->assertStringContainsString('id="spk-sheet"', $html);

        // Layout tabel tetap + pemenggalan kata: inilah yang mencegah kolom
        // kanan terpotong saat area cetak sempit.
        $this->assertStringContainsString('table-layout: fixed', $html);
        $this->assertStringContainsString('overflow-wrap: anywhere', $html);
        $this->assertStringContainsString('class="roster roster-nama"', $html);
        $this->assertStringContainsString('width: 15%', $html);
    }

    public function test_pilihan_a5_landscape_margin_sempit_dipakai_di_aturan_halaman(): void
    {
        $html = $this->spkPerBarang('?kertas=a5&orientasi=landscape&margin=sempit')->assertOk()->getContent();

        $this->assertStringContainsString('@page { size: A5 landscape; margin: 6mm; }', $html);
        $this->assertStringContainsString('class="sheet kertas-a5 orientasi-landscape"', $html);
        $this->assertStringContainsString('max-width: 148mm', $html);
        // Pratinjau mendatar memakai lebar kertas setelah ditukar.
        $this->assertStringContainsString('.sheet.kertas-a5.orientasi-landscape { max-width: 210mm; }', $html);
    }

    public function test_skala_di_bawah_seratus_diterapkan_saat_cetak_saja(): void
    {
        $html = $this->spkPerBarang('?skala=80')->assertOk()->getContent();

        $this->assertStringContainsString('zoom: 0.8', $html);
        // Zoom dibatasi di dalam @media print, bukan di layar.
        $this->assertMatchesRegularExpression('/@media print \{.*?#spk-sheet \{ zoom: 0\.8;/s', $html);
    }

    public function test_hemat_tinta_mengubah_kepala_dokumen(): void
    {
        $this->assertStringContainsString('hemat-tinta', $this->spkPerBarang('?hemat=1')->assertOk()->getContent());
        $this->assertStringNotContainsString('sheet kertas-a4 hemat-tinta', $this->spkPerBarang()->assertOk()->getContent());
    }

    public function test_nilai_query_asing_tidak_masuk_ke_css(): void
    {
        $jahat = '%3Cscript%3Ealert(1)%3C%2Fscript%3E';
        $html = $this->spkPerBarang('?kertas=' . $jahat . '&orientasi=diagonal&margin=' . $jahat . '&skala=999')->assertOk()->getContent();

        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString($jahat, $html);

        // Jatuh ke default, bukan diteruskan.
        $this->assertSame(
            '@page { size: A4 portrait; margin: 10mm; }',
            $this->isiAturanHalaman($html)
        );
    }

    public function test_toolbar_cetak_ada_dan_tidak_ikut_tercetak(): void
    {
        $html = $this->spkPerBarang()->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Pengaturan cetak"', $html);
        $this->assertStringContainsString('id="spk-kertas"', $html);
        $this->assertStringContainsString('id="spk-orientasi"', $html);
        $this->assertStringContainsString('id="spk-margin"', $html);
        $this->assertStringContainsString('id="spk-skala"', $html);
        // Toolbar dibungkus .no-print yang disembunyikan saat mencetak.
        $this->assertStringContainsString('class="print-toolbar no-print"', $html);
        $this->assertMatchesRegularExpression('/@media print \{.*?\.no-print \{ display: none !important;/s', $html);
    }

    public function test_halaman_cetak_mendefinisikan_token_warna_sendiri(): void
    {
        // Halaman cetak tidak memakai layouts/app.blade.php, jadi token warna
        // harus disuntik dari partial tema. Tanpa ini var(--ink-900) kosong:
        // kepala dokumen jadi putih dan semua garis tabel hilang.
        $html = $this->spkPerBarang()->assertOk()->getContent();

        $this->assertStringContainsString(':root {', $html);
        $this->assertStringContainsString('--ink-900: #171717', $html);
        $this->assertStringContainsString('--line-200: #e5e5e5', $html);
        // Token ramp yang tidak ikut disuntikkan tidak boleh dipakai lagi.
        $this->assertStringNotContainsString('var(--color-slate-400)', $html);
        $this->assertStringNotContainsString('var(--color-slate-50)', $html);
    }

    public function test_spk_semua_barang_juga_mendapat_pilihan_kertas(): void
    {
        $html = $this->spkSemua('?kertas=a5')->assertOk()->getContent();

        $this->assertStringContainsString('@page { size: A5 portrait; margin: 10mm; }', $html);
        $this->assertStringContainsString('class="sheet kertas-a5"', $html);
        $this->assertStringContainsString('class="roster roster-ringkas"', $html);
        $this->assertStringContainsString('aria-label="Pengaturan cetak"', $html);
        $this->assertStringContainsString('Pemain 1', $html);
    }

    public function test_f4_landscape_memakai_dimensi_eksplisit_bukan_kata_kunci(): void
    {
        // "215mm 330mm landscape" bukan CSS yang sah - dimensinya harus ditukar.
        $html = $this->spkPerBarang('?kertas=f4&orientasi=landscape')->assertOk()->getContent();

        $this->assertSame(
            '@page { size: 330mm 215mm; margin: 10mm; }',
            $this->isiAturanHalaman($html)
        );
        $this->assertStringContainsString('class="sheet kertas-f4 orientasi-landscape"', $html);
        $this->assertStringContainsString('.sheet.kertas-f4.orientasi-landscape { max-width: 330mm; }', $html);
    }

    public function test_spk_per_barang_mencetak_seluruh_pemain_bukan_terpotong(): void
    {
        $html = $this->spkPerBarang()->assertOk()->getContent();

        $this->assertSame(14, substr_count($html, 'Pemain '));
        $this->assertStringContainsString('Jersey Home Dengan Nama Barang Yang Sengaja Panjang', $html);
    }

    public function test_spk_menyebut_desainer_dan_status_desain_secara_jelas(): void
    {
        // Tanpa desainer dan tanpa file siap cetak: operator harus tahu SPK
        // masih menunggu desainer, bukan hanya melihat tanda hubung.
        $html = $this->spkPerBarang()->assertOk()->getContent();
        $this->assertStringContainsString('Belum ditentukan', $html);
        $this->assertStringContainsString('Perlu desain - desainer belum ditentukan', $html);
        $this->assertStringNotContainsString('File siap cetak', $html);

        // Desainer ditugaskan, file belum siap: nama muncul, status tetap
        // "Perlu desain" tanpa embel-embel "belum ditentukan".
        DB::table('jersey_orders')->where('id', $this->idOrder)->update([
            'id_desainer' => $this->admin->id_user,
            'file_siap_cetak' => 0,
        ]);
        $html = $this->spkPerBarang()->assertOk()->getContent();
        $this->assertStringContainsString((string) $this->admin->karyawan->nama_karyawan, $html);
        $this->assertStringContainsString('Perlu desain', $html);
        $this->assertStringNotContainsString('desainer belum ditentukan', $html);

        // File siap cetak: status berubah, desainer boleh tetap tercatat.
        DB::table('jersey_orders')->where('id', $this->idOrder)->update(['file_siap_cetak' => 1]);
        $html = $this->spkPerBarang()->assertOk()->getContent();
        $this->assertStringContainsString('File siap cetak', $html);
        $this->assertStringNotContainsString('Perlu desain - desainer belum ditentukan', $html);
    }

    public function test_gambar_acuan_tetap_besar_di_a4_dan_a5(): void
    {
        $html = $this->spkPerBarang('?kertas=a5')->assertOk()->getContent();

        // A5 tegak tidak lagi mengecilkan gambar ke 38 mm; gambar ditumpuk
        // di atas data dengan tinggi sampai 80 mm agar tetap satu halaman.
        $this->assertStringContainsString('.sheet.kertas-a5:not(.orientasi-landscape) .hero { flex-wrap: wrap; }', $html);
        $this->assertStringContainsString('flex-basis: 100%', $html);
        $this->assertStringContainsString('max-height: 80mm', $html);
        $this->assertStringNotContainsString('max-height: 38mm', $html);

        // A4/F4/Letter tetap dua kolom dengan gambar 46% lebar halaman.
        $this->assertStringContainsString('flex: 0 0 46%', $html);
        $this->assertStringContainsString('max-height: 130mm', $html);

        // Petunjuk dialog cetak: matikan fit-to-page supaya tidak mengecil.
        $this->assertStringContainsString('Fit to page / Sesuaikan ke halaman', $html);
    }

    public function test_kepala_dokumen_tidak_menempel_ke_tepi_blok_gelap(): void
    {
        $html = $this->spkPerBarang()->assertOk()->getContent();

        // Padding horizontal blok kepala bukan margin halaman: teks putih
        // harus tetap punya jarak ke tepi blok gelap. Tanpa ini tulisan
        // "Surat Perintah Kerja" dan kode dokumen menempel ke tepi dan
        // terlihat terpotong saat dicetak (terlihat di uji printer L120).
        $this->assertMatchesRegularExpression(
            '/@media print \{.*?\.topbar \{ padding-left: 4mm; padding-right: 4mm; \}/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/@media print \{.*?\.hero, \.section \{ padding-left: 0; padding-right: 0; \}/s',
            $html
        );
    }

    public function test_font_size_seluruh_isi_spk_seragam_13px(): void
    {
        $html = $this->spkPerBarang('?kertas=a5')->assertOk()->getContent();

        // Tidak ada pengurangan khusus A5, sisa (susulan), atau komponen
        // placeholder yang memakai ukuran lebih kecil di dalam lembar.
        // (Toolbar cetak di layar tidak masuk ke dalam .sheet dan tidak
        // diukur di sini.)
        $this->assertDoesNotMatchRegularExpression('/kertas-a5[^}]*font-size:\s*(10|11|12)px/', $html);
        $this->assertStringNotContainsString('style="font-size:11px"', $html);
        $this->assertStringContainsString('.sheet.kertas-a5 table.roster th,', $html); // tetap ada, tapi tanpa override font
        $this->assertStringContainsString('.hero-thumb .placeholder small { font-size: 13px; }', $html);
    }
}
