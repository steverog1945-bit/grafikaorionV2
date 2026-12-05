<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hapus event monitoring cetak yang melewati masa retensi. Dihapus per potongan agar tidak
 * mengunci tabel/menggelembungkan transaksi pada tabel besar.
 */
class MonitoringCetakBersihkanCommand extends Command
{
    protected $signature = 'monitoring-cetak:bersihkan {--hari= : Timpa retensi (hari) dari config}';

    protected $description = 'Hapus event monitoring cetak yang lebih tua dari masa retensi';

    public function handle(): int
    {
        $hari = max(1, (int) ($this->option('hari') ?: config('monitoring_cetak.retensi_hari', 90)));
        $batas = now()->subDays($hari);
        $total = 0;

        do {
            $terhapus = DB::table('monitoring_events')
                ->where('created_at', '<', $batas)
                ->limit(5000)
                ->delete();
            $total += $terhapus;
        } while ($terhapus === 5000);

        $this->info("Monitoring cetak: {$total} event lebih tua dari {$hari} hari dihapus.");

        return self::SUCCESS;
    }
}
