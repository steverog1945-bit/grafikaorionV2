<?php

namespace App\Enums;

/**
 * Nilai kolom transaksi.status_pembayaran.
 *
 * Hanya boleh maju: Belum Bayar -> DP -> Lunas. Aturan transisi ada di
 * App\Services\StatusTransitionGuard.
 */
enum StatusPembayaran: string
{
    case BelumBayar = 'Belum Bayar';
    case Dp = 'DP';
    case Lunas = 'Lunas';
}
