<?php

namespace App\Services;

use App\Models\MonitoringEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * ETA selesai cetak dari histori agent sendiri (bukan klik operator).
 *
 * MULAI  = event 'started' untuk sesi cetak yang masih terbuka.
 * DURASI = pasangan started -> completed per mesin (90 hari), diambil median.
 * Progress diprioritaskan bila RIP melapor counter halaman/bytes.
 * Histori terlalu sedikit -> ETA null (tampil "belum cukup data"),
 * bukan angka palsu.
 */
class MonitoringCetakEtaService
{
    public const CACHE_KEY = 'erp.monitoring_cetak.agent_duration_stats';

    public function agentStats(int $hariKeBelakang = 90): array
    {
        return Cache::remember(self::CACHE_KEY, 120, function () use ($hariKeBelakang) {
            // job_id boleh belum ada di environment yang belum migrasi —
            // jatuh ke pencocokan doc_name lama, bukan error kolom hilang.
            $punyaJobId = Schema::hasColumn('monitoring_events', 'job_id');
            $kolom = ['monitoring_mesin_id', 'event', 'created_at', 'doc_name', 'detail'];
            if ($punyaJobId) {
                $kolom[] = 'job_id';
            }

            $events = MonitoringEvent::whereIn('event', ['started', 'completed'])
                ->where('created_at', '>=', now()->subDays($hariKeBelakang))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get($kolom);

            $durasi = [];
            $open = [];

            foreach ($events as $e) {
                $mid = $e->monitoring_mesin_id;
                // Identitas job: job_id eksplisit (kolom/detail) menang;
                // event lama tanpa keduanya memakai doc_name (fallback legacy).
                $kunciJob = $punyaJobId ? $e->job_id : null;
                if (($kunciJob === null || $kunciJob === '') && is_array($e->detail ?? null)) {
                    $kunciJob = $e->detail['job_id'] ?? null;
                }
                $kunci = $mid . '|' . (($kunciJob !== null && $kunciJob !== '') ? 'job:' . $kunciJob : 'doc:' . mb_strtolower(trim((string) ($e->doc_name ?? ''))));

                if ($e->event === 'started') {
                    // Job yang sama tidak menimpa jam mulai sesi yang sudah
                    // terbuka (retry started tidak boleh menggeser mulai).
                    $open[$kunci] ??= ['mulai' => $e->created_at, 'doc' => (string) ($e->doc_name ?? '')];
                    continue;
                }
                // completed: cocokkan kunci persis; bila tidak ada (agent lama
                // mengirim completed tanpa job_id), tutup sesi job tertua
                // dengan dokumen yang sama — pasangan FIFO.
                $kunciCocok = $kunci;
                if (! isset($open[$kunciCocok])) {
                    $docTarget = mb_strtolower(trim((string) ($e->doc_name ?? '')));
                    $terlama = null;
                    foreach ($open as $k => $sesi) {
                        if (str_starts_with($k, $mid . '|job:') && mb_strtolower(trim($sesi['doc'])) === $docTarget) {
                            if ($terlama === null || $sesi['mulai']->lt($open[$terlama]['mulai'])) {
                                $terlama = $k;
                            }
                        }
                    }
                    $kunciCocok = $terlama;
                }
                if ($kunciCocok !== null && isset($open[$kunciCocok])) {
                    $mulai = $open[$kunciCocok]['mulai'];
                    unset($open[$kunciCocok]);
                    $detik = abs($e->created_at->diffInSeconds($mulai));
                    if ($detik >= 5 && $detik < 12 * 3600) {
                        $durasi[$mid][] = $detik;
                    }
                }
            }

            $ringkas = function (array $arr) {
                $n = count($arr);
                if ($n === 0) {
                    return ['n' => 0, 'median_detik' => null, 'avg_detik' => null];
                }
                sort($arr);
                $mid = intdiv($n, 2);
                $median = $n % 2 ? $arr[$mid] : ($arr[$mid - 1] + $arr[$mid]) / 2;

                return [
                    'n' => $n,
                    'median_detik' => (int) round($median),
                    'avg_detik' => (int) round(array_sum($arr) / $n),
                ];
            };

            $perMesin = [];
            foreach ($durasi as $mid => $arr) {
                $perMesin[(int) $mid] = $ringkas($arr);
            }

            return [
                'per_mesin' => $perMesin,
                'global' => $ringkas(array_merge(...array_values($durasi) ?: [[]])),
            ];
        });
    }

    public function statsFor(int $monitoringMesinId): array
    {
        $s = $this->agentStats();
        $perMesin = $s['per_mesin'][$monitoringMesinId] ?? null;
        if ($perMesin && $perMesin['n'] > 0) {
            return $perMesin + ['basis' => 'mesin'];
        }

        return ($s['global'] ?? ['n' => 0, 'median_detik' => null, 'avg_detik' => null]) + ['basis' => 'global'];
    }

    public function forSession(int $monitoringMesinId, \Carbon\Carbon $mulai, ?int $pagesTotal = null, ?int $pagesDone = null, ?\Carbon\Carbon $progressAt = null, ?int $bytesTotal = null, ?int $bytesDone = null): array
    {
        $basis = $this->statsFor($monitoringMesinId);
        $n = $basis['n'];

        $out = [
            'eta_selesai' => null,
            'eta_sisa_detik' => null,
            // Median global (mesin lain) tidak pernah boleh tampil "tinggi":
            // jumlah sampel besar dari mesin lain bukan akurasi mesin ini.
            'eta_akurasi' => ($basis['basis'] ?? null) === 'global'
                ? 'rendah'
                : ($n >= 10 ? 'tinggi' : ($n >= 3 ? 'sedang' : 'rendah')),
            'eta_sampel' => $n,
            'eta_basis' => $basis['basis'],
        ];

        // Jalur 1: progress counter halaman (paling akurat). ETA dijangkar ke
        // waktu laporan progress — bukan now() — supaya ETA tidak ikut
        // bergeser maju tiap poll saat laporan progress berhenti datang.
        if ($pagesTotal && $pagesDone !== null && $pagesDone > 2 && $progressAt) {
            $elapsed = max(1, abs($progressAt->diffInSeconds($mulai)));
            $rate = $pagesDone / $elapsed;
            if ($rate > 0 && $pagesTotal > $pagesDone) {
                $sisa = (int) round(($pagesTotal - $pagesDone) / $rate);
                $out['eta_selesai'] = $progressAt->copy()->addSeconds($sisa);
                $out['eta_sisa_detik'] = $out['eta_selesai']->diffInSeconds(now(), false);

                return $out;
            }
        }

        // Jalur 1b: progress counter bytes (untuk mesin tanpa info halaman).
        if ($bytesTotal && $bytesDone !== null && $bytesDone > 0 && $progressAt) {
            $elapsed = max(1, abs($progressAt->diffInSeconds($mulai)));
            $rate = $bytesDone / $elapsed;
            if ($rate > 0 && $bytesTotal > $bytesDone) {
                $sisa = (int) round(($bytesTotal - $bytesDone) / $rate);
                $out['eta_selesai'] = $progressAt->copy()->addSeconds($sisa);
                $out['eta_sisa_detik'] = $out['eta_selesai']->diffInSeconds(now(), false);

                return $out;
            }
        }

        // Jalur 2: median histori mesin (fallback global).
        if ($basis['median_detik'] !== null) {
            $selesai = $mulai->copy()->addSeconds($basis['median_detik']);
            $out['eta_selesai'] = $selesai;
            $out['eta_sisa_detik'] = now()->diffInSeconds($selesai, false);
        }

        return $out;
    }
}
