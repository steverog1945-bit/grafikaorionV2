<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class AppSetting extends Model
{
    use Auditable;
    protected $table = 'app_settings';

    protected $fillable = [
        'nama_aplikasi',
        'alamat',
        'telepon',
        'fax',
        'email',
        'website',
        'url_akses',
        'logo_path',
        'logo_ukuran',
        'logo_gaya',
        'logo_ringkas',
        'logo_ikon_path',
        'libur_kas_minggu',
        'batasi_jam_kerja',
        'approval_edit_nota',
        'format_nota',
        'font_size_nota',
        'nomor_nota_prefix',
        'nota_footer_text',
        'qris_path',
        'pembulatan_nota',
        'format_salin_tagihan',
        'tarif_listrik_per_kwh',
    ];

    protected $casts = [
        'libur_kas_minggu' => 'boolean',
        'approval_edit_nota' => 'boolean',
    ];

    /**
     * Selalu tepat 1 baris - dibuat otomatis kalau migrasinya belum sempat
     * jalan/baris sudah terhapus, supaya halaman lain (header, print) tidak
     * pernah pecah gara-gara baris pengaturan hilang.
     *
     * TAHAN BENTURAN MIGRASI: bila DB runtime belum dimigrasi
     * (kolom qris_path belum ada - mis. setelah deploy tapi sebelum owner
     * menjalankan `php artisan migrate --force`), query gagal 1054 dan
     * SEMUA halaman yang memakai AppSetting ikut 500. Karena itu retry
     * dengan daftar kolom eksplisit tanpa qris_path. qris_path terbaca null;
     * qrisUrl() jatuh ke berkas lama; upload diblokir dengan peringatan.
     */
    public static function current(): self
    {
        return Cache::rememberForever('app_settings_current', function () {
            $kolom = [
                'id', 'nama_aplikasi', 'alamat', 'telepon', 'fax', 'email', 'website', 'url_akses',
                'logo_path', 'logo_ukuran', 'logo_gaya', 'logo_ringkas', 'logo_ikon_path',
                'libur_kas_minggu', 'batasi_jam_kerja', 'approval_edit_nota',
                'format_nota', 'nomor_nota_prefix', 'nota_footer_text', 'pembulatan_nota',
                'created_at', 'updated_at',
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
                $kolom[] = 'tarif_listrik_per_kwh';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('app_settings', 'qris_path')) {
                $kolom[] = 'qris_path';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('app_settings', 'font_size_nota')) {
                $kolom[] = 'font_size_nota';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('app_settings', 'format_salin_tagihan')) {
                $kolom[] = 'format_salin_tagihan';
            }

            return self::query()->select($kolom)->first() ?? self::create(['nama_aplikasi' => 'PRINT-ERP']);
        });
    }

    public static function clearCache(): void
    {
        Cache::forget('app_settings_current');
    }

    /**
     * Pembulatan MURNI untuk tampilan nota cetak (lihat catatan migrasi
     * 2026_09_18_120000) - tidak pernah dipakai untuk menghitung
     * total_bayar/pembayaran_riwayat/jurnal_umum, hanya untuk baris
     * "Pembulatan"/"Total Tagihan" & basis Krg. Bayar/Kembali di
     * kasir.print_nota. 'tidak' (atau nilai bukan angka apa pun) berarti
     * tidak ada pembulatan sama sekali - nominal dikembalikan apa adanya.
     */
    public static function bulatkan(float $nominal, ?string $kelipatanOverride = null): float
    {
        $kelipatan = (int) ($kelipatanOverride ?? self::current()->pembulatan_nota ?? 0);

        if ($kelipatan <= 0) {
            return $nominal;
        }

        return round($nominal / $kelipatan) * $kelipatan;
    }

    /** Alamat dasar aplikasi untuk QR yang dipindai dari HP (pengaturan url_akses, atau alamat saat ini). */
    public static function urlAkses(): string
    {
        return rtrim(static::current()->url_akses ?: url('/'), '/');
    }

    /**
     * URL gambar QRIS yang tampil di form pembayaran kasir:
     *  1. qris_path di pengaturan (upload lewat Pengaturan Aplikasi) - prioritas,
     *  2. fallback berkas lama storage/app/public/qris-bri.png (kompatibilitas),
     *  3. null = belum terpasang (form menampilkan placeholder + peringatan).
     */
    public static function qrisUrl(): ?string
    {
        $setting = static::current();
        if ($setting->qris_path && Storage::disk('public')->exists($setting->qris_path)) {
            return asset('storage/' . $setting->qris_path);
        }

        return file_exists(public_path('storage/qris-bri.png'))
            ? asset('storage/qris-bri.png')
            : null;
    }

    /**
     * Format bawaan teks "Salin Tagihan" (Riwayat Penjualan). Dipakai bila
     * Administrator belum mengisi format sendiri di Pengaturan Aplikasi.
     *
     * Placeholder yang dikenal (diganti di sisi browser, lihat
     * penjualan/riwayat.blade.php): {nota} {tanggal} {konsumen} {total}
     * {terbayar} {sisa} {status} {rekening}. Baris yang memuat placeholder
     * bernilai kosong otomatis dihilangkan (mis. baris DP pada nota yang
     * belum dibayar sama sekali).
     */
    public const FORMAT_SALIN_TAGIHAN_DEFAULT = "*TAGIHAN PEMBAYARAN - ORION GRAFIKA*\n"
        . "No. Nota : {nota}\n"
        . "Tanggal  : {tanggal}\n"
        . "Konsumen : {konsumen}\n"
        . "Total    : {total}\n"
        . "Sudah dibayar: {terbayar}\n"
        . "Sisa tagihan : {sisa}\n"
        . "{status}\n"
        . "\n"
        . "Transfer ke:\n"
        . "{rekening}";

    /** Format salin tagihan aktif: isian Administrator, atau format bawaan bila kosong. */
    public static function formatSalinTagihan(): string
    {
        $teks = trim((string) (static::current()->format_salin_tagihan ?? ''));

        return $teks !== '' ? $teks : self::FORMAT_SALIN_TAGIHAN_DEFAULT;
    }
}
