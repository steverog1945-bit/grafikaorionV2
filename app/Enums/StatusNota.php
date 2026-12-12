<?php

namespace App\Enums;

/**
 * Nilai kolom transaksi.status_nota.
 *
 * Aktif selama nota berjalan; Dibatalkan bersifat terminal.
 */
enum StatusNota: string
{
    case Aktif = 'Aktif';
    case Dibatalkan = 'Dibatalkan';
}
