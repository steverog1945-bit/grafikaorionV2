<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonitoringEvent;
use App\Models\MonitoringMachine;
use App\Services\MonitoringCetakEtaService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * Endpoint agent spooler di PC produksi (prefix /api/monitoring-cetak/agent).
 * Semua route dilindungi middleware MonitoringCetakAgent (header X-Agent-Token)
 * DAN config monitoring_cetak.enabled (fail-closed sampai GO).
 */
class MonitoringCetakAgentController extends Controller
{
    public function hello(Request $request): JsonResponse
    {
        $agent = $request->attributes->get('agent');
        $agent->load('machine');

        return response()->json([
            'ok' => true,
            'agent' => $agent->nama,
            'machine' => $agent->machine?->nama_mesin,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Terima event cetak: {event, printer, doc_name, pages_total, pages_done,
     * bytes_total, bytes_done, detail}
     */
    public function event(Request $request): JsonResponse
    {
        /** @var \App\Models\MonitoringAgent $agent */
        $agent = $request->attributes->get('agent');

        $data = $request->validate([
            'event' => ['required', 'in:started,progress,completed,error'],
            'printer' => ['nullable', 'string', 'max:100'],
            'doc_name' => ['nullable', 'string', 'max:255'],
            'job_id' => ['nullable', 'string', 'max:64'],
            'client_event_id' => ['nullable', 'string', 'max:64'],
            'pages_total' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'pages_done' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'bytes_total' => ['nullable', 'integer', 'min:0'],
            'bytes_done' => ['nullable', 'integer', 'min:0'],
            'detail' => ['nullable', 'array'],
        ]);

        $jobId = $data['job_id'] ?? ($data['detail']['job_id'] ?? null);
        $jobId = $jobId !== null ? (string) $jobId : null;
        $clientEventId = $data['client_event_id'] ?? null;

        // Idempotensi: agent me-retry event logis yang POST-nya gagal dengan
        // client_event_id yang sama. Baris yang sudah ada dikembalikan apa
        // adanya — tidak dibuat duplikat (duplikat akan menggandakan luas,
        // tinta, dan durasi median ETA).
        if ($clientEventId) {
            $sudahAda = MonitoringEvent::where('monitoring_agent_id', $agent->id)
                ->where('client_event_id', $clientEventId)
                ->first();
            if ($sudahAda) {
                return response()->json(['ok' => true, 'id' => $sudahAda->id, 'deduplicated' => true]);
            }
        }

        // Resolusi mesin TIDAK boleh melompat ke mesin lain seenaknya:
        // - Nama printer dinormalisasi dari bentuk WMI "NamaPrinter, JobId".
        // - Bila nama itu terdaftar (printer_name) untuk mesin LAIN, event
        //   ditolak 422 supaya tidak pernah salah kartu.
        // - Bila belum terdaftar, fallback ke mesin milik token agent
        //   (model satu token = satu mesin pada bundle per-PC).
        $printer = isset($data['printer']) ? trim((string) $data['printer']) : '';
        $printerNormal = trim((string) preg_replace('/\s*,\s*\d+\s*$/', '', $printer));

        $machine = null;
        if ($printerNormal !== '') {
            $terdaftar = MonitoringMachine::whereRaw('LOWER(printer_name) = LOWER(?)', [$printerNormal])
                ->where('aktif', true)
                ->first();
            if ($terdaftar && (int) $terdaftar->id !== (int) $agent->monitoring_mesin_id) {
                return response()->json([
                    'message' => 'Printer tersebut terdaftar untuk mesin lain; event ditolak supaya tidak salah kartu.',
                ], 422);
            }
            $machine = $terdaftar;
        }
        $machine ??= $agent->machine;

        if (! $machine) {
            return response()->json(['message' => 'Mesin untuk agent ini tidak ditemukan/nonaktif.'], 422);
        }

        // Histori untuk ETA harus langsung memperhitungkan job yang baru selesai.
        if ($data['event'] === 'completed') {
            \Illuminate\Support\Facades\Cache::forget(MonitoringCetakEtaService::CACHE_KEY);
            \Illuminate\Support\Facades\Cache::forget('pemakaian-mesin-hari-ini-' . now()->toDateString());
        }

        try {
            $event = MonitoringEvent::create([
                'monitoring_agent_id' => $agent->id,
                'monitoring_mesin_id' => $machine->id,
                'event' => $data['event'],
                'printer' => $printer !== '' ? $printer : null,
                'doc_name' => $data['doc_name'] ?? null,
                'job_id' => $jobId,
                'client_event_id' => $clientEventId,
                'pages_total' => $data['pages_total'] ?? null,
                'pages_done' => $data['pages_done'] ?? null,
                'bytes_total' => $data['bytes_total'] ?? null,
                'bytes_done' => $data['bytes_done'] ?? null,
                'detail' => $data['detail'] ?? null,
                'created_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Balapan retry: unique (agent, client_event_id) menangkapnya.
            if ($clientEventId && MonitoringEvent::where('monitoring_agent_id', $agent->id)->where('client_event_id', $clientEventId)->exists()) {
                return response()->json(['ok' => true, 'deduplicated' => true]);
            }
            throw $e;
        }

        return response()->json(['ok' => true, 'id' => $event->id, 'job_id' => $jobId]);
    }

    /** Status ringkas untuk verifikasi deploy/agent --check. */
    public function ping(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
    }
}
