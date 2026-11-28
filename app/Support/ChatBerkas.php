<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lampiran dokumen chat tim.
 *
 * Hanya format dokumen yang tidak dapat dijalankan yang diterima. Berkas
 * disimpan di disk privat dengan nama acak, lalu diunduh lewat endpoint
 * ber-otorisasi sebagai attachment. Pemeriksaan isi mencegah berkas HTML/PHP
 * yang menyamar sebagai PDF atau dokumen Office.
 */
class ChatBerkas
{
    public const MAKS_KB = 10240;

    public const DAFTAR_PUTIH = ['pdf', 'docx', 'xlsx', 'pptx', 'txt'];

    private const MIME = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt' => 'text/plain',
    ];

    private const OOXML = [
        'docx' => 'word/document.xml',
        'xlsx' => 'xl/workbook.xml',
        'pptx' => 'ppt/presentation.xml',
    ];

    /** @return string|null pesan galat, atau null bila berkas aman */
    public static function periksa(UploadedFile $file): ?string
    {
        $ekstensi = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ekstensi, self::DAFTAR_PUTIH, true)) {
            return 'Jenis berkas tidak diizinkan. Gunakan PDF, DOCX, XLSX, PPTX, atau TXT.';
        }

        if (! $file->isValid()) {
            return 'Berkas gagal diunggah. Pilih ulang berkasnya.';
        }

        $ukuran = (int) $file->getSize();
        if ($ukuran < 1 || $ukuran > self::MAKS_KB * 1024) {
            return 'Ukuran berkas harus antara 1 byte dan ' . self::MAKS_KB . ' KB.';
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            return 'Berkas tidak bisa dibaca.';
        }

        $mentah = @file_get_contents($path);
        if ($mentah === false) {
            return 'Berkas tidak bisa dibaca.';
        }

        if ($ekstensi === 'txt') {
            if (str_contains($mentah, "\0")) {
                return 'TXT tidak boleh berisi byte NUL.';
            }
            if (! mb_check_encoding($mentah, 'UTF-8')) {
                return 'TXT harus berupa teks UTF-8.';
            }

            return null;
        }

        if ($ekstensi === 'pdf') {
            if (! str_starts_with($mentah, '%PDF-')) {
                return 'Isi berkas bukan PDF yang sah.';
            }
            if (preg_match('~/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|SubmitForm|ImportData|GoToE|AA)\b~i', $mentah)) {
                return 'PDF mengandung aksi aktif atau lampiran tertanam dan tidak diizinkan.';
            }

            return null;
        }

        if (! str_starts_with($mentah, "PK\x03\x04")) {
            return 'Isi berkas bukan dokumen Office yang sah.';
        }

        return self::periksaOoxml($path, self::OOXML[$ekstensi]);
    }

    /** @return array{path:string,nama:string,mime:string,ukuran:int,hash:?string}|null */
    public static function simpan(UploadedFile $file): ?array
    {
        $ekstensi = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ekstensi, self::DAFTAR_PUTIH, true)) {
            return null;
        }

        $nama = self::namaTampil($file->getClientOriginalName(), $ekstensi);
        $namaSimpan = Str::random(40) . '.' . $ekstensi;
        $disk = Storage::disk('local');

        // Ukuran dan sidik jari dibaca sebelum berkas dipindahkan; setelah
        // putFileAs() berkas unggahan sudah tidak ada di lokasi asalnya.
        $ukuran = (int) $file->getSize();
        $sumber = $file->getRealPath();
        $hash = is_string($sumber) && $sumber !== '' ? @hash_file('sha256', $sumber) : false;

        if (! $disk->putFileAs('chat-berkas', $file, $namaSimpan)) {
            return null;
        }

        return [
            'path' => 'chat-berkas/' . $namaSimpan,
            'nama' => $nama,
            'mime' => self::MIME[$ekstensi],
            'ukuran' => $ukuran,
            'hash' => is_string($hash) ? $hash : null,
        ];
    }

    public static function mime(string $ekstensi): string
    {
        return self::MIME[strtolower($ekstensi)] ?? 'application/octet-stream';
    }

    private static function periksaOoxml(string $path, string $wajib): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return 'Pemeriksaan dokumen Office belum tersedia di server ini.';
        }

        $zip = new \ZipArchive();
        if (@$zip->open($path) !== true) {
            return 'Isi berkas bukan dokumen Office yang sah.';
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName($wajib) === false) {
                return 'Struktur dokumen Office tidak sesuai.';
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nama = (string) $zip->getNameIndex($i);
                if (preg_match('~(^|/)vbaProject\.bin$~i', $nama)) {
                    return 'Dokumen Office bermakro tidak diizinkan.';
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    private static function namaTampil(string $asli, string $ekstensi): string
    {
        $asli = basename(str_replace('\\', '/', $asli));
        $dasar = pathinfo($asli, PATHINFO_FILENAME);
        $dasar = preg_replace('/[\x00-\x1F\x7F]+/u', '', $dasar) ?? '';
        $dasar = preg_replace('/[^\pL\pN ._\-()]+/u', '_', $dasar) ?? '';
        $dasar = trim(preg_replace('/\s+/u', ' ', $dasar) ?? '', " ._-");

        if ($dasar === '') {
            $dasar = 'berkas';
        }
        if (mb_strlen($dasar) > 80) {
            $dasar = mb_substr($dasar, 0, 80);
        }

        return $dasar . '.' . $ekstensi;
    }
}
