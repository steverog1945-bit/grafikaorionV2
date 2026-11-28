<?php

namespace Tests\Feature;

use App\Models\ChatPesan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatTempelGambarDanSuaraTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $namaRole = 'Kasir'): User
    {
        $role = Role::factory()->create(['nama_role' => $namaRole]);

        return User::factory()->create(['id_role' => $role->id_role]);
    }

    public function test_komposer_mendukung_tempel_gambar_dan_suara_notifikasi(): void
    {
        $html = $this->actingAs($this->user())->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('id="skChatSuara"', $html);
        $this->assertStringContainsString('Matikan suara notifikasi', $html);
        $this->assertStringContainsString("localStorage.getItem('sk_suara_notifikasi')", $html);
        $this->assertStringContainsString("bunyiNotifikasi('catatan')", $html);
        $this->assertStringContainsString("chatPanel.addEventListener('paste'", $html);
        $this->assertStringContainsString('new DataTransfer()', $html);
        $this->assertStringContainsString('GAMBAR_SAH', $html);
        $this->assertStringContainsString('Lampiran gambar tidak aktif di server ini.', $html);
    }

    public function test_gambar_dikompresi_maksimal_seratus_kb(): void
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->markTestSkipped('GD tidak tersedia di lingkungan ini.');
        }

        Storage::fake('public');
        $user = $this->user();

        $gambar = imagecreatetruecolor(900, 900);
        for ($y = 0; $y < 900; $y += 3) {
            for ($x = 0; $x < 900; $x += 3) {
                imagesetpixel($gambar, $x, $y, imagecolorallocate(
                    $gambar,
                    random_int(0, 255),
                    random_int(0, 255),
                    random_int(0, 255)
                ));
            }
        }
        ob_start();
        imagepng($gambar);
        $png = ob_get_clean();
        imagedestroy($gambar);

        $path = tempnam(sys_get_temp_dir(), 'skompres');
        file_put_contents($path, $png);
        $berkas = new UploadedFile($path, 'bising.png', 'image/png', null, true);

        $this->actingAs($user)->post(route('chat.kirim'), ['gambar' => $berkas])->assertCreated();

        $tersimpan = (string) ChatPesan::query()->value('gambar');
        Storage::disk('public')->assertExists($tersimpan);
        $this->assertLessThanOrEqual(102400, Storage::disk('public')->size($tersimpan));
    }

    public function test_gambar_bernama_tempelan_diterima_tanpa_error_server(): void
    {
        Storage::fake('public');
        $user = $this->user();

        $biner = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            true
        );
        $path = tempnam(sys_get_temp_dir(), 'sktempel');
        file_put_contents($path, $biner);
        $berkas = new UploadedFile($path, 'tempelan-123.png', 'image/png', null, true);

        $res = $this->actingAs($user)->post(route('chat.kirim'), ['gambar' => $berkas]);

        $this->assertContains($res->getStatusCode(), [201, 422]);
        if ($res->getStatusCode() === 422) {
            $this->assertStringContainsString('GD', (string) $res->json('message'));
        }
    }
}
