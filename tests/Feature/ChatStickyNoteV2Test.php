<?php

namespace Tests\Feature;

use App\Models\ChatBaca;
use App\Models\ChatPesan;
use App\Models\Konsumen;
use App\Models\Role;
use App\Models\StickyNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi untuk port chat tim & sticky note dari erpV3.
 *
 * Fokus uji: error yang ditemukan saat audit referensi tidak ikut terport
 * (route catatan.pesanan belum terdaftar, DB facade tanpa import, GD mati,
 * parser error api(), role filter pada hitungan "belum", XSS lewat innerHTML,
 * sticky WA tidak menandai selesai, dan kepemilikan catatan).
 */
class ChatStickyNoteV2Test extends TestCase
{
    use RefreshDatabase;

    private function user(string $namaRole, array $idMenu = []): User
    {
        $role = Role::factory()->create(['nama_role' => $namaRole]);

        foreach ($idMenu as $idMenuId) {
            DB::table('role_permissions')->insert([
                'id_role' => $role->id_role,
                'id_menu' => $idMenuId,
                'can_view' => 1,
                'can_add' => 0,
                'can_edit' => 0,
                'can_delete' => 0,
            ]);
        }

        return User::factory()->create(['id_role' => $role->id_role]);
    }

    private function konsumen(string $nama = 'Pelanggan Uji', string $telepon = '08123456789'): Konsumen
    {
        $idGolongan = DB::table('golongan_konsumen')->insertGetId([
            'nama_golongan' => 'Uji',
            'keterangan' => '-',
        ]);
        $id = DB::table('konsumen')->insertGetId([
            'id_unique' => (string) Str::uuid(),
            'nama_konsumen' => $nama,
            'telepon' => $telepon,
            'alamat' => '-',
            'id_golongan' => $idGolongan,
        ]);

        return Konsumen::findOrFail($id);
    }

    private function transaksi(int $idKonsumen, int $idUser, string $nota = 'NOTA-UJI-001'): int
    {
        return (int) DB::table('transaksi')->insertGetId([
            'nomor_nota' => $nota,
            'tipe_order' => 'Reguler',
            'id_konsumen' => $idKonsumen,
            'id_user_kasir' => $idUser,
            'tgl_order' => now(),
            'total_bayar' => 1000,
            'status_pembayaran' => 'Belum Bayar',
            'status_nota' => 'Aktif',
            'status_order' => 'Diterima Kasir',
            'status_collecting' => 'Belum Diambil',
        ]);
    }

