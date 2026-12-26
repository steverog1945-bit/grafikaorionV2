<?php

namespace App\Http\Controllers;

use App\Models\Konsumen;
use App\Models\StickyNote;
use App\Models\User;
use App\Support\Izin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Sticky note / pengingat konsumen untuk panel kanan.
 *
 * Catatan bersifat pribadi: setiap kueri selalu dibatasi id_user pemilik,
 * jadi pengguna lain tidak bisa membaca, mengubah, atau menghapus note yang
 * bukan miliknya walau tahu id_note-nya.
 *
 * Catatan tersimpan di server, sehingga tetap ada setelah browser ditutup.
 * Pengingat yang sudah lewat waktu ditandai "terlambat" dan ditampilkan lagi
 * saat pengguna membuka aplikasi berikutnya.
 */
class StickyNoteController extends Controller
{
    private const WARNA = ['kuning', 'hijau', 'biru', 'merah', 'ungu'];

    /**
     * Menu yang berhak memakai pencarian konsumen/nota dari panel catatan.
     * Disamakan dengan rules menu_access: konsumen (7), Input Order (3, 41),
     * Kasir (16), dan Riwayat Nota (61). Tanpa salah satu hak lihat menu ini,
     * endpoint pencarian ditolak dan data PII pada catatan tidak diserialisasi.
     */
    private const MENU_CARI_KONSUMEN = [7, 3, 41, 16];
    private const MENU_CARI_PESANAN = [3, 41, 61, 16];

