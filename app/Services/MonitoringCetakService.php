<?php

namespace App\Services;

use App\Models\MonitoringAgent;
use App\Models\MonitoringEvent;
use App\Models\MonitoringMachine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kondisi live per mesin (sumber A: agent spooler/RIP; sumber B: tanpa
 * agent -> kartu TANPA AGENT, hanya antrean ERP yang tersedia).
 *
 * Sesi cetak dipasangkan PER JOB (job_id spooler; fallback doc_name untuk
 * event lama) dari riwayat 48 jam: started/progress membuka sesi,
 * completed/error menutup sesi yang sama. Dengan begitu completed job A
 * tidak lagi menutup sesi job B yang masih antre/berjalan pada mesin yang
 * sama, dan progress terakhir tetap terbaca walau laporannya sudah >30
 * menit lalu.
 *
 * Status job dipisahkan dari status koneksi agent: sesi yang masih terbuka
 * tetap tampil "printing" walau agent putus (ditandai session_stale),
 * lengkap dengan progres/ETA terakhir yang diketahui.
 */
class MonitoringCetakService
{
    private static ?bool $punyaJobId = null;

    public function __construct(private readonly MonitoringCetakEtaService $eta) {}

    private function punyaJobId(): bool
    {
        return self::$punyaJobId ??= Schema::hasColumn('monitoring_events', 'job_id');
    }

    public function liveStates(): Collection
    {
        $machines = MonitoringMachine::where('aktif', true)
            ->orderBy('id_mesin')
            ->orderBy('id')
            ->get();
        $ids = $machines->pluck('id');

        if ($ids->isEmpty()) {
            return collect();
        }

        // Agent per mesin dimuat sekali (bukan query di dalam map). Bila ada
        // lebih dari satu agent aktif untuk mesin yang sama (rotasi token
        // lama), yang dipakai adalah yang PALING BARU terlihat — bukan baris
        // pertama arbitrer yang bisa jadi sudah mati.
        $agentsByMachine = MonitoringAgent::whereIn('monitoring_mesin_id', $ids)
            ->where('aktif', true)
            ->get()
            ->groupBy('monitoring_mesin_id')
            ->map(fn ($g) => $g->sortByDesc(fn ($a) => $a->last_seen_at?->timestamp ?? 0)->first());

        $eventsByMachine = $this->events48Jam($ids);

        return $machines->map(function (MonitoringMachine $m) use ($agentsByMachine, $eventsByMachine) {
            $agent = $agentsByMachine->get($m->id);
            $online = $agent ? $agent->online(2) : false;

            $events = $eventsByMachine->get($m->id, collect());
            $session = $this->sesiTerbuka($events);
            $latest30 = $events->filter(fn ($e) => $e->created_at->gte(now()->subMinutes(30)))->last();

            $state = 'tanpa_agent';
            if ($agent) {
                $state = $online ? 'idle' : 'offline';
            }
            if ($session) {
                // Sesi terbuka tetap "printing" walau agent putus — kartu
                // menandainya stale, bukan menyembunyikan job yang berjalan.
                $state = 'printing';
            }

            $progress = null;
            $progressPerkiraan = null;
            $pagesTotal = $session['pages_total'] ?? null;
            $pagesDone = $session['pages_done'] ?? null;
            $bytesTotal = $session['bytes_total'] ?? null;
            $bytesDone = $session['bytes_done'] ?? null;
            $adaCounter = $session !== null
                && ($session['has_progress'] || ($session['pages_done'] ?? 0) > 0 || ($session['bytes_done'] ?? 0) > 0);

            if ($session && $adaCounter) {
                if (($session['pages_total'] ?? 0) > 0) {
                    $progress = (int) min(100, round((($session['pages_done'] ?? 0) / max(1, $session['pages_total'])) * 100));
                } elseif (($session['bytes_total'] ?? 0) > 0) {
                    $pagesTotal = null;
                    $pagesDone = null;
                    $progress = (int) min(100, round((($session['bytes_done'] ?? 0) / max(1, $session['bytes_total'])) * 100));
                }
            }

            $eta = null;
            $berjalanDetik = null;
            if ($session) {
                $mulai = $session['started_at'];
                $berjalanDetik = max(0, (int) $mulai->diffInSeconds(now(), false));
                $eta = $this->eta->forSession(
                    $m->id,
                    $mulai,
                    $pagesTotal,
                    $adaCounter ? $pagesDone : null,
                    $session['last_progress_at'],
                    $bytesTotal,
                    $adaCounter ? $bytesDone : null
                );
                $eta['eta_mulai'] = $mulai->toIso8601String();
                $eta['eta_selesai'] = $eta['eta_selesai']?->toIso8601String();
                $eta['eta_selesai_fmt'] = $eta['eta_selesai']
                    ? \Carbon\Carbon::parse($eta['eta_selesai'])->format('H:i')
                    : null;
                $eta['eta_sisa_label'] = MonitoringCetakQuery::sisaLabel($eta['eta_sisa_detik']);
                $eta['eta_telat'] = ($eta['eta_sisa_detik'] ?? 0) < 0;
                $eta['doc_name'] = $session['doc_name'];

                // Belum ada counter dari agent: persen hanya perkiraan dari
                // ETA (diberi label "~" + "perkiraan ETA" di UI), bukan 0%
                // yang terlihat seperti terkonfirmasi macet di halaman 0.
                if ($progress === null && $eta['eta_sisa_detik'] !== null) {
                    $totalEst = $berjalanDetik + max(0, (int) $eta['eta_sisa_detik']);
                    $progressPerkiraan = $totalEst > 0
                        ? (int) min(99, round($berjalanDetik / $totalEst * 100))
                        : null;
                }
            }

            // Sesi dianggap stale bila agent putus ATAU sesi berjalan jauh
            // melampaui ETA-nya (mis. job retained di antrean spooler yang
            // tidak pernah dilaporkan selesai agent) — tampilkan apa adanya
            // sebagai data sesi terakhir, jangan seperti live.
            $sessionStale = $session !== null && (! $online
                || (($eta['eta_sisa_detik'] ?? null) !== null && (int) $eta['eta_sisa_detik'] < -7200));

            return [
                'id' => $m->id,
                'erp_mesin_id' => $m->id_mesin,
                'nama_mesin' => $m->nama_mesin,
                'tipe_mesin' => $m->tipe_mesin,
                'software' => $m->softwareLabel(),
                'hotfolder' => app(\App\Services\MonitoringAgentBundleService::class)->hotfolderUntuk($m),
                'flexi' => $m->software === 'flexi',
                'pc_ip' => $m->pc_ip,
                'printer_name' => $m->printer_name,
                'agent_id' => $agent?->id,
                'agent_nama' => $agent?->nama,
                'agent_online' => $online,
                'agent_last_seen' => $agent?->last_seen_at?->toIso8601String(),
                'state' => $state,
                'session_stale' => $sessionStale,
                'current_doc' => $session['doc_name'] ?? null,
                'progres' => $progress,
                'progres_perkiraan' => $progressPerkiraan,
                'berjalan_detik' => $berjalanDetik,
                'session_mulai_at' => $session ? $session['started_at']->toIso8601String() : null,
                'pages_total' => $pagesTotal,
                'pages_done' => $pagesDone,
                'event_terakhir' => $latest30?->event,
                'event_terakhir_at' => $latest30?->created_at?->toIso8601String(),
                'eta' => $eta,
            ];
        })->values();
    }