    public function test_tamu_ditolak_di_semua_endpoint_chat_dan_catatan(): void
    {
        $rute = [
            route('chat.pesan'), route('chat.tujuan'), route('catatan.index'),
            route('catatan.konsumen'), route('catatan.pesanan'),
        ];

        foreach ($rute as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        $this->getJson(route('chat.avatar', ['id_user' => 1]))->assertUnauthorized();
        $this->postJson(route('chat.kirim'), [])->assertUnauthorized();
        $this->patchJson(route('chat.update', ['id' => 1]), [])->assertUnauthorized();
        $this->deleteJson(route('chat.hapus', ['id' => 1]))->assertUnauthorized();
        $this->postJson(route('catatan.store'), [])->assertUnauthorized();
    }

    public function test_layout_merender_panel_chat_dan_catatan_untuk_pengguna_login(): void
    {
        $user = $this->user('Administrator');

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('id="skRail"', false)
            ->assertSee('id="skPanel"', false)
            ->assertSee('id="skChat"', false)
            ->assertSee('id="skStickyFloat"', false)
            ->assertSee('Chat Tim')
            ->assertSee('Catatan Konsumen');
    }

    public function test_komposer_chat_memakai_area_ketik_yang_dapat_tumbuh_dan_tidak_dipaksa_font_kecil(): void
    {
        $user = $this->user('Kasir');

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('class="sk-chat-meta"', $html);
        $this->assertStringContainsString('class="sk-chat-baris"', $html);
        $this->assertStringContainsString('id="skChatTujuan" class="sk-select" data-typography-preserve', $html);
        $this->assertStringContainsString('id="skChatIsi" rows="2" maxlength="2000" data-typography-preserve', $html);
        $this->assertStringContainsString('function ukurChat()', $html);
        $this->assertStringContainsString("chatIsi.addEventListener('input', ukurChat)", $html);
        $this->assertStringContainsString("card.style.setProperty('--sk-warna', warna)", $html);
    }

    public function test_endpoint_chat_mengembalikan_daftar_kosong_dan_hitung_belum_nol(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->getJson(route('chat.pesan'))
            ->assertOk()
            ->assertJsonPath('pesan', [])
            ->assertJsonPath('belum', 0)
            ->assertJsonPath('saya', $user->id_user);
    }

    public function test_daftar_tujuan_memiliki_broadcast_dan_role(): void
    {
        $user = $this->user('Kasir');

        $data = $this->actingAs($user)->getJson(route('chat.tujuan'))->assertOk()->json('tujuan');

        $this->assertSame('all', $data[0]['tipe']);
        $this->assertSame('Semua tim', $data[0]['label']);
        $this->assertContains('Role: Kasir', collect($data)->pluck('label')->all());
    }

    public function test_kirim_pesan_teks_berhasil_dan_membuang_karakter_kendali(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('chat.kirim'), [
            'isi' => "Halo\x00 tim\x01",
        ])->assertCreated()->assertJsonPath('pesan.isi', 'Halo tim');

        $this->assertDatabaseHas('chat_pesan', [
            'id_pengirim' => $user->id_user,
            'isi' => 'Halo tim',
        ]);

        $this->actingAs($user)->getJson(route('chat.pesan'))
            ->assertOk()
            ->assertJsonCount(1, 'pesan')
            ->assertJsonPath('belum', 0);
    }

