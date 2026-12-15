<?php

namespace App\Support;

/**
 * Deteksi "tabel Monitoring Cetak belum ada di database ini".
 *
 * Tiga tabel monitoring_* dibuat oleh migration, tapi halaman ini bisa saja
 * dibuka sebelum migration dijalankan di environment itu - di sana halaman
 * menampilkan instruksi, bukan error 500.
 */
class MonitoringCetakSchemaCheck
{
    private const TABLES = ['monitoring_mesins', 'monitoring_agents', 'monitoring_events'];

    /** Apakah exception ini "table doesn't exist" untuk tabel monitoring kita? */
    public static function isMissingMonitoringTable(\Throwable $e): bool
    {
        // Klasifikasi dari kode error driver MySQL (1146 = table doesn't
        // exist, 42S02 = SQLSTATE undefined table bentukan PDOException di
        // dalam QueryException), BUKAN sekadar nama tabel muncul di pesan:
        // pesan error lain yang kebetulan menyebut monitoring_* (mis. kolom
        // hilang) tidak boleh salah diklasifikasi sebagai "belum migrasi"
        // dan menyembunyikan kerusakan schema sebenarnya.
        $rantai = $e;
        $kodeDriver = null;
        $pesan = '';
        while ($rantai) {
            if ($rantai instanceof \PDOException && $rantai->getCode() !== '' && $rantai->getCode() !== '0') {
                $kodeDriver = (string) $rantai->getCode();
            }
            if ($rantai instanceof \Illuminate\Database\QueryException) {
                $kodeDriver ??= (string) $rantai->getCode();
            }
            $pesan .= ' ' . strtolower($rantai->getMessage());
            $rantai = $rantai->getPrevious();
        }

        $pesan = strtolower($pesan);
        $kode = strtolower((string) ($kodeDriver ?? ''));
        $indikasiHilang = str_contains($kode, '1146')
            || $kode === '42s02'
            || str_contains($pesan, 'doesn\'t exist')
            || str_contains($pesan, 'does not exist')
            || str_contains($pesan, 'undefined table');

        if (! $indikasiHilang) {
            return false;
        }

        foreach (self::TABLES as $table) {
            if (str_contains($pesan, $table)) {
                return true;
            }
        }

        return false;
    }
}
