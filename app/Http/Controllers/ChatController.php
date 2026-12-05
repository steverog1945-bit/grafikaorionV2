<?php

namespace App\Http\Controllers;

use App\Models\ChatBaca;
use App\Models\ChatPesan;
use App\Models\Role;
use App\Models\User;
use App\Support\ChatBerkas;
use App\Support\Izin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chat internal antar pengguna yang login.
 *
 * Real-time memakai polling ringan (bukan WebSocket): klien memanggil
 * GET /chat/pesan?setelah={id} setiap beberapa detik. Endpoint baca tidak
 * dihitung throttle tulis.
 *
 * Keamanan gambar: berkas tidak pernah disimpan apa adanya. Isinya didekode
 * dengan GD, dibatasi dimensi/jumlah piksel, lalu ditulis ulang sebagai JPEG
 * dengan target maksimal ~100 KB. Bila GD tidak aktif, server mengembalikan
 * 422 yang jelas - bukan fatal error 500.
 */
class ChatController extends Controller
{
    private const MAKS_PESAN = 2000;

    private const MAKS_DIMENSI = 6000;

    /** 6000x6000 = 36 juta piksel dan sering membuat PHP kehabisan memori. */
    private const MAKS_PIKSEL = 12_000_000;

    private const LEBAR_SIMPAN = 1280;

    /** target unggah gambar chat: maksimal ~100 KB setelah dikompresi. */
    private const MAKS_BYTE_GAMBAR = 102400;

    /** Cache per-request status baca supaya 50 pesan tidak query 50 kali. */
    private ?array $petaBacaCache = null;

    private ?array $penerimaBacaCache = null;

