<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * AUDIT KEAMANAN FASE 2 - ekspektasi aman (perbaikan F-01..F-04).
 *
 * Test ini TIDAK mereproduksi perilaku lama (yang bocor), melainkan
 * memastikan kontrol keamanan yang baru sudah tegakkan:
 *  - pencarian catatan konsumen/nota (temuan A) memerlukan izin menu dan
 *    field PII (nama, telepon, wa, nota) tidak diserahkan tanpa izin;
 *  - menautkan catatan ke konsumen/nota (temuan A) ditolak tanpa izin;
 *  - kecualikan_path (temuan B) ditegakkan untuk SEMUA metode HTTP;
 *  - KPI dashboard (temuan C) hanya boleh untuk role dengan hak melihat
 *    harga yang bukan dashboard khusus;
 *  - detail produk API (temuan D) hanya mengembalikan kolom publik aman.
 *
 * Database memakai lingkungan uji terisolasi (.env.testing + phpunit.xml).
 */
class AuditKeamananFase2Test extends TestCase
{
    use RefreshDatabase;

    private function role(string $nama, array $props = []): Role
    {
        return Role::factory()->create(array_merge(['nama_role' => $nama], $props));
    }

    private function user(Role $role): User
    {
        return User::factory()->create(['id_role' => $role->id_role]);
    }

    /** Pastikan baris menu ada agar FK role_permissions.id_menu terpenuhi. */
    private function menu(int $id, string $nama, string $url): void
    {
        DB::table('menus')->insertOrIgnore([
            'id_menu' => $id,
            'nama_menu' => $nama,
            'url_link' => $url,
            'parent_id' => 0,
            'aktif' => 1,
            'urutan' => 0,
            'jenis' => 'standar',
        ]);
    }

    /** @param array<int, string> $aksi subset view|add|edit|delete */
    private function izinMenu(Role $role, int $idMenu, array $aksi): void
    {
        DB::table('role_permissions')->insert([
            'id_role' => $role->id_role,
            'id_menu' => $idMenu,
            'can_view' => in_array('view', $aksi, true) ? 1 : 0,
            'can_add' => in_array('add', $aksi, true) ? 1 : 0,
            'can_edit' => in_array('edit', $aksi, true) ? 1 : 0,
            'can_delete' => in_array('delete', $aksi, true) ? 1 : 0,
        ]);
    }

    // ---------- data uji ----------

    private function buatKonsumen(string $nama = 'Pelanggan Rahasia'): int
    {
        $idGolongan = DB::table('golongan_konsumen')->insertGetId([
            'nama_golongan' => 'Umum Uji',
            'keterangan' => '-',
        ]);

        return (int) DB::table('konsumen')->insertGetId([
            'id_unique' => (string) Str::uuid(),
            'nama_konsumen' => $nama,
            'telepon' => '081234567890',
            'alamat' => 'Jalan Uji',
            'id_golongan' => $idGolongan,
        ]);
    }

