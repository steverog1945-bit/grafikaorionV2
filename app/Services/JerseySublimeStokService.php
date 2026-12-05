<?php

namespace App\Services;

use App\Models\JerseyOrder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: pemakaian **Sublime Paper + Tinta Sublime** (atau bahan
 * `bahan_baku` apa pun yang dicatat eksplisit per order jersey) TANPA
 * mengganggu logic kain `JerseyStokService`.
 *
 * - Sumber pemakaian: tabel `jersey_sublime_usage` (`jersey_order_id`,
 *   `id_bahan`, `qty` dalam satuan stok, `qty_estimasi`, `is_aktual`,
 *   `sumber`, `catatan`). Tidak ada rasio ditebak; produksi mencatat qty.
 *   Bila tabel kosong, tidak ada perubahan stok/jurnal (test Jersey lama
 *   tetap lulus).
 * - Saat order `proses/selesai/diambil`, `JerseyStokService::potong` memanggil
 *   `potong()`. `JerseyStokService::kembalikan` memanggil `kembalikan()`.
 * - Stok `bahan_baku.stok` dikurangi; `kartu_stok OUT`; snapshot
 *   `jersey_sublime_potong_stok`. Pengembalian `kartu_stok IN` + `DELETE`.
 * - Biaya = qty * `bahan_baku.harga_rata_rata`. `AccountingService::postHppJersey`
 *   `Dr 5000 HPP / Cr 1200 Persediaan`; reversal `postHppJersey(..., -biaya)`.
 *   Tidak double-count kain (reference `order-SUBLIME`, `order-SUBLIME-KEMBALI`).
 *
 * `jersey_order_potong_stok` (kain) tidak dimodifikasi — laporan kain existing
 * tidak berubah. Laporan pengeluaran sublime memakai `kartu_stok` +
 * `jersey_sublime_potong_stok`.
 */
class JerseySublimeStokService
{
    /** @return array<int,string> peringatan */
    public static function potong(JerseyOrder $order): array
    {
        if (! self::siap()) {
            return [];
        }

        // Guard anti-dobel: kalau snapshot order ini sudah ada, jangan potong lagi.
        if (DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $order->id)->exists()) {
            return [];
        }

        $usage = DB::table('jersey_sublime_usage')
            ->where('jersey_order_id', $order->id)
            ->lockForUpdate()
            ->get();

        if ($usage->isEmpty()) {
            return [];
        }

        // Gabungkan id_bahan ganda; qty harus satuan stok; buang <=0.
        $byBahan = [];
        foreach ($usage as $u) {
            $idBahan = (int) $u->id_bahan;
            $qty = max(0.0, (float) $u->qty);
            if ($idBahan <= 0 || $qty <= 0) {
                continue;
            }
            $byBahan[$idBahan] = ($byBahan[$idBahan] ?? 0.0) + $qty;
        }
        ksort($byBahan);

        $peringatan = [];
        $totalBiaya = 0.0;
        $ref = $order->order_number . '-SUBLIME';

        foreach ($byBahan as $idBahan => $qty) {
            $bahan = DB::table('bahan_baku')->where('id_bahan', $idBahan)->lockForUpdate()->first();
            if (! $bahan) {
                $peringatan[] = "Bahan sublime #{$idBahan} tidak ditemukan; tidak dipotong.";
                continue;
            }

            $sebelum = (float) $bahan->stok;
            $sesudah = $sebelum - $qty;
            DB::table('bahan_baku')->where('id_bahan', $idBahan)->update(['stok' => $sesudah]);

            DB::table('kartu_stok')->insert([
                'id_bahan' => $idBahan,
                'tanggal' => now(),
                'tipe' => 'OUT',
                'qty' => $qty,
                'stok_sebelum' => $sebelum,
                'stok_sesudah' => $sesudah,
                'referensi' => $ref,
                'keterangan' => 'Pemakaian sublime order jersey ' . $order->order_number,
                'created_by' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $biaya = round($qty * (float) $bahan->harga_rata_rata, 2);
            DB::table('jersey_sublime_potong_stok')->insert([
                'jersey_order_id' => $order->id,
                'id_bahan' => $idBahan,
                'qty' => $qty,
                'biaya' => $biaya,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $totalBiaya += $biaya;

            if ($biaya <= 0) {
                $peringatan[] = "Bahan {$bahan->nama_bahan} belum punya harga rata-rata; HPP sublime Rp 0.";
            }
            if ($sesudah < 0) {
                $peringatan[] = "Stok {$bahan->nama_bahan} menjadi minus (" . angka($sesudah, 2) . " {$bahan->satuan_stok}); segera restock.";
            }
        }

        if ($totalBiaya > 0) {
            AccountingService::postHppJersey($ref, $totalBiaya);
        }

        return $peringatan;
    }

    public static function kembalikan(JerseyOrder $order): void
    {
        if (! self::siap()) {
            return;
        }

        // Lock order dulu (sama seperti kain); anti double-return.
        DB::table('jersey_orders')->where('id', $order->id)->lockForUpdate()->first();

        $rows = DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $order->id)->lockForUpdate()->get();
        if ($rows->isEmpty()) {
            return;
        }

        $totalBiaya = 0.0;
        $refKembali = $order->order_number . '-SUBLIME-KEMBALI';

        foreach ($rows as $r) {
            $bahan = DB::table('bahan_baku')->where('id_bahan', $r->id_bahan)->lockForUpdate()->first();
            if (! $bahan) {
                continue;
            }
            $sebelum = (float) $bahan->stok;
            $sesudah = $sebelum + (float) $r->qty;
            DB::table('bahan_baku')->where('id_bahan', $r->id_bahan)->update(['stok' => $sesudah]);
            DB::table('kartu_stok')->insert([
                'id_bahan' => $r->id_bahan,
                'tanggal' => now(),
                'tipe' => 'IN',
                'qty' => $r->qty,
                'stok_sebelum' => $sebelum,
                'stok_sesudah' => $sesudah,
                'referensi' => $refKembali,
                'keterangan' => 'Pengembalian sublime order jersey ' . $order->order_number,
                'created_by' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $totalBiaya += (float) $r->biaya;
        }

        if ($totalBiaya > 0) {
            AccountingService::postHppJersey($refKembali, -1 * $totalBiaya);
        }

        DB::table('jersey_sublime_potong_stok')->where('jersey_order_id', $order->id)->delete();
    }

    /** Catat pemakaian sublime produksi-aktual per order (additive). */
    public static function catatUsage(int $idOrder, int $idBahan, float $qty, ?float $qtyEstimasi = null, bool $isAktual = true, ?string $sumber = 'produksi', ?string $catatan = null, ?int $idUser = null): int
    {
        return DB::table('jersey_sublime_usage')->insertGetId([
            'jersey_order_id' => $idOrder,
            'id_bahan' => $idBahan,
            'qty' => max(0.0, $qty),
            'qty_estimasi' => $qtyEstimasi,
            'is_aktual' => $isAktual,
            'sumber' => $sumber,
            'catatan' => $catatan,
            'id_user' => $idUser ?? Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function siap(): bool
    {
        return Schema::hasTable('jersey_sublime_usage')
            && Schema::hasTable('jersey_sublime_potong_stok')
            && Schema::hasTable('kartu_stok');
    }
}
