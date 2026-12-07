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
    public static function catatUsage(
        int $idOrder,
        int $idBahan,
        float $qty,
        ?float $qtyEstimasi = null,
        bool $isAktual = true,
        ?string $sumber = 'produksi',
        ?string $catatan = null,
        ?int $idUser = null,
        ?float $panjangM = null,
        ?float $lebarM = null,
        ?float $luasM2 = null,
        ?float $luasEstimasiM2 = null
    ): int {
        $baris = [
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
        ];

        // Kolom dimensi baru; instalasi yang belum menjalankan migration
        // tetap bisa mencatat qty seperti sebelumnya.
        if (Schema::hasColumn('jersey_sublime_usage', 'luas_m2')) {
            $baris += [
                'panjang_m' => $panjangM,
                'lebar_m' => $lebarM,
                'luas_m2' => $luasM2,
                'luas_estimasi_m2' => $luasEstimasiM2,
            ];
        }

        $id = DB::table('jersey_sublime_usage')->insertGetId($baris);

        // Bila order sudah telanjur memotong stok (mis. produksi baru
        // mencatat susulan), baris baru langsung ikut dipotong. Tanpa ini
        // pemakaian susulan tidak pernah mengurangi stok.
        self::sesuaikanPotongan($idOrder, $idBahan, max(0.0, $qty), $id, $idUser);

        return $id;
    }

    /**
     * Perbaiki satu baris pemakaian. Bila order sudah memotong stok
     * (`jersey_sublime_potong_stok` ada), selisih qty langsung disesuaikan:
     * tambah potong bila qty naik, kembalikan stok bila qty turun, dan
     * jurnal HPP hanya atas selisihnya. Bahan tidak boleh diganti di sini -
     * koreksi salah bahan dilakukan dengan hapus lalu catat ulang.
     */
    public static function perbaruiUsage(
        int $idUsage,
        float $qty,
        ?float $qtyEstimasi = null,
        ?string $catatan = null,
        ?int $idUser = null,
        ?float $panjangM = null,
        ?float $lebarM = null,
        ?float $luasM2 = null,
        ?float $luasEstimasiM2 = null
    ): void {
        if (! self::siap()) {
            throw new \RuntimeException('Tabel pemakaian sublime belum tersedia.');
        }

        $usage = DB::table('jersey_sublime_usage')->where('id', $idUsage)->lockForUpdate()->first();
        if (! $usage) {
            throw new \RuntimeException('Baris pemakaian sublime tidak ditemukan.');
        }

        $qtyBaru = max(0.0, $qty);
        $qtyLama = (float) $usage->qty;
        $delta = round($qtyBaru - $qtyLama, 4);

        $perubahan = [
            'qty' => $qtyBaru,
            'qty_estimasi' => $qtyEstimasi,
            'catatan' => $catatan,
            'id_user' => $idUser ?? Auth::id(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('jersey_sublime_usage', 'luas_m2')) {
            $perubahan += [
                'panjang_m' => $panjangM,
                'lebar_m' => $lebarM,
                'luas_m2' => $luasM2,
                'luas_estimasi_m2' => $luasEstimasiM2,
            ];
        }
        DB::table('jersey_sublime_usage')->where('id', $idUsage)->update($perubahan);

        self::sesuaikanPotongan((int) $usage->jersey_order_id, (int) $usage->id_bahan, $delta, $idUsage, $idUser);
    }

    /**
     * Sesuaikan stok/kartu_stok/snapshot/HPP atas SELISIH qty. Positif =
     * potong tambahan, negatif = kembalikan stok. Tidak melakukan apa pun
     * bila order belum punya snapshot potong.
     */
    private static function sesuaikanPotongan(int $idOrder, int $idBahan, float $delta, int $idUsage, ?int $idUser): void
    {
        if (abs($delta) < 0.00005) {
            return;
        }

        $snapshot = DB::table('jersey_sublime_potong_stok')
            ->where('jersey_order_id', $idOrder)
            ->where('id_bahan', $idBahan)
            ->lockForUpdate()
            ->first();

        if (! $snapshot) {
            return; // Belum dipotong: qty baru dipakai saat status produksi.
        }

        $bahan = DB::table('bahan_baku')->where('id_bahan', $idBahan)->lockForUpdate()->first();
        if (! $bahan) {
            return;
        }

        $sebelum = (float) $bahan->stok;
        $sesudah = $sebelum - $delta;
        DB::table('bahan_baku')->where('id_bahan', $idBahan)->update(['stok' => $sesudah]);

        $biayaDelta = round($delta * (float) $bahan->harga_rata_rata, 2);
        $referensi = 'SUBLIME-EDIT-' . $idUsage . '-' . now()->format('YmdHis');

        DB::table('kartu_stok')->insert([
            'id_bahan' => $idBahan,
            'tanggal' => now(),
            'tipe' => $delta > 0 ? 'OUT' : 'IN',
            'qty' => abs($delta),
            'stok_sebelum' => $sebelum,
            'stok_sesudah' => $sesudah,
            'referensi' => $referensi,
            'keterangan' => 'Koreksi pemakaian sublime baris #' . $idUsage,
            'created_by' => $idUser ?? Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('jersey_sublime_potong_stok')->where('id', $snapshot->id)->update([
            'qty' => DB::raw('qty + ' . $delta),
            'biaya' => DB::raw('biaya + ' . $biayaDelta),
            'updated_at' => now(),
        ]);

        if ($biayaDelta != 0.0) {
            AccountingService::postHppJersey($referensi, $biayaDelta);
        }
    }

    private static function siap(): bool
    {
        return Schema::hasTable('jersey_sublime_usage')
            && Schema::hasTable('jersey_sublime_potong_stok')
            && Schema::hasTable('kartu_stok');
    }
}