    private function buatTransaksi(int $idKonsumen, int $idUserKasir, string $nota): int
    {
        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nota,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $idUserKasir,
            'tgl_order' => now(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir',
            'status_collecting' => 'Belum Diambil',
        ]);
    }

    // ---------- temuan A: pencarian catatan ----------

    public function test_temuan_pencarian_catatan_ditolak_role_tanpa_izin(): void
    {
        $role = $this->role('Operator Produksi Uji');
        $user = $this->user($role);
        $this->assertSame(0, DB::table('role_permissions')->where('id_role', $role->id_role)->count());

        $idKonsumen = $this->buatKonsumen('Pelanggan Rahasia');
        $this->buatTransaksi($idKonsumen, $user->id_user, 'NOTA-RAHASIA-001');

        $this->actingAs($user)->getJson('/catatan/konsumen?q=Pelanggan')->assertStatus(403);
        $this->actingAs($user)->getJson('/catatan/pesanan?q=NOTA-RAHASIA')->assertStatus(403);
    }

    public function test_pencarian_catatan_dengan_izin_menampilkan_data(): void
    {
        $role = $this->role('Kasir');
        $user = $this->user($role);
        // Konsumen (menu 7) & Riwayat Nota (menu 61).
        $this->izinMenu($role, 7, ['view']);
        $this->izinMenu($role, 61, ['view']);

        $idKonsumen = $this->buatKonsumen('Pelanggan Rahasia');
        $this->buatTransaksi($idKonsumen, $user->id_user, 'NOTA-RAHASIA-001');

        $this->actingAs($user)->getJson('/catatan/konsumen?q=Pelanggan')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $idKonsumen,
                'nama' => 'Pelanggan Rahasia',
                'telepon' => '081234567890',
            ]);

        $this->actingAs($user)->getJson('/catatan/pesanan?q=NOTA-RAHASIA')
            ->assertOk()
            ->assertJsonFragment([
                'nota' => 'NOTA-RAHASIA-001',
                'konsumen' => 'Pelanggan Rahasia',
                'telepon' => '081234567890',
            ]);
    }

    public function test_pencarian_pesanan_sembunyikan_konsumen_kosong_kalau_tanpa_izin_konsumen(): void
    {
        $role = $this->role('Riwayat Uji');
        $user = $this->user($role);
        $this->izinMenu($role, 61, ['view']); // hanya izin pesanan

        $idKonsumen = $this->buatKonsumen('Pelanggan Rahasia');
        $this->buatTransaksi($idKonsumen, $user->id_user, 'NOTA-RAHASIA-001');

        $res = $this->actingAs($user)->getJson('/catatan/pesanan?q=NOTA-RAHASIA')->assertOk();
        $this->assertSame('NOTA-RAHASIA-001', $res->json('hasil.0.nota'));
        $this->assertNull($res->json('hasil.0.konsumen'));
        $this->assertNull($res->json('hasil.0.telepon'));
    }

    public function test_store_catatan_dengan_id_konsumen_ditolak_role_tanpa_izin(): void
    {
        $role = $this->role('Operator Produksi Uji');
        $user = $this->user($role);
        $this->assertSame(0, DB::table('role_permissions')->where('id_role', $role->id_role)->count());

        $idKonsumen = $this->buatKonsumen('Pelanggan Rahasia');
        $idTransaksi = $this->buatTransaksi($idKonsumen, $user->id_user, 'NOTA-RAHASIA-001');

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Tautan disusupi',
            'id_konsumen' => $idKonsumen,
        ])->assertStatus(403);

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Tautan disusupi',
            'id_transaksi' => $idTransaksi,
        ])->assertStatus(403);

        $this->assertSame(0, DB::table('sticky_note')->count());
    }

    public function test_bentuk_catatan_menyembunyikan_pii_setelah_izin_dicabut(): void
    {
        $role = $this->role('Kasir');
        $user = $this->user($role);
        $this->izinMenu($role, 7, ['view']);

        $idKonsumen = $this->buatKonsumen('Pelanggan Rahasia');
        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Catatan konsumen',
            'id_konsumen' => $idKonsumen,
        ])->assertCreated();

        // Dengan izin, konsumen & wa masih diserahkan.
        $ini = $this->actingAs($user)->getJson(route('catatan.index'))->assertOk()->json('catatan.0');
        $this->assertSame('Pelanggan Rahasia', $ini['konsumen']);
        $this->assertSame('081234567890', $ini['telepon']);
        $this->assertStringStartsWith('https://wa.me/', (string) $ini['wa']);

        // Cabut izin konsumen: field PII harus hilang dari respons.
        DB::table('role_permissions')->where('id_role', $role->id_role)->delete();

        $ini = $this->actingAs($user)->getJson(route('catatan.index'))->assertOk()->json('catatan.0');
        $this->assertNull($ini['konsumen']);
        $this->assertNull($ini['telepon']);
        $this->assertNull($ini['wa']);
        $this->assertNull($ini['wa_selesai']);
        $this->assertNull($ini['id_konsumen']);
    }

    // ---------- temuan B: kecualikan_path untuk semua metode ----------

    public function test_kecualikan_path_jersey_master_ditegakkan_semua_metode(): void
    {
        $this->menu(38, 'Data Master Jersey', '/jersey/master');

        $role = $this->role('Kasir');
        $user = $this->user($role);
        $this->izinMenu($role, 38, ['view', 'add', 'edit', 'delete']);

        // GET sudah ditolak sebelum; POST/PUT/PATCH/DELETE juga harus ditolak.
        $this->actingAs($user)->get('/jersey/master')->assertStatus(403);
        $this->actingAs($user)->postJson('/jersey/master/categories', ['name' => 'Kategori Disusupi Kasir'])->assertStatus(403);
        $this->actingAs($user)->deleteJson('/jersey/master/entity/categories/1')->assertStatus(403);
        $this->assertDatabaseMissing('jersey_categories', ['name' => 'Kategori Disusupi Kasir']);

        // Peran lain tetap boleh mengakses (kontrol positif).
        $role2 = $this->role('Desain Uji');
        $user2 = $this->user($role2);
        $this->izinMenu($role2, 38, ['view', 'add', 'edit', 'delete']);
        $this->actingAs($user2)->get('/jersey/master')->assertOk();
        $this->actingAs($user2)->postJson('/jersey/master/categories', ['name' => 'Kategori Uji'])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertDatabaseHas('jersey_categories', ['name' => 'Kategori Uji']);
    }

    // ---------- temuan C: KPI dashboard ----------

    public function test_kpi_dashboard_ditolak_role_tanpa_hak_harga(): void
    {
        $role = $this->role('Supervisor Uji', ['boleh_lihat_harga' => 0]);
        $user = $this->user($role);

        $this->actingAs($user)->getJson('/dashboard/api/kpi')->assertStatus(403);
    }

    public function test_kpi_dashboard_ditolak_role_khusus_dashboard(): void
    {
        // Gudang memakai dashboard khusus tanpa nominal walau flag-nya true.
        $role = $this->role('Gudang');
        $user = $this->user($role);
        $this->actingAs($user)->getJson('/dashboard/api/kpi')->assertStatus(403);

        // Owner dialihkan ke audit-owner.
        $role = $this->role('Owner');
        $user = $this->user($role);
        $this->actingAs($user)->getJson('/dashboard/api/kpi')->assertStatus(403);
    }

    public function test_kpi_dashboard_dengan_hak_harga_dapat_dibaca(): void
    {
        $role = $this->role('Kasir');
        $user = $this->user($role);
        $this->actingAs($user)->getJson('/dashboard/api/kpi')
            ->assertOk()
            ->assertJsonStructure([
                'piutang', 'piutang_count', 'order_hari_ini', 'nilai_order_hari_ini',
                'kas_masuk_hari_ini', 'spk_antre', 'spk_proses', 'spk_selesai',
                'urgent_aktif', 'kas_aktif', 'updated_at',
            ]);

        $role = $this->role('Administrator');
        $user = $this->user($role);
        $this->actingAs($user)->getJson('/dashboard/api/kpi')->assertOk();
    }

    // ---------- temuan D: detail produk ----------

    public function test_halaman_tarif_listrik_ditolak_role_tanpa_hak_harga(): void
    {
        // Menu 37 (Pengaturan Aplikasi) tapi tanpa hak lihat harga: halaman
        // tarif listrik memuat parameter biaya mesin & nominal overhead.
        $this->menu(37, 'Pengaturan Aplikasi', '/pengaturan-aplikasi');
        $role = $this->role('Pengaturan Uji', ['boleh_lihat_harga' => 0]);
        $user = $this->user($role);
        $this->izinMenu($role, 37, ['view', 'add', 'edit', 'delete']);

        $this->actingAs($user)->get('/pengaturan-tarif-listrik')->assertStatus(403);
        $this->actingAs($user)->post('/pengaturan-tarif-listrik/titik/tambah', [])->assertStatus(403);
    }

    public function test_detail_produk_web_api_tidak_membalik_kolom_internal(): void
    {
        $this->menu(41, 'Input Order', '/penjualan/create');
        $role = $this->role('Operator Desain Uji');
        $user = $this->user($role);
        $this->izinMenu($role, 41, ['view']);
        DB::table('roles')->where('id_role', $role->id_role)->update(['boleh_lihat_harga' => 0]);

        $idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk Uji Audit',
            'metode_hitung' => 'ukuran',
            'min_order' => 1,
            'status' => 'aktif',
            'printing_jam_per_unit' => 1.5,
            'curring_jam_per_unit' => 0.25,
        ]);

        $res = $this->actingAs($user)->getJson("/api/penjualan/produk/{$idProduk}")->assertOk();
        $data = $res->json();

        $harapan = [
            'id_produk', 'nama_produk', 'id_mesin', 'metode_hitung', 'min_order',
            'keterangan', 'status', 'barcode', 'min_panjang', 'min_lebar',
            'min_luas_total', 'kelompok_minimum', 'spk_lengkap', 'created_at',
            'updated_at', 'lebar_roll',
        ];
        $this->assertSame($harapan, array_keys($data));
        $this->assertArrayNotHasKey('printing_jam_per_unit', $data);
        $this->assertArrayNotHasKey('curring_jam_per_unit', $data);
        $this->assertArrayNotHasKey('id_golongan', $data);
    }

    public function test_detail_produk_api_publik_tidak_membalik_kolom_internal(): void
    {
        config()->set('orion_api.enabled', true);

        $idProduk = DB::table('produk')->insertGetId([
            'nama_produk' => 'Produk API Audit',
            'metode_hitung' => 'ukuran',
            'min_order' => 1,
            'status' => 'Aktif',
            'printing_jam_per_unit' => 2,
            'curring_jam_per_unit' => 0.5,
        ]);

        $roleAdmin = $this->role('Administrator');
        $user = $this->user($roleAdmin);
        $token = \Tests\Support\TokenApiPengujian::token($user);

        $res = $this->getJson("/api/produk/{$idProduk}", [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->assertOk();

        $data = $res->json('data');
        $harapan = [
            'id_produk', 'nama_produk', 'id_mesin', 'metode_hitung', 'min_order',
            'keterangan', 'status', 'barcode', 'min_panjang', 'min_lebar',
            'min_luas_total', 'kelompok_minimum', 'spk_lengkap', 'created_at',
            'updated_at',
        ];
        $this->assertSame($harapan, array_keys($data));
        $this->assertArrayNotHasKey('printing_jam_per_unit', $data);
        $this->assertArrayNotHasKey('curring_jam_per_unit', $data);
    }
}