    /**
     * Event 48 jam per mesin, terurut naik: semua lifecycle
     * (started/completed/error) + progress TERAKHIR per (mesin, job) saja,
     * supaya payload 4 detik tidak memuat seluruh deretan progress.
     */
    private function events48Jam(Collection $ids): Collection
    {
        $kolom = ['id', 'monitoring_mesin_id', 'event', 'doc_name', 'pages_total', 'pages_done', 'bytes_total', 'bytes_done', 'detail', 'created_at'];
        if ($this->punyaJobId()) {
            $kolom[] = 'job_id';
        }

        $dari = now()->subHours(48);

        $lifecycle = MonitoringEvent::whereIn('monitoring_mesin_id', $ids)
            ->whereIn('event', ['started', 'completed', 'error'])
            ->where('created_at', '>=', $dari)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get($kolom);

        $progressIds = $this->punyaJobId()
            ? MonitoringEvent::whereIn('monitoring_mesin_id', $ids)
                ->where('event', 'progress')
                ->where('created_at', '>=', $dari)
                ->whereNotNull('job_id')
                ->selectRaw('MAX(id) AS id')
                ->groupBy('monitoring_mesin_id', 'job_id')
                ->pluck('id')
                ->merge(
                    MonitoringEvent::whereIn('monitoring_mesin_id', $ids)
                        ->where('event', 'progress')
                        ->where('created_at', '>=', $dari)
                        ->whereNull('job_id')
                        ->selectRaw('MAX(id) AS id')
                        ->groupBy('monitoring_mesin_id', 'doc_name')
                        ->pluck('id')
                )
            : MonitoringEvent::whereIn('monitoring_mesin_id', $ids)
                ->where('event', 'progress')
                ->where('created_at', '>=', $dari)
                ->selectRaw('MAX(id) AS id')
                ->groupBy('monitoring_mesin_id', 'doc_name')
                ->pluck('id');

        $progress = $progressIds->isEmpty()
            ? collect()
            : MonitoringEvent::whereIn('id', $progressIds)->get($kolom);

        return $lifecycle->concat($progress)
            ->sortBy(fn ($e) => [$e->created_at->timestamp, $e->id])
            ->groupBy('monitoring_mesin_id');
    }

