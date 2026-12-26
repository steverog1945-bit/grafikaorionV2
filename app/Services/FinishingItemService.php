<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Rincian finishing per item order (transaksi_detail_finishing): satu item boleh punya beberapa finishing. */
class FinishingItemService
{
    /**
     * @return \Illuminate\Support\Collection id_detail => koleksi baris finishing
     *         (nama, metode, status, qty_pakai, dimensi potong/media/keping, biaya, catatan)
     */
    public static function untukDetail(iterable $idDetail)
    {
        $ids = collect($idDetail)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table('transaksi_detail_finishing as tf')
            ->join('finishing as f', 'f.id_finishing', '=', 'tf.id_finishing')
            ->leftJoin('satuan as s', 's.id_satuan', '=', 'f.id_satuan')
            ->whereIn('tf.id_detail', $ids)->orderBy('tf.id')
            ->get([
                'tf.id_detail', 'f.nama_finishing', 'f.metode_hitung', 's.nama_satuan',
                'tf.status_finishing', 'tf.qty_pakai', 'tf.biaya', 'tf.catatan',
                // Dimensi inputan operator: potong/media untuk LINEAR_GRID,
                // lebar/panjang keping untuk KEPING_ROLL (kolom yang sama).
                'tf.lebar_potong', 'tf.tinggi_potong', 'tf.lebar_media', 'tf.tinggi_media',
            ])
            ->groupBy('id_detail');
    }

    /**
     * Jumlah keping jahit (KEPING_ROLL) diturunkan dari meter jahit tersimpan
     * (qty_pakai = jumlah keping x keliling keping) dan dimensi keping.
     * Tidak ada kolom jumlah keping terpisah; nilai ini hanya untuk tampilan.
     */
    public static function jumlahKeping(object $fin): ?int
    {
        if ((string) ($fin->metode_hitung ?? '') !== 'KEPING_ROLL') {
            return null;
        }

        $lebar = (float) ($fin->lebar_potong ?? 0);
        $panjang = (float) ($fin->tinggi_potong ?? 0);
        $meter = (float) ($fin->qty_pakai ?? 0);
        $keliling = 2 * ($lebar + $panjang) / 100;
        if ($keliling <= 0 || $meter <= 0) {
            return null;
        }

        $jumlah = (int) round($meter / $keliling);
        return $jumlah > 0 ? $jumlah : null;
    }

    /**
     * Potongan teks rincian inputan finishing untuk ditampilkan di detail
     * transaksi & cetak SPK (bukan untuk perhitungan ulang biaya).
     *
     * @return string[]
     */
    public static function rincian(object $fin): array
    {
        $metode = (string) ($fin->metode_hitung ?? '');
        $parts = [];

        if ($metode === 'KEPING_ROLL') {
            $lebar = (float) ($fin->lebar_potong ?? 0);
            $panjang = (float) ($fin->tinggi_potong ?? 0);
            if ($lebar > 0 && $panjang > 0) {
                $parts[] = 'Keping ' . angka($lebar, 2) . ' × ' . angka($panjang, 2) . ' cm';
            }
            $jumlah = self::jumlahKeping($fin);
            if ($jumlah !== null) {
                $parts[] = $jumlah . ' keping';
            }
            if ((float) ($fin->qty_pakai ?? 0) > 0) {
                $parts[] = 'Jahit ' . angka((float) $fin->qty_pakai, 2) . ' m';
            }

            return $parts;
        }

        if ($metode === 'LINEAR_GRID') {
            $lebarPotong = (float) ($fin->lebar_potong ?? 0);
            $tinggiPotong = (float) ($fin->tinggi_potong ?? 0);
            if ($lebarPotong > 0 && $tinggiPotong > 0) {
                $parts[] = 'Potong ' . angka($lebarPotong, 2) . ' × ' . angka($tinggiPotong, 2) . ' cm';
            }
            $lebarMedia = (float) ($fin->lebar_media ?? 0);
            $tinggiMedia = (float) ($fin->tinggi_media ?? 0);
            if ($lebarMedia > 0 && $tinggiMedia > 0) {
                $parts[] = 'Media ' . angka($lebarMedia, 2) . ' × ' . angka($tinggiMedia, 2) . ' cm';
            }

            return $parts;
        }

        $qty = (float) ($fin->qty_pakai ?? 0);
        if ($qty > 0) {
            $satuan = match ($metode) {
                'luas' => 'm²',
                'keliling', 'sisi' => 'm',
                default => trim((string) ($fin->nama_satuan ?? '')) ?: 'pcs',
            };
            $label = $metode === 'quantity' ? 'Jumlah' : 'Qty';
            $parts[] = $label . ' ' . angka($qty, 2) . ' ' . $satuan;
        }

        return $parts;
    }

    /** Rincian satu baris (dipisah ·), string kosong bila tidak ada rincian. */
    public static function rincianTeks(object $fin): string
    {
        return implode(' · ', self::rincian($fin));
    }
}
