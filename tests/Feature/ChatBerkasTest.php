<?php

namespace Tests\Feature;

use App\Models\ChatPesan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatBerkasTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $namaRole = 'Kasir'): User
    {
        $role = Role::factory()->create(['nama_role' => $namaRole]);

        return User::factory()->create(['id_role' => $role->id_role]);
    }

    private function unggah(string $nama, string $isi): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'chatberkas');
        file_put_contents($path, $isi);

        return new UploadedFile($path, $nama, null, null, true);
    }

    private function docx(bool $makro = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'chatdocx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><document/>');
        if ($makro) {
            $zip->addFromString('word/vbaProject.bin', 'macro');
        }
        $zip->close();

        return new UploadedFile($path, 'laporan.docx', null, null, true);
    }

    public function test_berkas_pdf_sah_disimpan_privat_dan_diunduh_sebagai_attachment(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $res = $this->actingAs($user)->post(route('chat.kirim'), [
            'isi' => 'Laporan produksi',
            'berkas' => $this->unggah('laporan.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        ]);

        $res->assertCreated()
            ->assertJsonPath('pesan.berkas.nama', 'laporan.pdf')
            ->assertJsonPath('pesan.berkas.mime', 'application/pdf');

        $id = (int) $res->json('pesan.id');
        $path = (string) ChatPesan::query()->value('berkas');
        $this->assertMatchesRegularExpression('#^chat-berkas/[A-Za-z0-9]{40}\.pdf$#', $path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);

        $unduh = $this->actingAs($user)->get(route('chat.berkas', ['id' => $id]));
        $unduh->assertOk();
        $this->assertSame('application/pdf', $unduh->headers->get('content-type'));
        $this->assertSame('nosniff', $unduh->headers->get('x-content-type-options'));
        $this->assertStringContainsString('attachment', (string) $unduh->headers->get('content-disposition'));
        $this->assertStringContainsString('laporan.pdf', (string) $unduh->headers->get('content-disposition'));
    }

    public function test_berkas_berbahaya_ditolak_tanpa_menyimpan_apa_pun(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $kasus = [
            ['virus.exe', 'MZ'],
            ['skrip.php', '<?php system($_GET["c"]); ?>'],
            ['halaman.html', '<html><script>alert(1)</script></html>'],
            ['gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'],
            ['palsu.pdf', '<html><script>alert(1)</script></html>'],
            ['palsu.docx', '<html><script>alert(1)</script></html>'],
        ];

        foreach ($kasus as [$nama, $isi]) {
            $this->actingAs($user)->post(route('chat.kirim'), [
                'berkas' => $this->unggah($nama, $isi),
            ])->assertStatus(422);
        }

        $this->assertSame(0, ChatPesan::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pdf_dengan_javascript_ditolak(): void
    {
        Storage::fake('local');

        $this->actingAs($this->user())->post(route('chat.kirim'), [
            'berkas' => $this->unggah('aktif.pdf', "%PDF-1.4\n/JavaScript (alert(1))\n%%EOF"),
        ])->assertStatus(422);

        $this->assertSame(0, ChatPesan::query()->count());
    }

    public function test_docx_bermakro_ditolak_dan_docx_sah_diterima(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->docx(true),
        ])->assertStatus(422);

        $this->assertSame(0, ChatPesan::query()->count());

        $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->docx(false),
        ])->assertCreated()->assertJsonPath('pesan.berkas.nama', 'laporan.docx');

        $path = (string) ChatPesan::query()->value('berkas');
        $this->assertStringEndsWith('.docx', $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_pengguna_lain_tidak_bisa_mengunduh_berkas_dm(): void
    {
        Storage::fake('local');
        $pengirim = $this->user();
        $penerima = $this->user();
        $asing = $this->user();

        $res = $this->actingAs($pengirim)->post(route('chat.kirim'), [
            'id_penerima' => $penerima->id_user,
            'berkas' => $this->unggah('rahasia.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertCreated();

        $id = (int) $res->json('pesan.id');

        $this->actingAs($asing)->get(route('chat.berkas', ['id' => $id]))->assertNotFound();
        $this->actingAs($penerima)->get(route('chat.berkas', ['id' => $id]))->assertOk();
        $this->actingAs($pengirim)->get(route('chat.berkas', ['id' => $id]))->assertOk();
    }

    public function test_hapus_pesan_menghapus_berkas_privat(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $res = $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->unggah('hapus.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertCreated();

        $id = (int) $res->json('pesan.id');
        $path = (string) ChatPesan::query()->value('berkas');
        Storage::disk('local')->assertExists($path);

        $this->actingAs($user)->deleteJson(route('chat.hapus', ['id' => $id]))->assertOk();

        $this->assertDatabaseMissing('chat_pesan', ['id_pesan' => $id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_gambar_dan_berkas_sekaligus_ditolak(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            true
        );

        $this->actingAs($user)->post(route('chat.kirim'), [
            'gambar' => $this->unggah('foto.png', $png),
            'berkas' => $this->unggah('laporan.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertStatus(422);

        $this->assertSame(0, ChatPesan::query()->count());
    }

    public function test_komposer_menampilkan_lampiran_dokumen(): void
    {
        $html = $this->actingAs($this->user())->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('id="skChatBerkas"', $html);
        $this->assertStringContainsString('id="skChatPreviewBerkas"', $html);
        $this->assertStringContainsString('PDF, DOCX, XLSX, PPTX, TXT, JPG, PNG, WebP', $html);
        $this->assertStringContainsString('fd.append(\'berkas\', bf)', $html);
    }

    public function test_txt_utf8_diterima_tetapi_txt_biner_ditolak(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->unggah('catatan.txt', "Baris satu\nBaris dua\n"),
        ])->assertCreated()->assertJsonPath('pesan.berkas.mime', 'text/plain');

        $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->unggah('biner.txt', "teks\0biner"),
        ])->assertStatus(422);

        $this->assertSame(1, ChatPesan::query()->count());
    }

    public function test_tamu_tidak_bisa_mengunduh_berkas(): void
    {
        Storage::fake('local');

        $this->get(route('chat.berkas', ['id' => 1]))->assertRedirect();
    }

    public function test_instalasi_tanpa_kolom_berkas_tetap_bisa_kirim_teks(): void
    {
        // Instalasi lama: tabel chat ada, kolom lampiran belum. Pesan teks
        // tidak boleh gagal 500 hanya karena kolom baru belum dimigrasi.
        Schema::shouldReceive('hasTable')->andReturn(true);
        Schema::shouldReceive('hasColumn')->andReturn(true);
        Schema::shouldReceive('hasColumns')->andReturn(false);

        $this->actingAs($this->user())->postJson(route('chat.kirim'), [
            'isi' => 'Halo dari instalasi lama',
        ])->assertCreated()
            ->assertJsonPath('pesan.isi', 'Halo dari instalasi lama')
            ->assertJsonPath('pesan.berkas', null);

        $this->assertNull(ChatPesan::query()->firstOrFail()->berkas);
    }

    public function test_gambar_bisa_dijadikan_lampiran_privat(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            true
        );

        $res = $this->actingAs($user)->post(route('chat.kirim'), [
            'berkas' => $this->unggah('foto.png', $png),
        ])->assertCreated()->assertJsonPath('pesan.berkas.mime', 'image/png');

        $path = (string) ChatPesan::query()->value('berkas');
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('chat-berkas/', $path);
        $res->assertJsonPath('pesan.berkas.nama', 'foto.png');
    }

    public function test_gambar_palsu_ditolak_sebagai_lampiran(): void
    {
        Storage::fake('local');

        $this->actingAs($this->user())->post(route('chat.kirim'), [
            'berkas' => $this->unggah('foto.png', 'ini bukan gambar'),
        ])->assertStatus(422);

        $this->assertSame(0, ChatPesan::query()->count());
    }
}
