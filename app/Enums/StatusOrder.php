<?php

namespace App\Enums;

/**
 * Nilai kolom transaksi.status_order.
 *
 * Menunggu Kasir -> Diterima Kasir, dengan Dibatalkan sebagai terminal.
 * Aturan transisi ada di App\Services\StatusTransitionGuard.
 */
enum StatusOrder: string
{
    case MenungguKasir = 'Menunggu Kasir';
    case DiterimaKasir = 'Diterima Kasir';
    case Dibatalkan = 'Dibatalkan';
}