    public function index(Request $request): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap();
        }

        $catatan = StickyNote::with(['konsumen', 'transaksi'])
            ->where('id_user', (int) $request->user()->id_user)
            ->orderByDesc('is_sticky')
            ->orderBy('selesai')
            ->orderByRaw('CASE WHEN ingatkan_pada IS NULL THEN 1 ELSE 0 END')
            ->orderBy('ingatkan_pada')
            ->orderByDesc('id_note')
            ->limit(100)
            ->get()
            ->map(fn (StickyNote $n) => $this->bentuk($n));

        return response()->json([
            'catatan' => $catatan,
            'sekarang' => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap();
        }

        $data = $this->validasi($request);
        $this->pastikanBolehMenautkan($request, $data);

        $note = StickyNote::create([
            'id_user' => (int) $request->user()->id_user,
            'id_konsumen' => $data['id_konsumen'] ?? null,
            'id_transaksi' => $data['id_transaksi'] ?? null,
            'judul' => $this->bersihkan((string) $data['judul']),
            'isi' => isset($data['isi']) ? $this->bersihkan((string) $data['isi']) : null,
            'warna' => $data['warna'] ?? 'kuning',
            'ingatkan_pada' => $data['ingatkan_pada'] ?? null,
            'selesai' => (bool) ($data['selesai'] ?? false),
            'is_sticky' => (bool) ($data['is_sticky'] ?? false),
        ]);

        $note->load('konsumen');

        return response()->json(['catatan' => $this->bentuk($note)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap();
        }

        $note = StickyNote::where('id_user', (int) $request->user()->id_user)->findOrFail($id);
        $data = $this->validasi($request, true);
        $this->pastikanBolehMenautkan($request, $data, $note);

        $note->fill([
            'id_konsumen' => array_key_exists('id_konsumen', $data) ? $data['id_konsumen'] : $note->id_konsumen,
            'id_transaksi' => array_key_exists('id_transaksi', $data) ? $data['id_transaksi'] : $note->id_transaksi,
            'judul' => array_key_exists('judul', $data) ? $this->bersihkan((string) $data['judul']) : $note->judul,
            'isi' => array_key_exists('isi', $data)
                ? ($data['isi'] === null ? null : $this->bersihkan((string) $data['isi']))
                : $note->isi,
            'warna' => $data['warna'] ?? $note->warna,
            'ingatkan_pada' => array_key_exists('ingatkan_pada', $data) ? $data['ingatkan_pada'] : $note->ingatkan_pada,
            'selesai' => array_key_exists('selesai', $data) ? (bool) $data['selesai'] : $note->selesai,
            'is_sticky' => array_key_exists('is_sticky', $data) ? (bool) $data['is_sticky'] : $note->is_sticky,
        ]);
        $note->save();
        $note->load('konsumen');

        return response()->json(['catatan' => $this->bentuk($note)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $this->siap()) {
            return $this->belumSiap();
        }

        $note = StickyNote::where('id_user', (int) $request->user()->id_user)->findOrFail($id);
        $note->delete();

        return response()->json(['dihapus' => $id]);
    }

    public function cariKonsumen(Request $request): JsonResponse
    {
        if (! $this->bolehCariKonsumen($request->user())) {
            abort(403, 'Anda tidak memiliki izin melihat data konsumen.');
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['hasil' => []]);
        }

        try {
            $hasil = Konsumen::query()
                ->where(function ($sub) use ($q) {
                    $sub->where('nama_konsumen', 'like', '%' . $q . '%')
                        ->orWhere('telepon', 'like', '%' . $q . '%');
                })
                ->orderBy('nama_konsumen')
                ->limit(8)
                ->get(['id_konsumen', 'nama_konsumen', 'telepon'])
                ->map(fn (Konsumen $k) => [
                    'id' => (int) $k->id_konsumen,
                    'nama' => $k->nama_konsumen,
                    'telepon' => $k->telepon,
                    'label' => trim($k->nama_konsumen . ' — ' . ($k->telepon ?? '')),
                    'wa' => $this->tautanWa($k->telepon),
                ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Pencarian konsumen sedang tidak tersedia.'], 503);
        }

        return response()->json(['hasil' => $hasil]);
    }

    public function cariPesanan(Request $request): JsonResponse
    {
        if (! $this->bolehCariPesanan($request->user())) {
            abort(403, 'Anda tidak memiliki izin melihat data pesanan.');
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['hasil' => []]);
        }

        try {
            // DB facade WAJIB di-import. Referensi erpV3 memakai DB::table tanpa
            // use-Import, sehingga endpoint ini fatal di namespace Controller.
            $hasil = DB::table('transaksi as t')
                ->leftJoin('konsumen as k', 'k.id_konsumen', '=', 't.id_konsumen')
                ->where('t.nomor_nota', 'like', '%' . $q . '%')
                ->orderByDesc('t.id_transaksi')
                ->limit(8)
                ->get(['t.id_transaksi', 't.nomor_nota', 't.status_nota', 'k.id_konsumen', 'k.nama_konsumen', 'k.telepon']);
            // Nama & telepon konsumen hanya diserahkan bila user berhak
            // melihat modul konsumen (menu 7 & set).
            $bolehKonsumen = $this->bolehCariKonsumen($request->user());
            $hasil = $hasil->map(fn ($r) => [
                'id' => (int) $r->id_transaksi,
                'nota' => $r->nomor_nota,
                'status' => $r->status_nota,
                'id_konsumen' => $r->id_konsumen ? (int) $r->id_konsumen : null,
                'konsumen' => $bolehKonsumen ? $r->nama_konsumen : null,
                'telepon' => $bolehKonsumen ? $r->telepon : null,
                'label' => trim($r->nomor_nota . ' — ' . ($bolehKonsumen ? ($r->nama_konsumen ?? '') : '')),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Pencarian nota sedang tidak tersedia.'], 503);
        }

        return response()->json(['hasil' => $hasil]);
    }

    /** Instalasi yang belum bermigrasi harus balas 503 yang jelas, bukan 500. */
    private function siap(): bool
    {
        return Schema::hasTable('sticky_note')
            && Schema::hasColumn('sticky_note', 'id_user')
            && Schema::hasColumn('sticky_note', 'id_konsumen')
            && Schema::hasColumn('sticky_note', 'id_transaksi')
            && Schema::hasColumn('sticky_note', 'judul')
            && Schema::hasColumn('sticky_note', 'isi')
            && Schema::hasColumn('sticky_note', 'warna')
            && Schema::hasColumn('sticky_note', 'ingatkan_pada')
            && Schema::hasColumn('sticky_note', 'selesai')
            && Schema::hasColumn('sticky_note', 'is_sticky');
    }

    private function belumSiap(): JsonResponse
    {
        return response()->json([
            'message' => 'Fitur catatan belum aktif pada instalasi ini. Hubungi administrator untuk menjalankan migrasi di lingkungan isolasi.',
        ], 503);
    }

    /** @return array<string,mixed> */
    private function validasi(Request $request, bool $sebagian = false): array
    {
        $wajib = $sebagian ? 'sometimes' : 'required';

        return $request->validate([
            'judul' => [$wajib, 'string', 'max:120'],
            'isi' => ['nullable', 'string', 'max:5000'],
            'warna' => ['nullable', 'string', Rule::in(self::WARNA)],
            'id_konsumen' => ['nullable', 'integer', 'exists:konsumen,id_konsumen'],
            'id_transaksi' => ['nullable', 'integer', 'exists:transaksi,id_transaksi'],
            'ingatkan_pada' => ['nullable', 'date'],
            'selesai' => ['nullable', 'boolean'],
            'is_sticky' => ['nullable', 'boolean'],
        ]);
    }

    /** Buang karakter kendali tak terlihat; newline/tab tetap dipertahankan. */
    private function bersihkan(string $teks): string
    {
        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $teks));
    }

    /** @return array<string,mixed> */
    private function bentuk(StickyNote $note): array
    {
        $user = auth()->user();
        $bolehKonsumen = $this->bolehCariKonsumen($user);
        $bolehPesanan = $this->bolehCariPesanan($user);

        $konsumen = $note->konsumen;
        $terlambat = ! $note->selesai
            && $note->ingatkan_pada !== null
            && $note->ingatkan_pada->isPast();

        $nomorWa = $konsumen && $bolehKonsumen ? $this->nomorWa($konsumen->telepon) : null;
        $pesanSelesai = 'Halo ' . ($konsumen?->nama_konsumen ?? '')
            . ', pekerjaan "' . $note->judul . '" sudah selesai. Silakan diambil. Terima kasih.';

        return [
            'id' => (int) $note->id_note,
            'judul' => $note->judul,
            'isi' => $note->isi,
            'warna' => $note->warna,
            'selesai' => (bool) $note->selesai,
            'sticky' => (bool) $note->is_sticky,
            'ingatkan_pada' => optional($note->ingatkan_pada)->toIso8601String(),
            'terlambat' => $terlambat,
            'id_konsumen' => $bolehKonsumen && $note->id_konsumen ? (int) $note->id_konsumen : null,
            'id_transaksi' => $bolehPesanan && $note->id_transaksi ? (int) $note->id_transaksi : null,
            'nota' => $bolehPesanan ? $note->transaksi?->nomor_nota : null,
            'konsumen' => $bolehKonsumen ? $konsumen?->nama_konsumen : null,
            'telepon' => $bolehKonsumen ? $konsumen?->telepon : null,
            'wa' => $nomorWa ? 'https://wa.me/' . $nomorWa : null,
            'wa_selesai' => $nomorWa
                ? 'https://wa.me/' . $nomorWa . '?text=' . rawurlencode($pesanSelesai)
                : null,
            'dibuat' => optional($note->created_at)->toIso8601String(),
        ];
    }

    private function bolehCariKonsumen(?User $user): bool
    {
        return Izin::boleh($user, self::MENU_CARI_KONSUMEN, 'view');
    }

    private function bolehCariPesanan(?User $user): bool
    {
        return Izin::boleh($user, self::MENU_CARI_PESANAN, 'view');
    }

    /**
     * Menautkan catatan ke konsumen/nota hanya boleh bila pengguna berhak
     * melihat modul terkait. Update tanpa perubahan tautan (mis. hanya
     * menandai selesai) tidak terpengaruh.
     *
     * @param array<string,mixed> $data
     */
    private function pastikanBolehMenautkan(Request $request, array $data, ?StickyNote $note = null): void
    {
        $user = $request->user();
        $idKonsumen = array_key_exists('id_konsumen', $data) ? $data['id_konsumen'] : null;
        if ($idKonsumen !== null && ! $this->bolehCariKonsumen($user)
            && ($note === null || (int) $idKonsumen !== (int) $note->id_konsumen)) {
            abort(403, 'Anda tidak memiliki izin menautkan catatan ke data konsumen.');
        }

        $idTransaksi = array_key_exists('id_transaksi', $data) ? $data['id_transaksi'] : null;
        if ($idTransaksi !== null && ! $this->bolehCariPesanan($user)
            && ($note === null || (int) $idTransaksi !== (int) $note->id_transaksi)) {
            abort(403, 'Anda tidak memiliki izin menautkan catatan ke data pesanan.');
        }
    }

    /** Nomor Indonesia ternormalisasi untuk wa.me, atau null bila tidak valid. */
    private function nomorWa(?string $telepon): ?string
    {
        $angka = preg_replace('/\D+/', '', (string) $telepon);
        if ($angka === '') {
            return null;
        }

        if (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        }

        return str_starts_with($angka, '62') ? $angka : null;
    }

    private function tautanWa(?string $telepon): ?string
    {
        $angka = $this->nomorWa($telepon);

        return $angka ? 'https://wa.me/' . $angka : null;
    }
}
