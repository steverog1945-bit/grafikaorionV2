<?php

namespace App\Enums;

/**
 * Nilai kolom transaksi_detail.status_spk.
 *
 * Siklus hidup resmi: Antre -> Desain -> Cetak -> Selesai, dengan Pending
 * sebagai jeda dan Batal sebagai terminal. Aturan transisi ada di
 * App\Services\StatusTransitionGuard.
 */
enum StatusSpk: string
{
    case Antre = 'Antre';
    case Desain = 'Desain';
    case Cetak = 'Cetak';
    case Selesai = 'Selesai';
    case Pending = 'Pending';
    case Batal = 'Batal';

    /** Status yang masih berjalan (belum selesai/batal). */
    public static function aktif(): array
    {
        return [self::Antre->value, self::Desain->value, self::Cetak->value, self::Pending->value];
    }
}
