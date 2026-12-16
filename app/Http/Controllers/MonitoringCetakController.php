<?php

namespace App\Http\Controllers;

use App\Services\MonitoringCetakQuery;
use App\Services\MonitoringCetakService;
use App\Support\MonitoringCetakSchemaCheck;
use App\Enums\StatusSpk;

/**
 * Monitoring Cetak - pantau timing cetakan tim produksi per mesin.
 *
 * Halaman ini menggantikan aplikasi monitor berdiri sendiri. Data antrean
 * dibaca dari tabel ERP langsung; kondisi live (CETAK/SIAGA/OFFLINE) datang
 * dari agent spooler/RIP di PC produksi.
 */
class MonitoringCetakController extends Controller
{
    public function __construct(
        private readonly MonitoringCetakQuery $query,
        private readonly MonitoringCetakService $machines,
    ) {}

    public function index()
    {
        try {
            $data = $this->payload();
        } catch (\Throwable $e) {
            if (MonitoringCetakSchemaCheck::isMissingMonitoringTable($e)) {
                // Migration belum dijalankan di environment ini -
                // tampilkan instruksi, bukan error 500.
                report($e);
                return view('monitoring_cetak.pending_migration');
            }
            throw $e;
        }

        $data['now'] = now()->toIso8601String();

        return view('monitoring_cetak.index', $data);
    }

    /** Polling JSON (4 detik) - data sama seperti render pertama. */
    public function status()
    {
        try {
            return response()->json($this->payload());
        } catch (\Throwable $e) {
            if (MonitoringCetakSchemaCheck::isMissingMonitoringTable($e)) {
                return response()->json([
                    'message' => 'Monitoring Cetak belum dimigrasi di environment ini. Jalankan: php artisan migrate --force',
                    'needs_migration' => true,
                ], 503)->header('Cache-Control', 'no-store');
            }
            throw $e;
        }
    }

    /**
     * Unduh bundle installer agent satu mesin (tombol "Pasang Agent" pada
     * kartu mesin). Token di dalam zip BARU setiap unduhan dan langsung
     * merotasi token mesin itu — zip tidak boleh dibagikan ulang.
     *
     * Instalasi tetap dijalankan sebagai Administrator di PC tujuan:
     * browser/server tidak bisa (dan tidak boleh) mengeksekusi apa pun di
     * PC produksi lain. Bundle ini menyiapkan semuanya selain klik itu.
     */
    public function agentBundle(\Illuminate\Http\Request $request, \App\Models\MonitoringMachine $mesin)
    {
        $printer = (string) $request->input('printer', '');
        $hotPath = (string) $request->input('hotpath', '');

        $serverUrl = (string) (config('monitoring_cetak.agent_server_url') ?: '');
        if ($serverUrl === '') {
            // Base ERP tanpa segmen /public: agent menempelkan
            // /api/monitoring-cetak/agent langsung ke sini, dan Apache
            // folder aplikasi me-route keduanya (terbukti 200).
            $base = rtrim($request->getBaseUrl(), '/');
            if (str_ends_with($base, '/public')) {
                $base = substr($base, 0, -strlen('/public'));
            }
            $serverUrl = $request->getSchemeAndHttpHost() . $base;
        }

        $bundle = app(\App\Services\MonitoringAgentBundleService::class);

        $response = response()->download($bundle->buatZip($mesin, $printer, $hotPath, $serverUrl), $bundle->namaFile($mesin));
        $response->headers->set('Cache-Control', 'no-store');

        return $response->deleteFileAfterSend(true);
    }

    private function payload(): array
    {
        $queue = $this->query->activeQueue();
        $counts = $this->query->statusCounts();
        $states = $this->machines->liveStates();

        // Cocokkan id_mesin ERP -> sesi cetak agent yang sedang berjalan.
        $sessionByErpMesin = $states
            ->filter(fn ($m) => $m['state'] === 'printing' && $m['erp_mesin_id'] && $m['eta'])
            ->keyBy('erp_mesin_id');

        $mesinSudahDapatEta = [];
        $queue = $queue->map(function ($item) use ($sessionByErpMesin, &$mesinSudahDapatEta) {
            $item->eta_selesai_fmt = null;
            $item->eta_mulai_fmt = null;
            $item->eta_sisa_label = null;
            $item->eta_akurasi = null;
            $item->eta_basis = null;
            $item->eta_sampel = null;
            $item->eta_telat = false;

            // ETA sesi ditempel HANYA ke item Cetak pertama pada mesin ERP
            // yang sama. Semua item dengan status Cetak pada printer yang
            // sama sebelumnya menerima ETA selesai yang persis sama —
            // terbaca sebagai ETA masing-masing item padahal itu ETA mesin.
            $erpId = (int) $item->id_mesin;
            if ($item->status_spk === StatusSpk::Cetak->value && ! isset($mesinSudahDapatEta[$erpId])) {
                $session = $sessionByErpMesin->get($erpId);
                if ($session && $session['eta']) {
                    $mesinSudahDapatEta[$erpId] = true;
                    $eta = $session['eta'];
                    $item->eta_selesai_fmt = $eta['eta_selesai_fmt'] ?? null;
                    $item->eta_mulai_fmt = isset($eta['eta_mulai'])
                        ? \Carbon\Carbon::parse($eta['eta_mulai'])->format('H:i')
                        : null;
                    $item->eta_sisa_label = $eta['eta_sisa_label'] ?? null;
                    $item->eta_akurasi = $eta['eta_akurasi'] ?? null;
                    $item->eta_basis = $eta['eta_basis'] ?? null;
                    $item->eta_sampel = $eta['eta_sampel'] ?? null;
                    $item->eta_telat = $eta['eta_telat'] ?? false;
                }
            }

            $item->p_ukuran = (float) $item->p_ukuran;
            $item->l_ukuran = (float) $item->l_ukuran;

            return $item;
        })->values();

        return [
            'queue' => $queue,
            'counts' => $counts,
            'machines' => $states,
            'agents_online' => $states->where('agent_online', true)->count(),
            'agents_total' => $states->whereNotNull('agent_id')->count(),
            'sedang_cetak_agent' => $states->where('state', 'printing')->count(),
            // API agent di server sedang aktif atau tidak (fail-closed).
            // Tanpa flag ini halaman hanya menampilkan OFFLINE tanpa alasan.
            'agent_api_enabled' => (bool) config('monitoring_cetak.enabled', false),
            // Pemakaian Sublime dari event mesin hari ini - dipakai panel order
            // jersey dan kartu ringkas di halaman ini.
            'sublime' => app(\App\Services\SublimeMonitoringService::class)->ringkasan(now()->startOfDay(), now()),
            // Pemakaian per mesin lain (CENTURY STAR, FLORA, EPSON S80670, dst)
            // dari event completed masing-masing mesin - mesin Sublime tidak
            // diduplikasi karena sudah diringkas pada kartu khusus di atas.
            'pemakaian_mesin' => app(\App\Services\PemakaianMesinMonitoringService::class)->semuaHariIni(),
            'now' => now()->toIso8601String(),
        ];
    }
}
