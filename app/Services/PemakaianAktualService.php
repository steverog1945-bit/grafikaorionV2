<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Enums\StatusSpk;

/**
 * Koreksi estimasi BOM -> pemakaian bahan AKTUAL oleh produksi.
 *
 * Masalah yang diselesaikan: desain memilih satu produk untuk semua item
 * (mis. FLS280 1.1m) sedangkan tim produksi memilih bahan/kertas aktual
 * hanya setelah melihat file & mesin. Snapshot estimasi memotong stok, sehingga
 * satu bahan bisa minus sementara bahan lain berlebih, dan bahan bersama
 * (lem china, solvent pembersih Flora) tidak terpotong & tidak terlacak.
 *
 * Mekanisme:
 * 1. Saat order dibuat, estimasi tetap memotong stok awal + simpan snapshot
 *    `qty_estimasi` (tidak diubah).
 * 2. Tim produksi, setelah tahu bahan & ukuran aktual, menandai PEMAKAIAN
 *    AKTUAL per order-item. Layanan ini menghitung SELISIH (aktual - estimasi)
 *    per bahan, mengembalikan kelebihan estimasi ke stok (tipe IN) atau
 *    memotong tambahan (tipe OUT), dan menulis `kartu_stok` yang bisa dilacak.
 * 3. `transaksi_detail_bahan_pakai.qty_pakai` menjadi qty AKTUAL; `qty_estimasi`
 *    tetap menyimpan estimasi awal; `is_aktual=1`. Pembatalan SPK/nota yang
 *    memakai `StokReversalService` otomatis mengembalikan qty aktual.
 * 4. `hpp_snapshot` hanya disesuaikan bila pemanggil meminta mode akuntansi
 *    ($sesuaikanHpp = true). DEFAULT aman: snapshot qty berubah, tetapi
 *    `hpp_snapshot` & jurnal tidak disentuh; selisih nilai ditutup lewat
 *    Stock Opname (5230/1200) yang sudah punya alur approval + jurnal.
 * 5. `pemakaianBersama()` untuk bahan bersama yang TIDAK ada di BOM order
 *    (lem china, solvent pembersih): catat pemakaian + potong stok + kartu stok.
 */