    /**
     * Simulasi sesi terbuka dari event satu mesin (urut naik). Mengembalikan
     * sesi dengan aktivitas terakhir paling baru, atau null bila semua
     * sesi sudah ditutup completed/error.
     */
    private function sesiTerbuka(Collection $events): ?array
    {
        $open = [];

        foreach ($events as $e) {
            $kunci = $this->kunciJob($e);
            if ($e->event === 'started') {
                if (! isset($open[$kunci])) {
                    $open[$kunci] = $this->sesiBaru($kunci, $e);
                } else {
                    $open[$kunci] = $this->perbaruiTotal($open[$kunci], $e);
                }
            } elseif ($e->event === 'progress') {
                if (! isset($open[$kunci])) {
                    // Progress legacy tanpa job_id untuk job yang started-nya
                    // memakai job_id: tempel ke sesi dokumen yang sama, jangan
                    // buka sesi kedua untuk job yang sama.
                    $kunciLama = $this->kunciSesiDariDokumen($open, (string) ($e->doc_name ?? ''));
                    if ($kunciLama !== null) {
                        $kunci = $kunciLama;
                    } else {
                        // Progress tanpa started (started hilang/terlewat):
                        // sesi tetap dibuka dari progress pertama.
                        $open[$kunci] = $this->sesiBaru($kunci, $e);
                    }
                }
                $s = $open[$kunci];
                $s = $this->perbaruiTotal($s, $e);
                $s['has_progress'] = true;
                $s['last_progress_at'] = $e->created_at;
                $s['last_at'] = $e->created_at;
                if (($e->pages_done ?? null) !== null) {
                    $s['pages_done'] = (int) $e->pages_done;
                }
                if (($e->bytes_done ?? null) !== null) {
                    $s['bytes_done'] = (int) $e->bytes_done;
                }
                if (! empty($e->doc_name)) {
                    $s['doc_name'] = $e->doc_name;
                }
                $open[$kunci] = $s;
            } elseif ($e->event === 'completed' || $e->event === 'error') {
                unset($open[$kunci]);
                // Fallback identitas legacy: agent lama mengirim started
                // dengan detail.job_id tetapi completed TANPA job_id apa pun
                // (terbukti di data nyata F7270). Tanpa jembatan ini sesi
                // tersebut tidak pernah tertutup dan mesin tampil CETAK
                // selama 48 jam. completed job-key menutup sesi doc-nya;
                // completed doc-key menutup sesi job tertua berdokumen sama.
                if (str_starts_with($kunci, 'job:')) {
                    unset($open['doc:' . mb_strtolower(trim((string) ($e->doc_name ?? '')))]);
                } else {
                    $kunciLama = $this->kunciSesiDariDokumen($open, (string) ($e->doc_name ?? ''));
                    if ($kunciLama !== null) {
                        unset($open[$kunciLama]);
                    }
                }
            }
        }

        if ($open === []) {
            return null;
        }

        return collect($open)->sortByDesc(fn ($s) => [$s['last_at']->timestamp, $s['started_at']->timestamp])->first();
    }

    /** Kunci sesi terbuka tertua yang dokumennya sama (fallback legacy). */
    private function kunciSesiDariDokumen(array $open, string $docName): ?string
    {
        $target = mb_strtolower(trim($docName));
        if ($target === '') {
            return null;
        }

        $kandidat = null;
        $terlama = null;
        foreach ($open as $kunci => $sesi) {
            if (mb_strtolower(trim((string) ($sesi['doc_name'] ?? ''))) === $target) {
                if ($terlama === null || $sesi['started_at']->lt($terlama)) {
                    $terlama = $sesi['started_at'];
                    $kandidat = $kunci;
                }
            }
        }

        return $kandidat;
    }

    private function sesiBaru(string $kunci, $e): array
    {
        return [
            'key' => $kunci,
            'started_at' => $e->created_at,
            'doc_name' => $e->doc_name,
            'pages_total' => $e->pages_total !== null ? (int) $e->pages_total : null,
            'pages_done' => $e->pages_done !== null ? (int) $e->pages_done : 0,
            'bytes_total' => $e->bytes_total !== null ? (int) $e->bytes_total : null,
            'bytes_done' => $e->bytes_done !== null ? (int) $e->bytes_done : 0,
            'has_progress' => false,
            'last_progress_at' => null,
            'last_at' => $e->created_at,
        ];
    }

    /** Total halaman/bytes terbaru menang atas nilai beku saat job pertama terlihat. */
    private function perbaruiTotal(array $s, $e): array
    {
        if (($e->pages_total ?? 0) > 0) {
            $s['pages_total'] = (int) $e->pages_total;
        }
        if (($e->bytes_total ?? 0) > 0) {
            $s['bytes_total'] = (int) $e->bytes_total;
        }
        if (! empty($e->doc_name)) {
            $s['doc_name'] = $e->doc_name;
        }
        $s['last_at'] = $e->created_at;

        return $s;
    }

    private function kunciJob($e): string
    {
        $jobId = $this->punyaJobId() ? ($e->job_id ?? null) : null;
        if (($jobId === null || $jobId === '') && is_array($e->detail ?? null)) {
            $jobId = $e->detail['job_id'] ?? null;
        }
        if ($jobId !== null && $jobId !== '') {
            return 'job:' . $jobId;
        }

        // Fallback legacy (event lama sebelum kolom job_id): pasangan
        // doc_name — satu dokumen yang sama dianggap satu job berurutan.
        return 'doc:' . mb_strtolower(trim((string) ($e->doc_name ?? '')));
    }
}