    public function index(Request $request): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap('chat');
        }

        $userId = (int) $request->user()->id_user;
        $setelah = max(0, (int) $request->query('setelah', 0));

        $dasar = ChatPesan::with(['pengirim.karyawan', 'penerima.karyawan', 'roleTarget']);
        $this->batasiUntukUser($dasar, $request->user());

        if ($setelah > 0) {
            $pesan = (clone $dasar)->where('id_pesan', '>', $setelah)
                ->orderBy('id_pesan')
                ->limit(50)
                ->get();
        } else {
            $pesan = (clone $dasar)->orderByDesc('id_pesan')
                ->limit(50)
                ->get()
                ->sortBy('id_pesan')
                ->values();
        }

        $balasan = [
            'pesan' => $pesan->map(fn (ChatPesan $p) => $this->bentuk($p, $request->user()))->values(),
            'id_terakhir' => (int) (optional($pesan->last())->id_pesan ?? $setelah),
        ];

        if ($setelah === 0) {
            $terakhirBaca = (int) (ChatBaca::where('id_user', $userId)->value('id_pesan_terakhir') ?? 0);

            // Hitungan "belum" memakai filter yang SAMA dengan daftar pesan.
            // Tanpa ini badge bisa menghitung pesan pribadi/role yang bahkan
            // tidak boleh dilihat pengguna bersangkutan.
            $belum = ChatPesan::query()
                ->where('id_pesan', '>', $terakhirBaca)
                ->where('id_pengirim', '!=', $userId);
            $this->batasiUntukUser($belum, $request->user());

            $balasan['belum'] = (int) $belum->count();
            $balasan['saya'] = $userId;
        }

        return response()->json($balasan);
    }

    public function kirim(Request $request): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap('chat');
        }

        $penerimaRule = ['nullable', 'integer'];
        if (Schema::hasColumn('users', 'is_active')) {
            $penerimaRule[] = Rule::exists('users', 'id_user')->where(fn ($q) => $q->where('is_active', 1));
        } else {
            $penerimaRule[] = 'exists:users,id_user';
        }

        $data = $request->validate([
            'isi' => ['nullable', 'string', 'max:' . self::MAKS_PESAN],
            'gambar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'berkas' => ['nullable', 'file', 'max:' . ChatBerkas::MAKS_KB],
            'id_penerima' => $penerimaRule,
            'id_role_target' => ['nullable', 'integer', 'exists:roles,id_role'],
        ]);

        $isi = trim((string) ($data['isi'] ?? ''));
        if ($isi !== '') {
            // Buang karakter kendali yang tidak terlihat; newline/tab tetap.
            $isi = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $isi));
        }

        if ($isi === '' && ! $request->hasFile('gambar') && ! $request->hasFile('berkas')) {
            return response()->json(['message' => 'Tulis pesan atau lampirkan berkas.'], 422);
        }

        if ($request->hasFile('gambar') && $request->hasFile('berkas')) {
            return response()->json(['message' => 'Pilih satu lampiran: gambar atau berkas dokumen.'], 422);
        }

        if (! empty($data['id_penerima']) && ! empty($data['id_role_target'])) {
            return response()->json(['message' => 'Pilih salah satu tujuan: akun atau role.'], 422);
        }

        if (! empty($data['id_penerima']) && (int) $data['id_penerima'] === (int) $request->user()->id_user) {
            return response()->json(['message' => 'Tidak bisa mengirim pesan ke diri sendiri.'], 422);
        }

        $gambar = null;
        if ($request->hasFile('gambar')) {
            if (! function_exists('imagecreatefromstring')) {
                return response()->json([
                    'message' => 'Lampiran gambar belum aktif di server ini (ekstensi GD tidak tersedia). Kirim pesan teks saja.',
                ], 422);
            }

            $gambar = $this->simpanGambar($request->file('gambar'));
            if ($gambar === null) {
                return response()->json([
                    'message' => 'Gambar tidak bisa dibaca. Simpan ulang sebagai JPG/PNG/WebP lalu coba lagi.',
                ], 422);
            }
        }

        $berkas = null;
        if ($request->hasFile('berkas')) {
            if (! $this->bisaBerkas()) {
                return response()->json([
                    'message' => 'Lampiran dokumen belum aktif pada instalasi ini. Hubungi administrator untuk menjalankan migrasi di lingkungan isolasi.',
                ], 503);
            }

            $galat = ChatBerkas::periksa($request->file('berkas'));
            if ($galat !== null) {
                return response()->json(['message' => $galat], 422);
            }

            $berkas = ChatBerkas::simpan($request->file('berkas'));
            if ($berkas === null) {
                return response()->json([
                    'message' => 'Berkas gagal disimpan. Coba pilih ulang berkasnya.',
                ], 422);
            }
        }

        try {
            $atribut = [
                'id_pengirim' => (int) $request->user()->id_user,
                'id_penerima' => $data['id_penerima'] ?? null,
                'id_role_target' => $data['id_role_target'] ?? null,
                'isi' => $isi !== '' ? $isi : null,
                'gambar' => $gambar,
            ];

            // Instalasi lama tanpa migrasi lampiran tetap bisa mengirim pesan
            // teks: kolom berkas hanya ikut bila benar-benar ada.
            if ($this->bisaBerkas()) {
                $atribut['berkas'] = $berkas['path'] ?? null;
                $atribut['berkas_nama'] = $berkas['nama'] ?? null;
                $atribut['berkas_mime'] = $berkas['mime'] ?? null;
                $atribut['berkas_ukuran'] = $berkas['ukuran'] ?? null;
                $atribut['berkas_hash'] = $berkas['hash'] ?? null;
            }

            $pesan = ChatPesan::create($atribut);
        } catch (\Throwable $e) {
            // Berkas sudah tersimpan lebih dulu; jangan tinggalkan orphan.
            if ($gambar !== null) {
                Storage::disk('public')->delete($gambar);
            }
            if ($berkas !== null) {
                Storage::disk('local')->delete($berkas['path']);
            }

            return response()->json(['message' => 'Pesan gagal disimpan. Coba lagi.'], 500);
        }

        ChatBaca::updateOrCreate(
            ['id_user' => (int) $request->user()->id_user],
            ['id_pesan_terakhir' => (int) $pesan->id_pesan, 'diperbarui_pada' => now()],
        );

        $pesan->refresh()->load('pengirim.karyawan', 'penerima.karyawan', 'roleTarget');

        return response()->json(['pesan' => $this->bentuk($pesan, $request->user())], 201);
    }

    public function perbarui(Request $request, int $id): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap('chat');
        }

        $pesan = $this->pesanUntuk($id, $request);
        abort_unless((int) $pesan->id_pengirim === (int) $request->user()->id_user, 403, 'Hanya penulis yang boleh mengubah pesan.');

        $data = $request->validate([
            'isi' => ['required', 'string', 'max:' . self::MAKS_PESAN],
        ]);
        $isi = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $data['isi']));
        abort_if($isi === '', 422, 'Isi pesan tidak boleh kosong.');

        try {
            $pesan->update(['isi' => $isi]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Pesan gagal diperbarui. Coba lagi.'], 500);
        }

        $pesan->load('pengirim.karyawan', 'penerima.karyawan', 'roleTarget');

        return response()->json(['pesan' => $this->bentuk($pesan, $request->user())]);
    }

    public function hapus(Request $request, int $id): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap('chat');
        }

        $pesan = $this->pesanUntuk($id, $request);
        $saya = (int) $pesan->id_pengirim === (int) $request->user()->id_user;
        abort_unless($saya || Izin::adalahAdmin($request->user()), 403, 'Pesan ini tidak boleh dihapus.');

        if ($pesan->gambar && str_starts_with((string) $pesan->gambar, 'chat/')) {
            try {
                Storage::disk('public')->delete((string) $pesan->gambar);
            } catch (\Throwable $e) {
                // Berkas sisa boleh dibersihkan belakangan; pesan tetap harus terhapus.
            }
        }

        if ($pesan->berkas && str_starts_with((string) $pesan->berkas, 'chat-berkas/')) {
            try {
                Storage::disk('local')->delete((string) $pesan->berkas);
            } catch (\Throwable $e) {
                // Berkas sisa boleh dibersihkan belakangan; pesan tetap harus terhapus.
            }
        }

        try {
            $pesan->delete();
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Pesan gagal dihapus. Coba lagi.'], 500);
        }

        return response()->json(['dihapus' => $id]);
    }

    public function avatar(Request $request, int $id_user)
    {
        if (! $this->siap()) {
            abort(503, 'Fitur chat belum aktif pada instalasi ini.');
        }

        if (! Schema::hasColumn('users', 'foto_profil')) {
            abort(404);
        }

        $target = User::query()->findOrFail($id_user);
        if (Schema::hasColumn('users', 'is_active') && ! (bool) $target->is_active) {
            abort(404);
        }

        if ((int) $target->id_user !== (int) $request->user()->id_user) {
            // Hindari enumerasi foto: hanya sajian foto milik orang yang benar-benar
            // berbagi percakapan yang boleh dilihat peminta.
            $percakapan = ChatPesan::query()->where(function ($q) use ($id_user) {
                $q->where('id_pengirim', $id_user)->orWhere('id_penerima', $id_user);
            });
            $this->batasiUntukUser($percakapan, $request->user());
            abort_unless($percakapan->exists(), 404);
        }

        $nama = basename((string) $target->foto_profil);
        $ekstensi = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
        abort_if($nama === '' || preg_match('/[^A-Za-z0-9._-]/', $nama) || ! in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp'], true), 404);

        $path = 'profil/' . $nama;
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        $respons = response()->file($disk->path($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
        $tipe = $disk->mimeType($path);
        if (is_string($tipe) && str_starts_with($tipe, 'image/')) {
            $respons->headers->set('Content-Type', $tipe);
        }

        return $respons;
    }

    public function unduhBerkas(Request $request, int $id)
    {
        if (! $this->siap()) {
            abort(503, 'Fitur chat belum aktif pada instalasi ini.');
        }

        abort_unless($this->bisaBerkas(), 404);

        $pesan = $this->pesanUntuk($id, $request);
        $path = (string) ($pesan->berkas ?? '');
        abort_unless(
            $path !== ''
                && str_starts_with($path, 'chat-berkas/')
                && ! str_contains($path, '..'),
            404
        );

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $nama = (string) ($pesan->berkas_nama ?: basename($path));
        $mime = ChatBerkas::mime((string) pathinfo($path, PATHINFO_EXTENSION));

        return response()->download($disk->path($path), $nama, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'X-Download-Options' => 'noopen',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function tandaiBaca(Request $request): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap('chat');
        }

        $data = $request->validate([
            'id_terakhir' => ['required', 'integer', 'min:0'],
        ]);

        $id = min((int) $data['id_terakhir'], (int) (ChatPesan::max('id_pesan') ?? 0));

        ChatBaca::updateOrCreate(
            ['id_user' => (int) $request->user()->id_user],
            ['id_pesan_terakhir' => $id, 'diperbarui_pada' => now()],
        );

        return response()->json(['id_terakhir' => $id]);
    }

    public function tujuan(Request $request): JsonResponse
    {
        $roles = Role::orderBy('nama_role')->get(['id_role', 'nama_role'])
            ->map(fn (Role $r) => ['tipe' => 'role', 'id' => (int) $r->id_role, 'label' => 'Role: ' . $r->nama_role]);

        $users = User::with('karyawan')
            ->where('id_user', '!=', (int) $request->user()->id_user)
            ->when(Schema::hasColumn('users', 'is_active'), fn ($q) => $q->where('users.is_active', 1))
            ->orderBy('id_user')
            ->get()
            ->map(function (User $u) {
                $nama = optional($u->karyawan)->nama_karyawan ?? $u->username ?? 'Pengguna';

                return ['tipe' => 'user', 'id' => (int) $u->id_user, 'label' => 'Akun: ' . $nama];
            });

        return response()->json([
            'tujuan' => collect([['tipe' => 'all', 'id' => 0, 'label' => 'Semua tim']])
                ->concat($roles)
                ->concat($users)
                ->values(),
        ]);
    }

    /**
     * Instalasi yang belum menjalankan migrasi tidak boleh menghasilkan 500.
     * Cek tabel dan kolom yang dipakai endpoint, termasuk instalasi sebagian.
     */
    private function siap(): bool
    {
        return Schema::hasTable('chat_pesan')
            && Schema::hasTable('chat_baca')
            && Schema::hasColumn('chat_pesan', 'id_pengirim')
            && Schema::hasColumn('chat_pesan', 'id_penerima')
            && Schema::hasColumn('chat_pesan', 'id_role_target')
            && Schema::hasColumn('chat_pesan', 'isi')
            && Schema::hasColumn('chat_pesan', 'gambar')
            && Schema::hasColumn('chat_pesan', 'dibuat_pada')
            && Schema::hasColumn('chat_baca', 'id_user')
            && Schema::hasColumn('chat_baca', 'id_pesan_terakhir')
            && Schema::hasColumn('chat_baca', 'diperbarui_pada');
    }

    private function belumSiap(string $fitur): JsonResponse
    {
        return response()->json([
            'message' => 'Fitur ' . $fitur . ' belum aktif pada instalasi ini. Hubungi administrator untuk menjalankan migrasi di lingkungan isolasi.',
        ], 503);
    }

    /** @return array<string,mixed> */
    private function bentuk(ChatPesan $pesan, User $user): array
    {
        $nama = optional(optional($pesan->pengirim)->karyawan)->nama_karyawan
            ?? optional($pesan->pengirim)->username
            ?? 'Pengguna';

        $tujuanLabel = 'Semua tim';
        if ($pesan->id_penerima) {
            $tujuanLabel = 'Akun: ' . (optional(optional($pesan->penerima)->karyawan)->nama_karyawan
                ?? optional($pesan->penerima)->username ?? 'Pengguna');
        } elseif ($pesan->id_role_target) {
            $tujuanLabel = 'Role: ' . (optional($pesan->roleTarget)->nama_role ?? 'Role');
        }

        $foto = null;
        if (! empty($pesan->pengirim->foto_profil)) {
            $diperbarui = optional($pesan->pengirim)->updated_at;
            $versi = $diperbarui ? (int) $diperbarui->timestamp : 0;
            $foto = route('chat.avatar', ['id_user' => (int) $pesan->id_pengirim])
                . ($versi > 0 ? '?v=' . $versi : '');
        }

        $saya = (int) $pesan->id_pengirim === (int) $user->id_user;
        // Status "sudah dibaca" hanya relevan untuk pengirim. Angka dihitung
        // dari watermark per pengguna di chat_baca; lihat statusBaca().
        $baca = $saya ? $this->statusBaca($pesan) : null;

        return [
            'id' => (int) $pesan->id_pesan,
            'id_user' => (int) $pesan->id_pengirim,
            'nama' => $nama,
            'tujuan' => $tujuanLabel,
            'foto' => $foto,
            'inisial' => mb_strtoupper(mb_substr($nama, 0, 1)),
            'isi' => $pesan->isi,
            'gambar' => $pesan->gambar ? asset('storage/' . $pesan->gambar) : null,
            'berkas' => $this->bentukBerkas($pesan),
            'waktu' => optional($pesan->dibuat_pada)->toIso8601String(),
            'saya' => $saya,
            'bisa_ubah' => $saya,
            'bisa_hapus' => $saya || Izin::adalahAdmin($user),
            // Read receipt untuk pengirim:
            'dibaca' => $baca['dibaca'] ?? 0,
            'dibaca_total' => $baca['total'] ?? 0,
            'sudah_dibaca' => $baca['sudah_dibaca'] ?? false,
        ];
    }

    /**
     * Status baca untuk satu pesan pengirim kita: berapa dari total penerima
     * relevan yang sudah memajukan watermark chat_baca.id_pesan_terakhir
     * sampai atau melewati id pesan ini. Broadcast/role menghitung semua user
     * aktif kecuali pengirim; DM menghitung penerima; role menghitung anggota
     * role kecuali pengirim. total=0 => belum ada penerima yang bisa menandai.
     *
     * @return array{dibaca:int,total:int,sudah_dibaca:bool}
     */
    private function statusBaca(ChatPesan $pesan): array
    {
        $id = (int) $pesan->id_pesan;
        $sender = (int) $pesan->id_pengirim;
        [$bacaPerUser, $penerima] = $this->dataBaca();

        if ($pesan->id_penerima) {
            $kandidat = [(int) $pesan->id_penerima];
        } elseif ($pesan->id_role_target) {
            $role = (int) $pesan->id_role_target;
            $kandidat = array_values(array_filter(
                $penerima,
                fn (array $p) => $p['role'] === $role && $p['id'] !== $sender
            ));
            $kandidat = array_map(fn (array $p) => $p['id'], $kandidat);
        } else {
            $kandidat = array_values(array_filter(
                array_map(fn (array $p) => $p['id'], $penerima),
                fn (int $idUser) => $idUser !== $sender
            ));
        }

        // Penerima yang sama jangan dihitung dua kali.
        $kandidat = array_values(array_unique($kandidat));
        $total = count($kandidat);
        $dibaca = 0;
        foreach ($kandidat as $idUser) {
            if (($bacaPerUser[$idUser] ?? 0) >= $id) {
                $dibaca++;
            }
        }

        return [
            'dibaca' => $dibaca,
            'total' => $total,
            'sudah_dibaca' => $total > 0 && $dibaca >= $total,
        ];
    }

    /**
     * @return array{0: array<int,int>, 1: array<int,array{id:int,role:int}>}
     */
    private function dataBaca(): array
    {
        if ($this->petaBacaCache !== null && $this->penerimaBacaCache !== null) {
            return [$this->petaBacaCache, $this->penerimaBacaCache];
        }

        $this->petaBacaCache = ChatBaca::query()
            ->pluck('id_pesan_terakhir', 'id_user')
            ->map(fn ($v) => (int) $v)
            ->all();

        $query = User::query();
        if (Schema::hasColumn('users', 'is_active')) {
            $query->where('is_active', 1);
        }
        $this->penerimaBacaCache = $query
            ->get(['id_user', 'id_role'])
            ->map(fn (User $u) => ['id' => (int) $u->id_user, 'role' => (int) $u->id_role])
            ->all();

        return [$this->petaBacaCache, $this->penerimaBacaCache];
    }

    /** @return array<string,mixed>|null */
    private function bentukBerkas(ChatPesan $pesan): ?array
    {
        if (! $pesan->berkas) {
            return null;
        }

        return [
            'nama' => (string) ($pesan->berkas_nama ?: basename((string) $pesan->berkas)),
            'ukuran' => (int) ($pesan->berkas_ukuran ?? 0),
            'mime' => (string) ($pesan->berkas_mime ?: ChatBerkas::mime((string) pathinfo((string) $pesan->berkas, PATHINFO_EXTENSION))),
            'url' => route('chat.berkas', ['id' => (int) $pesan->id_pesan]),
        ];
    }

    private function bisaBerkas(): bool
    {
        return Schema::hasTable('chat_pesan')
            && Schema::hasColumns('chat_pesan', [
                'berkas', 'berkas_nama', 'berkas_mime', 'berkas_ukuran', 'berkas_hash',
            ]);
    }

    private function pesanUntuk(int $id, Request $request): ChatPesan
    {
        $query = ChatPesan::query()->whereKey($id);
        $this->batasiUntukUser($query, $request->user());

        return $query->firstOrFail();
    }

    /** Admin melihat semua pesan; pengguna lain melihat broadcast, DM, role-nya, dan pesan yang ia tulis. */
    private function batasiUntukUser(Builder $query, $user): void
    {
        if (optional($user->role)->nama_role === 'Administrator') {
            return;
        }

        $me = (int) $user->id_user;
        $role = (int) $user->id_role;

        $query->where(function ($q) use ($me, $role) {
            $q->where(function ($q2) {
                $q2->whereNull('id_penerima')->whereNull('id_role_target');
            })->orWhere('id_penerima', $me)
                ->orWhere('id_role_target', $role)
                // Penulis tetap melihat pesan yang ia targetkan ke orang/role lain,
                // kalau tidak tombol Ubah/Hapus tidak pernah muncul di percakapan itu.
                ->orWhere('id_pengirim', $me);
        });
    }

    private function simpanGambar(UploadedFile $file): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $lama = @getimagesize($file->getRealPath());
        if (! $lama) {
            return null;
        }

        $tipe = (int) ($lama[2] ?? 0);
        if (! in_array($tipe, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        [$lebar, $tinggi] = [(int) $lama[0], (int) $lama[1]];
        if ($lebar < 1 || $tinggi < 1
            || $lebar > self::MAKS_DIMENSI || $tinggi > self::MAKS_DIMENSI
            || ($lebar * $tinggi) > self::MAKS_PIKSEL) {
            return null;
        }

        $mentah = @file_get_contents($file->getRealPath());
        if ($mentah === false) {
            return null;
        }

        try {
            $sumber = @imagecreatefromstring($mentah);
            if (! $sumber) {
                return null;
            }

            $biner = $this->kompresJpeg($sumber, $lebar, $tinggi);
            imagedestroy($sumber);

            if ($biner === null) {
                return null;
            }

            $path = 'chat/' . Str::random(40) . '.jpg';

            return Storage::disk('public')->put($path, $biner) ? $path : null;
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }

            return null;
        }
    }

    /**
     * Kecilkan gambar sampai ~100 KB. Quality diturunkan bertahap, lalu
     * dimensi ikut dikecilkan bila quality saja tidak cukup.
     */
    private function kompresJpeg($sumber, int $lebar, int $tinggi): ?string
    {
        $skala = min(1, self::LEBAR_SIMPAN / max($lebar, $tinggi));
        $kualitas = [82, 74, 66, 58, 50, 42];
        $terbaik = null;

        for ($putaran = 0; $putaran < 8; $putaran++) {
            $baruLebar = max(1, (int) round($lebar * $skala));
            $baruTinggi = max(1, (int) round($tinggi * $skala));

            $tujuan = @imagecreatetruecolor($baruLebar, $baruTinggi);
            if (! $tujuan) {
                return $terbaik;
            }

            // Latar putih supaya PNG transparan tidak menjadi hitam saat jadi JPEG.
            imagefilledrectangle($tujuan, 0, 0, $baruLebar, $baruTinggi, imagecolorallocate($tujuan, 255, 255, 255));
            imagecopyresampled($tujuan, $sumber, 0, 0, 0, 0, $baruLebar, $baruTinggi, $lebar, $tinggi);

            foreach ($kualitas as $q) {
                ob_start();
                $jadi = imagejpeg($tujuan, null, $q);
                $biner = ob_get_clean();

                if (! $jadi || ! is_string($biner) || strlen($biner) < 100) {
                    continue;
                }

                $terbaik = $biner;
                if (strlen($biner) <= self::MAKS_BYTE_GAMBAR) {
                    imagedestroy($tujuan);

                    return $biner;
                }
            }

            imagedestroy($tujuan);
            if ($baruLebar <= 64 || $baruTinggi <= 64) {
                break;
            }
            $skala *= 0.82;
        }

        return $terbaik;
    }
}