    public function test_pesan_kosong_tanpa_lampiran_ditolak_dengan_422(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('chat.kirim'), [
            'isi' => '   ',
        ])->assertStatus(422)->assertJsonPath('message', 'Tulis pesan atau lampirkan berkas.');
    }

    public function test_satu_pesan_tidak_boleh_menargetkan_akun_dan_role_sekaligus(): void
    {
        $user = $this->user('Administrator');
        $penerima = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('chat.kirim'), [
            'isi' => 'Halo',
            'id_penerima' => $penerima->id_user,
            'id_role_target' => $penerima->id_role,
        ])->assertStatus(422)->assertJsonPath('message', 'Pilih salah satu tujuan: akun atau role.');
    }

    public function test_kirim_pesan_ke_diri_sendiri_ditolak(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('chat.kirim'), [
            'isi' => 'Catatan untuk diri sendiri',
            'id_penerima' => $user->id_user,
        ])->assertStatus(422)->assertJsonPath('message', 'Tidak bisa mengirim pesan ke diri sendiri.');
    }

    public function test_lampiran_gambar_tidak_pernah_menjadi_fatal_error(): void
    {
        $user = $this->user('Kasir');
        Storage::fake('public');

        // PNG 1x1 sah. Tanpa GD controller mengembalikan 422 yang jelas;
        // dengan GD berkas didekode ulang jadi JPEG dan balasannya 201.
        $biner = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAACXBIWXMAAA7EAAAOxAGVKw4bAAAALElEQVQokWP8//8/AymAiSTVDAwMLBDqpKYmQaXm16+TY8OohpGigZHmqRUAJ5oJG0XWvDIAAAAASUVORK5CYII=',
            true
        );
        $path = tempnam(sys_get_temp_dir(), 'skpng');
        file_put_contents($path, $biner);
        $berkas = new UploadedFile($path, 'uji.png', 'image/png', null, true);

        $res = $this->actingAs($user)->post(route('chat.kirim'), [
            'gambar' => $berkas,
        ]);

        $this->assertContains($res->getStatusCode(), [201, 422]);
        if (function_exists('imagecreatefromstring')) {
            $res->assertCreated();
            $this->assertIsString($res->json('pesan.gambar'));
            $this->assertNotSame('', $res->json('pesan.gambar'));

            // JSON mengembalikan URL publik; berkas aslinya dicek lewat kolom DB.
            $gambarPath = ChatPesan::query()->value('gambar');
            $this->assertIsString($gambarPath);
            Storage::disk('public')->assertExists($gambarPath);
        } else {
            $pesan = $res->json('message') ?? '';
            $this->assertTrue(
                str_contains($pesan, 'GD'),
                'Tanpa GD pesan harus menjelaskan penyebabnya, bukan 500.'
            );
        }

        @unlink($path);
    }

    public function test_isi_pesan_disimpan_mentah_tetapi_dirender_dengan_textcontent(): void
    {
        $user = $this->user('Kasir');
        $berbahaya = '<script>alert("xss")</script>';

        $this->actingAs($user)->postJson(route('chat.kirim'), [
            'isi' => $berbahaya,
        ])->assertCreated();

        $this->actingAs($user)->getJson(route('chat.pesan'))
            ->assertOk()
            ->assertJsonPath('pesan.0.isi', $berbahaya);

        $sumber = (string) file_get_contents(resource_path('views/layouts/_chat-sticky.blade.php'));
        $this->assertStringContainsString('textContent = p.isi', $sumber);
        $this->assertStringNotContainsString('innerHTML = p.isi', $sumber);
    }

    public function test_filter_role_dipakai_baik_untuk_daftar_maupun_hitung_belum(): void
    {
        $admin = $this->user('Administrator');
        $kasirA = $this->user('Kasir');
        $kasirB = $this->user('Kasir');

        // Empat pesan dari kasir B: broadcast, DM ke kasir A, DM ke admin,
        // dan pesan role Kasir. Kasir A hanya boleh melihat 3 (bukan DM ke admin).
        $this->actingAs($kasirB)->postJson(route('chat.kirim'), ['isi' => 'broadcast']);
        $this->actingAs($kasirB)->postJson(route('chat.kirim'), [
            'isi' => 'dm-kasir', 'id_penerima' => $kasirA->id_user,
        ]);
        $this->actingAs($kasirB)->postJson(route('chat.kirim'), [
            'isi' => 'dm-admin', 'id_penerima' => $admin->id_user,
        ]);
        $this->actingAs($kasirB)->postJson(route('chat.kirim'), [
            'isi' => 'role-kasir', 'id_role_target' => $kasirA->id_role,
        ]);

        ChatBaca::updateOrCreate(['id_user' => $kasirA->id_user], ['id_pesan_terakhir' => 0]);
        ChatBaca::updateOrCreate(['id_user' => $admin->id_user], ['id_pesan_terakhir' => 0]);

        $lihatKasir = $this->actingAs($kasirA)->getJson(route('chat.pesan'))->assertOk();
        $lihatAdmin = $this->actingAs($admin)->getJson(route('chat.pesan'))->assertOk();

        $this->assertSame(3, $lihatKasir->json('belum'));
        $this->assertCount(3, $lihatKasir->json('pesan'));
        $this->assertSame(4, $lihatAdmin->json('belum'));
        $this->assertCount(4, $lihatAdmin->json('pesan'));
        $this->assertNotContains('dm-admin', collect($lihatKasir->json('pesan'))->pluck('isi')->all());
    }

    public function test_tandai_baca_menyimpan_id_terakhir(): void
    {
        $user = $this->user('Kasir');
        $lain = $this->user('Gudang');
        $this->actingAs($lain)->postJson(route('chat.kirim'), ['isi' => 'satu']);
        $this->actingAs($lain)->postJson(route('chat.kirim'), ['isi' => 'dua']);

        $id = (int) ChatPesan::max('id_pesan');
        $this->actingAs($user)->postJson(route('chat.baca'), [
            'id_terakhir' => $id,
        ])->assertOk()->assertJsonPath('id_terakhir', $id);

        $this->assertSame($id, (int) ChatBaca::where('id_user', $user->id_user)->value('id_pesan_terakhir'));
        $this->actingAs($user)->getJson(route('chat.pesan'))->assertOk()->assertJsonPath('belum', 0);
    }

    public function test_catatan_hanya_bisa_diakses_oleh_pemiliknya(): void
    {
        $pemilik = $this->user('Kasir');
        $lain = $this->user('Gudang');

        $this->actingAs($pemilik)->postJson(route('catatan.store'), [
            'judul' => 'Pengingat pribadi',
            'isi' => 'Rahasia',
        ])->assertCreated();

        $id = (int) StickyNote::query()->value('id_note');

        $this->actingAs($lain)->getJson(route('catatan.index'))
            ->assertOk()
            ->assertJsonPath('catatan', []);
        $this->actingAs($lain)->patchJson(route('catatan.update', $id), [
            'judul' => 'Ditulis orang lain',
        ])->assertNotFound();
        $this->actingAs($lain)->deleteJson(route('catatan.destroy', $id))->assertNotFound();
    }

    public function test_validasi_catatan_menolak_judul_kosong_dan_warna_tidak_dikenal(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => '',
        ])->assertStatus(422);

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Uji',
            'warna' => 'neon',
        ])->assertStatus(422);
    }

    public function test_pencarian_konsumen_dan_pesanan_tersedia_tanpa_fatal(): void
    {
        $user = $this->user('Kasir', [7, 61]);
        $konsumen = $this->konsumen('Sari Carton', '08123456789');
        $this->transaksi($konsumen->id_konsumen, $user->id_user, 'NOTA-UJI-42');

        $this->actingAs($user)->getJson(route('catatan.konsumen').'?q=Sa')
            ->assertOk()
            ->assertJsonFragment(['nama' => 'Sari Carton']);

        // Regresi langsung untuk dua blocker di erpV3: route tidak terdaftar
        // dan DB facade tidak di-import di StickyNoteController.
        $this->actingAs($user)->getJson(route('catatan.pesanan').'?q=NOTA-UJI-42')
            ->assertOk()
            ->assertJsonPath('hasil.0.nota', 'NOTA-UJI-42')
            ->assertJsonPath('hasil.0.id_konsumen', $konsumen->id_konsumen);
    }

    public function test_kueri_pendek_mengembalikan_hasil_kosong(): void
    {
        $user = $this->user('Kasir', [7, 61]);

        $this->actingAs($user)->getJson(route('catatan.konsumen').'?q=A')
            ->assertOk()
            ->assertJsonPath('hasil', []);
        $this->actingAs($user)->getJson(route('catatan.pesanan').'?q=N')
            ->assertOk()
            ->assertJsonPath('hasil', []);
    }

    public function test_sticky_wa_menyertakan_pesan_dan_menandai_selesai(): void
    {
        $user = $this->user('Kasir', [7]);
        $konsumen = $this->konsumen('Budi Wijaya', '0812-3456-789');

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Banner selesai',
            'id_konsumen' => $konsumen->id_konsumen,
            'is_sticky' => true,
        ])->assertCreated()->assertJsonPath('catatan.sticky', true);

        $index = $this->actingAs($user)->getJson(route('catatan.index'))->assertOk();
        $catatan = $index->json('catatan.0');

        $this->assertSame('https://wa.me/628123456789', $catatan['wa']);
        $this->assertStringStartsWith('https://wa.me/628123456789?text=', $catatan['wa_selesai']);
        parse_str((string) parse_url($catatan['wa_selesai'], PHP_URL_QUERY), $query);
        $this->assertStringContainsString('Banner selesai', $query['text'] ?? '');
        $this->assertStringContainsString('sudah selesai', $query['text'] ?? '');

        $this->actingAs($user)->patchJson(route('catatan.update', $catatan['id']), [
            'selesai' => true,
        ])->assertOk()
            ->assertJsonPath('catatan.selesai', true)
            ->assertJsonPath('catatan.sticky', true);
    }

    public function test_catatan_terlambat_ditandai_dan_input_konsumen_dikosongkan_di_klien(): void
    {
        $user = $this->user('Kasir');

        $this->actingAs($user)->postJson(route('catatan.store'), [
            'judul' => 'Sudah lewat',
            'ingatkan_pada' => now()->subDay()->format('Y-m-d H:i:s'),
        ])->assertCreated()->assertJsonPath('catatan.terlambat', true);

        $sumber = (string) file_get_contents(resource_path('views/layouts/_chat-sticky.blade.php'));
        $this->assertStringContainsString('kosongkanKonsumen();', $sumber);
        $this->assertStringContainsString('kosongkanPesanan();', $sumber);
        $this->assertStringContainsString('ubahCatatan(n.id, { selesai: true })', $sumber);
    }

    public function test_chat_tidak_menjadi_500_saat_tabel_belum_tersedia(): void
    {
        $user = $this->user('Kasir');
        Schema::shouldReceive('hasTable')->with('chat_pesan')->andReturn(false);

        $pesan = 'Fitur chat belum aktif pada instalasi ini. Hubungi administrator untuk menjalankan migrasi di lingkungan isolasi.';

        $this->actingAs($user)->getJson(route('chat.pesan'))
            ->assertStatus(503)
            ->assertJsonPath('message', $pesan);
        $this->actingAs($user)->postJson(route('chat.kirim'), ['isi' => 'Halo'])
            ->assertStatus(503)
            ->assertJsonPath('message', $pesan);
    }

    public function test_catatan_tidak_menjadi_500_saat_tabel_belum_tersedia(): void
    {
        $user = $this->user('Kasir');
        Schema::shouldReceive('hasTable')->with('sticky_note')->andReturn(false);

        $pesan = 'Fitur catatan belum aktif pada instalasi ini. Hubungi administrator untuk menjalankan migrasi di lingkungan isolasi.';

        $this->actingAs($user)->getJson(route('catatan.index'))
            ->assertStatus(503)
            ->assertJsonPath('message', $pesan);
        $this->actingAs($user)->postJson(route('catatan.store'), ['judul' => 'Uji'])
            ->assertStatus(503)
            ->assertJsonPath('message', $pesan);
    }

    public function test_pesan_hanya_bisa_diubah_oleh_penulisnya(): void
    {
        $penulis = $this->user('Kasir');
        $lain = $this->user('Gudang');

        $id = (int) $this->actingAs($penulis)->postJson(route('chat.kirim'), [
            'isi' => 'Teks awal',
        ])->assertCreated()->json('pesan.id');

        $this->actingAs($penulis)->patchJson(route('chat.update', ['id' => $id]), [
            'isi' => 'Teks sudah diubah',
        ])->assertOk()->assertJsonPath('pesan.isi', 'Teks sudah diubah')
            ->assertJsonPath('pesan.bisa_ubah', true);

        $this->assertDatabaseHas('chat_pesan', [
            'id_pesan' => $id,
            'isi' => 'Teks sudah diubah',
        ]);

        $this->actingAs($lain)->patchJson(route('chat.update', ['id' => $id]), [
            'isi' => 'Penyusupan',
        ])->assertForbidden();

        $this->actingAs($penulis)->patchJson(route('chat.update', ['id' => $id]), [
            'isi' => '   ',
        ])->assertStatus(422);
    }

    public function test_pesan_bisa_dihapus_oleh_penulis_atau_administrator_saja(): void
    {
        $penulis = $this->user('Kasir');
        $lain = $this->user('Gudang');
        $admin = $this->user('Administrator');

        $id = (int) $this->actingAs($penulis)->postJson(route('chat.kirim'), [
            'isi' => 'Pesan yang akan dihapus',
        ])->assertCreated()->json('pesan.id');

        $this->actingAs($lain)->deleteJson(route('chat.hapus', ['id' => $id]))->assertForbidden();
        $this->assertDatabaseHas('chat_pesan', ['id_pesan' => $id]);

        $this->actingAs($admin)->deleteJson(route('chat.hapus', ['id' => $id]))
            ->assertOk()->assertJsonPath('dihapus', $id);
        $this->assertDatabaseMissing('chat_pesan', ['id_pesan' => $id]);
    }

    public function test_akun_nonaktif_tidak_muncul_di_tujuan_dan_tidak_bisa_ditargetkan(): void
    {
        $aktif = $this->user('Kasir');
        $nonaktif = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Gudang'])->id_role,
            'is_active' => false,
        ]);

        $tujuan = $this->actingAs($aktif)->getJson(route('chat.tujuan'))->assertOk()->json('tujuan');
        $this->assertNotContains($nonaktif->id_user, collect($tujuan)->where('tipe', 'user')->pluck('id')->all());

        $this->actingAs($aktif)->postJson(route('chat.kirim'), [
            'isi' => 'Untuk akun nonaktif',
            'id_penerima' => $nonaktif->id_user,
        ])->assertStatus(422);
    }

    public function test_avatar_chat_hanya_tersedia_untuk_akun_yang_berbagi_percakapan(): void
    {
        Storage::fake('public');

        $pengirim = $this->user('Kasir');
        $penerima = $this->user('Gudang');
        $asing = $this->user('Produksi');
        $berkas = 'u' . $pengirim->id_user . '_uji.jpg';
        Storage::disk('public')->put('profil/' . $berkas, 'isi-gambar-uji');
        $pengirim->forceFill(['foto_profil' => $berkas])->save();

        $id = (int) $this->actingAs($pengirim)->postJson(route('chat.kirim'), [
            'isi' => 'Foto profil terpasang',
            'id_penerima' => $penerima->id_user,
        ])->assertCreated()->json('pesan.id');

        $this->assertStringContainsString(
            route('chat.avatar', ['id_user' => $pengirim->id_user]),
            (string) $this->actingAs($pengirim)->getJson(route('chat.pesan'))->json('pesan.0.foto')
        );

        $this->actingAs($pengirim)->get(route('chat.avatar', ['id_user' => $pengirim->id_user]))->assertOk();
        $this->actingAs($penerima)->get(route('chat.avatar', ['id_user' => $pengirim->id_user]))->assertOk();
        $this->actingAs($asing)->get(route('chat.avatar', ['id_user' => $pengirim->id_user]))->assertNotFound();

        $this->actingAs($penerima)->deleteJson(route('chat.hapus', ['id' => $id]))->assertForbidden();
    }

    public function test_badge_sidebar_dibatasi_pada_spk_produksi_dan_monitoring_kasir(): void
    {
        $user = $this->user('Kasir');

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString(
            "const FOKUS_NOTIF = ['/spk', '/produksi', '/kasir/monitoring'];",
            $html
        );
        $this->assertStringContainsString('const DASAR_NOTIF =', $html);
        $this->assertStringContainsString('const fokusNotif = (p) => FOKUS_NOTIF.includes(p);', $html);
    }

    public function test_sticky_island_berada_di_atas_dan_ringkas_sampai_diketuk(): void
    {
        $user = $this->user('Kasir');

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString("tombol.id = 'skStickyIsland';", $html);
        $this->assertStringContainsString("tombol.setAttribute('aria-controls', 'skStickyIsi');", $html);
        $this->assertStringContainsString("tombol.addEventListener('click', function () { setStickyBuka(!stickyBuka); });", $html);
        $this->assertStringContainsString('if (stickyBuka) setStickyBuka(false);', $html);

        $css = (string) file_get_contents(resource_path('css/chat-sticky.css'));
        $this->assertStringContainsString('top: calc(8px + env(safe-area-inset-top, 0px));', $css);
        $this->assertStringContainsString('.sk-sticky-island-isi {', $css);
        $this->assertStringNotContainsString('bottom: calc(190px + env(safe-area-inset-bottom, 0px))', $css);
    }

    public function test_polling_chat_menyelaraskan_perubahan_dan_penghapusan(): void
    {
        $user = $this->user('Kasir');

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('api(SUMBER.chat).then(function (j)', $html);
        $this->assertStringContainsString('JSON.stringify(lama) !== JSON.stringify(p)', $html);
        $this->assertStringContainsString('Object.keys(petaPesan).forEach', $html);
        $this->assertStringNotContainsString("?setelah=' + encodeURIComponent(chatId)", $html);
    }

    public function test_migrasi_baru_memiliki_down_dan_tidak_menghapus_tabel_lain(): void
    {
        foreach ([
            database_path('migrations/2026_11_27_130000_create_chat_tim_tables.php'),
            database_path('migrations/2026_11_27_130100_create_sticky_note_table.php'),
        ] as $file) {
            $sumber = (string) file_get_contents($file);
            $this->assertStringContainsString('public function down(): void', $sumber, $file);
            $this->assertStringContainsString('Schema::hasTable', $sumber, $file);
        }
    }
}