class PemakaianAktualService
{
    /**
     * Koreksi satu order-item.
     *
     * @param  bool  $sesuaikanHpp  Mode akuntansi opsional. Default false =
     *         MODE AMAN: hanya stok + kartu_stok + snapshot qty yang diubah;
     *         `hpp_snapshot` dan jurnal TIDAK disentuh. Selisih nilai bahan
     *         nanti ditutup lewat Stock Opname (jurnal 5230/1200 yang sudah
     *         ada), sehingga tidak ada jurnal ganda atau jurnal yang tidak
     *         ikut terbalik saat order dibatalkan. Set true hanya bila alur
     *         pembalikan jurnal koreksi juga sudah disiapkan.
     */
    public static function simpan(int $idDetail, array $baris, ?string $catatan = null, ?int $idUser = null, bool $sesuaikanHpp = false): array
    {
        if (! Schema::hasTable('transaksi_detail_bahan_pakai')) {
            throw new \RuntimeException('Tabel transaksi_detail_bahan_pakai tidak ada.');
        }
        if (! Schema::hasColumn('transaksi_detail_bahan_pakai', 'is_aktual')) {
            throw new \RuntimeException('Migration bahan aktual produksi belum dijalankan.');
        }

        $idUser ??= Auth::id();

        return DB::transaction(function () use ($idDetail, $baris, $catatan, $idUser, $sesuaikanHpp) {
            $detail = DB::table('transaksi_detail')->where('id_detail', $idDetail)->lockForUpdate()->first();
            if (! $detail) {
                throw new \RuntimeException('Item SPK tidak ditemukan.');
            }
            if (in_array((string) ($detail->status_spk ?? ''), [StatusSpk::Batal->value], true)) {
                throw new \RuntimeException('Item SPK sudah dibatalkan.');
            }

            $nota = DB::table('transaksi')->where('id_transaksi', $detail->id_transaksi)->value('nomor_nota');
            $referensi = 'AKTUAL-' . ($nota ?: ('SPK-' . $idDetail));

            $snapshot = DB::table('transaksi_detail_bahan_pakai')
                ->where('id_detail', $idDetail)->lockForUpdate()->orderBy('id_bahan')->get();
            $lama = [];
            $estimasiAwal = [];
            $existingByBahan = [];
            foreach ($snapshot as $s) {
                $idB = (int) $s->id_bahan;
                // Bisa ada >1 baris untuk bahan sama (BOM + finishing); JUMLAHKAN.
                $lama[$idB] = ($lama[$idB] ?? 0.0) + (float) $s->qty_pakai;
                $estimasiAwal[$idB] = ($estimasiAwal[$idB] ?? 0.0) + (float) ($s->qty_estimasi ?? $s->qty_pakai);
                if (! isset($existingByBahan[$idB])) {
                    $existingByBahan[$idB] = $s;
                }
            }

            // Normalisasi baris aktual: gabungkan id_bahan ganda, tolak negatif.
            $baru = [];
            foreach ($baris as $b) {
                $idBahan = (int) ($b['id_bahan'] ?? 0);
                if ($idBahan <= 0) {
                    continue;
                }
                $qty = max(0.0, (float) ($b['qty'] ?? $b['qty_aktual'] ?? 0));
                // Tolak nilai non-finite (mis. string "1e999" -> INF) yang lolos
                // numeric tetapi akan merusak kolom decimal.
                if (! is_finite($qty)) {
                    throw new \RuntimeException('Qty pemakaian aktual tidak valid (terlalu besar).');
                }
                $baru[$idBahan] = ($baru[$idBahan] ?? 0.0) + $qty;
            }

            $ids = array_values(array_unique(array_merge(array_keys($lama), array_keys($baru))));
            sort($ids);

            $ringkasan = [];
            $hppDelta = 0.0;

            foreach ($ids as $idBahan) {
                $old = $lama[$idBahan] ?? 0.0;
                $new = $baru[$idBahan] ?? 0.0;
                $delta = $new - $old;
                $existing = $existingByBahan[$idBahan] ?? null;

                $bahan = DB::table('bahan_baku')->where('id_bahan', $idBahan)->lockForUpdate()->first();
                $nama = $bahan->nama_bahan ?? ('Bahan #' . $idBahan);
                $satuan = $bahan->satuan_stok ?? '';
                $harga = (float) ($bahan->harga_rata_rata ?? 0);

                if (abs($delta) > 0.00005) {
                    if (! $bahan) {
                        throw new \RuntimeException("Bahan #{$idBahan} tidak ditemukan.");
                    }

                    $stokSebelum = (float) ($bahan->stok ?? 0);
                    // stok = sebelum - delta: delta positif = pakai lebih (OUT), negatif = kembalikan (IN).
                    $stokSesudah = $stokSebelum - $delta;

                    // Penjaga stok negatif: koreksi pemakaian tidak boleh
                    // membuat stok di bawah nol secara diam-diam. Stok yang
                    // kurang dicatat lewat stok masuk/opname terlebih dahulu
                    // (pengecualian $bolehMinus di StokKeluarService tidak
                    // dipakai jalur koreksi ini).
                    if ($stokSesudah < -0.00005) {
                        throw new \RuntimeException('Stok ' . $nama . ' tidak cukup untuk koreksi pemakaian (tersisa ' . angka($stokSebelum, 2) . ', koreksi menambah pemakaian ' . angka($delta, 2) . ' ' . $satuan . '). Catat stok masuk/opname terlebih dahulu.');
                    }

                    DB::table('bahan_baku')->where('id_bahan', $idBahan)->update(['stok' => $stokSesudah]);

                    $tipe = $delta > 0 ? 'OUT' : 'IN';
                    DB::table('kartu_stok')->insert([
                        'id_bahan' => $idBahan,
                        'tanggal' => now(),
                        'tipe' => $tipe,
                        'qty' => abs($delta),
                        'stok_sebelum' => $stokSebelum,
                        'stok_sesudah' => $stokSesudah,
                        'referensi' => $referensi,
                        'keterangan' => trim('Pemakaian aktual produksi' . ($catatan ? ': ' . $catatan : '')
                            . ' (estimasi ' . angka($old, 4) . ' -> aktual ' . angka($new, 4) . ' ' . $satuan . ')'),
                        'created_by' => $idUser,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $hppDelta += $delta * $harga;
                    $ringkasan[] = [
                        'id_bahan' => $idBahan,
                        'nama' => $nama,
                        'satuan' => $satuan,
                        'estimasi' => $old,
                        'aktual' => $new,
                        'selisih' => $delta,
                        'tipe' => $tipe,
                    ];
                }

                $qtyEstimasi = $existing ? (float) ($estimasiAwal[$idBahan] ?? $existing->qty_pakai) : 0.0;

                if ($existing) {
                    DB::table('transaksi_detail_bahan_pakai')
                        ->where('id', $existing->id)
                        ->update([
                            'qty_pakai' => $new,
                            'is_aktual' => true,
                            'qty_estimasi' => $qtyEstimasi,
                            'updated_at' => now(),
                        ]);
                    // Gabungkan baris ganda bahan sama menjadi satu.
                    DB::table('transaksi_detail_bahan_pakai')
                        ->where('id_detail', $idDetail)
                        ->where('id_bahan', $idBahan)
                        ->where('id', '<>', $existing->id)
                        ->delete();
                } elseif ($new > 0.00005 || $old > 0.00005) {
                    DB::table('transaksi_detail_bahan_pakai')->insert([
                        'id_detail' => $idDetail,
                        'id_bahan' => $idBahan,
                        'qty_pakai' => $new,
                        'is_tinta' => false,
                        'is_aktual' => true,
                        'qty_estimasi' => $qtyEstimasi,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($sesuaikanHpp && abs($hppDelta) > 0.00005) {
                DB::table('transaksi_detail')->where('id_detail', $idDetail)->update([
                    'hpp_snapshot' => round((float) ($detail->hpp_snapshot ?? 0) + $hppDelta, 2),
                    'updated_at' => now(),
                ]);
            }

            $hppSesudah = $sesuaikanHpp
                ? round((float) ($detail->hpp_snapshot ?? 0) + $hppDelta, 2)
                : (float) ($detail->hpp_snapshot ?? 0);

            \App\Services\AuditLogger::log(
                'updated',
                'transaksi_detail',
                $idDetail,
                ['estimasi' => $lama, 'hpp_snapshot' => $detail->hpp_snapshot],
                ['aktual' => $baru, 'hpp_snapshot' => $hppSesudah, 'hpp_disesuaikan' => $sesuaikanHpp, 'catatan' => $catatan],
                "Pemakaian bahan aktual SPK #{$idDetail}"
            );

            return [
                'id_detail' => $idDetail,
                'nota' => $nota,
                'ringkasan' => $ringkasan,
                'hpp_delta' => round($hppDelta, 2),
                'hpp_disesuaikan' => $sesuaikanHpp,
            ];
        });
    }

    /**
     * Bahan bersama / konsumabel yang tidak ada di BOM order (lem china,
     * solvent pembersih Flora, dll.): catat pemakaian + potong stok + kartu stok.
     */
    public static function pemakaianBersama(int $idBahan, float $qty, string $keterangan, ?int $idDetail = null, ?int $idUser = null): array
    {
        if (! is_finite($qty) || $qty <= 0) {
            throw new \RuntimeException('Qty pemakaian harus lebih dari 0.');
        }
        $idUser ??= Auth::id();

        $bahan = DB::table('bahan_baku')->where('id_bahan', $idBahan)->first();
        if (! $bahan) {
            throw new \RuntimeException('Bahan tidak ditemukan.');
        }

        $nota = $idDetail
            ? DB::table('transaksi_detail as d')->join('transaksi as t', 't.id_transaksi', '=', 'd.id_transaksi')
                ->where('d.id_detail', $idDetail)->value('t.nomor_nota')
            : null;
        $referensi = $nota ? ('PAKAI-BERSAMA-' . $nota) : 'PAKAI-BERSAMA';

        $nilaiKonversi = (float) ($bahan->nilai_konversi ?? 1);
        // Qty input diisi dalam satuan HITUNG kecuali operator memilih satuan stok;
        // prototipe ini meminta satuan stok agar tidak ambigu.
        //
        // Stok + kartu_stok (StokKeluarService) DAN audit log ditulis dalam SATU
        // transaksi: sebelumnya audit dipanggil setelah transaksi stok commit,
        // sehingga kegagalan audit membuat operator melihat error padahal stok
        // sudah berubah. Audit ikut rollback = stok & jejak audit selalu konsisten.
        return DB::transaction(function () use ($idBahan, $qty, $keterangan, $referensi, $idUser, $idDetail, $nilaiKonversi) {
            $biaya = StokKeluarService::keluarkan($idBahan, $qty, $referensi, $keterangan);

            \App\Services\AuditLogger::log(
                'created',
                'bahan_baku',
                $idBahan,
                null,
                ['qty' => $qty, 'id_detail' => $idDetail, 'keterangan' => $keterangan, 'referensi' => $referensi],
                "Pemakaian bahan bersama {$qty}"
            );

            return ['id_bahan' => $idBahan, 'qty' => $qty, 'referensi' => $referensi, 'biaya' => $biaya, 'nilai_konversi' => $nilaiKonversi];
        });
    }

}
