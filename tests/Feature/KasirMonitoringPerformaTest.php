<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Optimasi Monitoring Kasir - jaminan kesetaraan hasil.
 *
 * Halaman ini dulu memakai satu query: `ORDER BY COALESCE(updated_at,
 * tgl_order) DESC` + `paginate(20)`. Pada 1 juta nota itu berarti filesort
 * seluruh tabel (diukur 18-20 detik untuk baris, ditambah 15 detik untuk
 * hitungan paginasi). Sekarang dipecah: 20 id diambil dulu memakai indeks
 * `updated_at`, lalu kolom tampilan diambil untuk 20 id itu saja.
 *
 * Yang diuji di sini bukan kecepatan, melainkan bahwa hasilnya TIDAK berubah:
 * baris, urutan, dan isi tiap halaman harus sama persis dengan rumus lama.
 */
class KasirMonitoringPerformaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idKonsumen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);

        $golongan = DB::table('golongan_konsumen')->insertGetId([
            'nama_golongan' => 'Retail',
            'keterangan' => '-',
        ]);

        $this->idKonsumen = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) \Illuminate\Support\Str::uuid(),
            'nama_konsumen' => 'Konsumen Uji',
            'telepon' => '0800',
            'alamat' => '-',
            'id_golongan' => $golongan,
        ]);
    }

    /** Nota standar yang lolos filter default (Belum Bayar). */
    private function nota(string $nomor, $tglOrder, $updatedAt): int
    {
        return DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nomor,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $this->idKonsumen,
            'id_user_kasir' => $this->admin->id_user,
            'tgl_order' => $tglOrder,
            'total_bayar' => 100000,
            'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir',
            'created_at' => $tglOrder,
            'updated_at' => $updatedAt,
        ]);
    }

    /**
     * 26 nota dengan `updated_at` sengaja BERBEDA dari `tgl_order`, supaya
     * urutan yang dihasilkan benar-benar membuktikan kolom mana yang dipakai.
     */
    private function seedNota(): void
    {
        $dasar = now()->subDays(40);

        for ($i = 1; $i <= 26; $i++) {
            $this->nota(
                'N-PERF-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                $dasar->copy()->addDays($i),
                // Urutan updated_at dibalik dari tgl_order: nota ke-26 paling lama.
                $dasar->copy()->addDays(27 - $i)
            );
        }
    }

    /** Id sesuai rumus LAMA: COALESCE(updated_at, tgl_order) DESC. */
    private function idReferensi(int $limit, int $offset = 0): array
    {
        return DB::table('transaksi')
            ->where('status_nota', '!=', 'Dibatalkan')
            ->where('status_order', 'Diterima Kasir')
            ->orderByRaw('COALESCE(updated_at, tgl_order) DESC')
            ->orderBy('id_transaksi', 'desc')
            ->limit($limit)
            ->offset($offset)
            ->pluck('id_transaksi')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function idDariHalaman(string $url): array
    {
        $respons = $this->actingAs($this->admin)->get($url);
        $respons->assertOk();

        return collect($respons->viewData('transaksi')->items())
            ->pluck('id_transaksi')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function test_halaman_pertama_sama_dengan_urutan_rumus_lama(): void
    {
        $this->seedNota();

        $this->assertSame(
            $this->idReferensi(20),
            $this->idDariHalaman('/kasir/monitoring'),
            'Urutan 20 baris pertama harus identik dengan ORDER BY COALESCE lama'
        );
    }

    public function test_halaman_kedua_sama_dengan_slice_rumus_lama(): void
    {
        $this->seedNota();

        $this->assertSame(
            $this->idReferensi(20, 20),
            $this->idDariHalaman('/kasir/monitoring?page=2'),
            'Halaman 2 harus berisi sisa baris yang sama dengan rumus lama'
        );
    }

    public function test_total_paginasi_sama_dengan_jumlah_baris_cocok(): void
    {
        $this->seedNota();

        $respons = $this->actingAs($this->admin)->get('/kasir/monitoring');
        $respons->assertOk();

        $this->assertSame(26, $respons->viewData('transaksi')->total());
    }

    public function test_filter_status_dan_tanggal_tetap_menghasilkan_baris_yang_sama(): void
    {
        $this->seedNota();

        $lunas = $this->nota('N-PERF-LUNAS', now()->subDay(), now()->subHour());
        DB::table('pembayaran_riwayat')->insert([
            'id_transaksi' => $lunas,
            'nominal' => 100000,
            'metode' => 'Tunai',
            'tgl_bayar' => now(),
        ]);
        DB::table('transaksi')->where('id_transaksi', $lunas)->update([
            'total_terbayar' => 100000,
            'status_pembayaran' => 'Lunas',
        ]);

        // Filter eksplisit "Lunas": nota tadi harus muncul, nota Belum Bayar tidak.
        $html = $this->actingAs($this->admin)
            ->get('/kasir/monitoring?status_filtered=1&status_bayar=' . urlencode('Lunas'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('N-PERF-LUNAS', $html);
        $this->assertStringNotContainsString('N-PERF-001', $html);

        // Default (tanpa filter status): nota Lunas tidak ikut, nota Belum Bayar ikut.
        $default = $this->actingAs($this->admin)->get('/kasir/monitoring')->assertOk()->getContent();
        $this->assertStringNotContainsString('N-PERF-LUNAS', $default);
        $this->assertStringContainsString('N-PERF-', $default);
    }

    /**
     * Penjaga regresi performa: query id tidak boleh kembali memakai join
     * tampilan (memicu BNL + filesort) dan tidak boleh mengurutkan dengan
     * COALESCE (mematikan indeks).
     */
    public function test_query_pengambil_id_tidak_memakai_join_tampilan_maupun_coalesce(): void
    {
        $this->seedNota();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)->get('/kasir/monitoring')->assertOk();

        $kueri = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        DB::disableQueryLog();

        $pengambilId = $kueri->first(fn ($q) => str_contains($q, 'limit 20')
            && str_contains($q, 'from `transaksi`'));

        $this->assertNotNull($pengambilId, 'Query pengambil id halaman tidak ditemukan di query log');
        $this->assertStringNotContainsString('join `konsumen`', $pengambilId);
        $this->assertStringNotContainsString('join `users`', $pengambilId);
        $this->assertStringContainsString('order by `transaksi`.`updated_at` desc', $pengambilId);
        $this->assertStringNotContainsString('coalesce(`transaksi`.`updated_at`', $pengambilId);
    }

    /**
     * Migrasi backfill: baris lama dengan updated_at NULL diisi dari tgl_order,
     * sehingga urutan baru (updated_at) sama dengan rumus lama (COALESCE).
     */
    public function test_migrasi_mengisi_updated_at_null_dari_tgl_order(): void
    {
        $id = $this->nota('N-PERF-NULL', '2026-01-05 08:30:00', null);

        $migrasi = require database_path('migrations/2026_12_07_120000_backfill_transaksi_updated_at.php');
        $migrasi->up();

        $this->assertSame(
            '2026-01-05 08:30:00',
            (string) DB::table('transaksi')->where('id_transaksi', $id)->value('updated_at')
        );
    }
}
