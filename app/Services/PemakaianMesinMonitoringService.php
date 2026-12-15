<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pemakaian bahan & tinta per mesin dari Monitoring Cetak (semua mesin cetak,
 * bukan hanya Sublime).
 *
 * Sumber angka sama seperti monitoring Sublime: event `completed` per mesin
 * monitoring, luas dibaca dari ukuran di nama berkas (parser
 * SublimeMonitoringService::luasDariNama), tinta dari `pemakaian_tinta`
 * milik mesin ERP terkait (ml/m2), media roll dari `bahan_baku` aktif
 * bertanda roll yang terikat ke mesin ERP tersebut.
 *
 * Batasan yang sama seperti Sublime: hasilnya USULAN. Tidak ada pemotongan
 * stok otomatis dari sini; operator tetap mencatat pemakaian lewat form
 * pemakaian bahan yang sudah ada.
 *
 * Mesin Sublime (F7270) dikecualikan dari daftar umum karena sudah punya
 * kartu khusus "Pemakaian Sublime Hari Ini" dan panel per order jersey.
 */
class PemakaianMesinMonitoringService
{
    /** Bahan roll finishing, bukan media cetak — luas job tidak dipakai ke sini. */
    private const KATA_BUKAN_MEDIA = ['LAMINASI', 'LANYARD', 'SPIRAL'];

    public function __construct(private readonly SublimeMonitoringService $parser) {}

    /** Memo skema per request (hasTable menanyakan information_schema tiap panggilan). */
    private static ?bool $skemaSiap = null;

    private function skemaSiap(): bool
    {
        return self::$skemaSiap ??= Schema::hasTable('monitoring_mesins') && Schema::hasTable('monitoring_events');
    }

    /**
     * Ringkasan satu mesin monitoring pada rentang waktu.
     *
     * @return array{tersedia: bool, mesin: array{id: int, nama: string, tipe: string|null, id_mesin: int|null}|null, job: int, job_terhitung: int, tanpa_dimensi: int, luas_m2: float, kertas: list<array>, tinta: list<array>}
     */
    public function ringkasanMesin(int $monitoringMesinId, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $kosong = [
            'tersedia' => false,
            'mesin' => null,
            'mesin_erp_terikat' => false,
            'tinta_tersedia' => false,
            'job' => 0,
            'job_terhitung' => 0,
            'tanpa_dimensi' => 0,
            'luas_m2' => 0.0,
            'kertas' => [],
            'tinta' => [],
        ];

        if (! $this->skemaSiap()) {
            return $kosong;
        }

        $mesin = DB::table('monitoring_mesins')->where('id', $monitoringMesinId)->first();
        if (! $mesin) {
            return $kosong;
        }

        $hasil = $kosong;
        $hasil['tersedia'] = true;
        $hasil['mesin_erp_terikat'] = isset($mesin->id_mesin) && (int) $mesin->id_mesin > 0;
        $hasil['mesin'] = [
            'id' => (int) $mesin->id,
            'nama' => (string) $mesin->nama_mesin,
            'tipe' => isset($mesin->tipe_mesin) ? (string) $mesin->tipe_mesin : null,
            'id_mesin' => isset($mesin->id_mesin) ? (int) $mesin->id_mesin : null,
        ];

        $events = DB::table('monitoring_events')
            ->where('monitoring_mesin_id', (int) $mesin->id)
            ->where('event', 'completed')
            ->whereBetween('created_at', [$dari, $sampai])
            ->orderBy('id')
            ->get(['id', 'doc_name', 'created_at']);

        $luasTotal = 0.0;
        foreach ($events as $e) {
            $hasil['job']++;
            $luas = $this->parser->luasDariNama((string) ($e->doc_name ?? ''));
            if ($luas === null) {
                $hasil['tanpa_dimensi']++;
                continue;
            }

            $hasil['job_terhitung']++;
            $luasTotal += $luas;
        }

        $luasTotal = round($luasTotal, 4);
        $hasil['luas_m2'] = $luasTotal;

        if ($luasTotal <= 0) {
            return $hasil;
        }

        $idMesinErp = (int) ($hasil['mesin']['id_mesin'] ?? 0);
        if ($idMesinErp <= 0 || ! Schema::hasTable('bahan_baku')) {
            return $hasil;
        }

        // Media roll terikat mesin (mis. TC 110/120cm pada CENTURY STAR).
        // qty = setara roll bila SELURUH luas hari ini memakai bahan itu.
        $hasil['kertas'] = DB::table('bahan_baku as b')
            ->where('b.id_mesin', $idMesinErp)
            ->where('b.status', 'aktif')
            ->where('b.satuan_stok', 'roll')
            ->where('b.nilai_konversi', '>', 0)
            ->where(function ($q) {
                foreach (self::KATA_BUKAN_MEDIA as $kata) {
                    $q->where('b.nama_bahan', 'not like', '%' . $kata . '%')
                        ->where('b.kode_bahan', 'not like', '%' . $kata . '%');
                }
            })
            ->orderBy('b.nama_bahan')
            ->get(['b.id_bahan', 'b.kode_bahan', 'b.nama_bahan', 'b.satuan_stok', 'b.nilai_konversi'])
            ->map(fn ($b) => [
                'id_bahan' => (int) $b->id_bahan,
                'kode_bahan' => (string) $b->kode_bahan,
                'nama_bahan' => (string) $b->nama_bahan,
                'satuan_stok' => (string) $b->satuan_stok,
                'konversi' => (float) $b->nilai_konversi,
                'qty' => round($luasTotal / (float) $b->nilai_konversi, 4),
            ])->all();

        // Tinta/bahan terukur per m2 milik mesin ERP ini (mis. tinta direct
        // print CENTURY STAR 18 ml/m2). Bahan berkualifikasi 0 dilewati —
        // qty tidak boleh jatuh ke nilai ml mentah.
        if (Schema::hasTable('pemakaian_tinta')) {
            $hasil['tinta'] = DB::table('pemakaian_tinta as pt')
                ->join('bahan_baku as b', 'b.id_bahan', '=', 'pt.id_bahan')
                ->where('pt.id_mesin', $idMesinErp)
                ->where('pt.dasar', 'm2')
                ->where('pt.is_active', 1)
                ->where('b.status', 'aktif')
                ->where('b.nilai_konversi', '>', 0)
                ->orderBy('b.nama_bahan')
                ->get(['b.id_bahan', 'b.kode_bahan', 'b.nama_bahan', 'b.satuan_stok', 'b.nilai_konversi', 'pt.pemakaian'])
                ->map(function ($t) use ($luasTotal) {
                    $ml = $luasTotal * (float) $t->pemakaian;
                    $konversi = (float) $t->nilai_konversi;

                    return [
                        'id_bahan' => (int) $t->id_bahan,
                        'kode_bahan' => (string) $t->kode_bahan,
                        'nama_bahan' => (string) $t->nama_bahan,
                        'satuan_stok' => (string) $t->satuan_stok,
                        'ml' => round($ml, 3),
                        'qty' => round($ml / $konversi, 4),
                    ];
                })->all();
            $hasil['tinta_tersedia'] = $hasil['tinta'] !== [];
        }

        return $hasil;
    }

    /**
     * Ringkasan hari ini untuk semua mesin monitoring aktif selain mesin
     * Sublime (yang punya kartu khusus). Urut mengikuti id_mesin ERP.
     *
     * @return list<array>
     */
    public function semuaHariIni(): array
    {
        if (! $this->skemaSiap()) {
            return [];
        }

        // Polling halaman tiap 4 detik per tab: hasil di-cache 20 detik dan
        // di-forget pada setiap event completed (MonitoringCetakAgentController).
        $kunciCache = 'pemakaian-mesin-hari-ini-' . now()->toDateString();

        return Cache::remember($kunciCache, 20, function () {
            // Kecualikan SEMUA mesin berpola Sublime (bukan hanya hasil
            // deteksi pertama): mesin Sublime kedua/terdaftar-ganda tidak
            // boleh muncul di daftar umum DAN kartu khusus sekaligus.
            $idSublimeConfig = (int) (config('monitoring_cetak.sublime_mesin_id') ?? 0);
            $mesinSublime = $this->parser->mesin();

            $dari = now()->startOfDay();
            $sampai = now();

            return DB::table('monitoring_mesins')
                ->where('aktif', true)
                ->where('nama_mesin', 'not like', '%SUBLIME%')
                ->where('nama_mesin', 'not like', '%F7270%')
                ->when($idSublimeConfig > 0, fn ($q) => $q->where('id', '!=', $idSublimeConfig))
                ->when($mesinSublime, fn ($q) => $q->where('id', '!=', (int) $mesinSublime->id))
                ->orderByRaw('id_mesin IS NULL, id_mesin, id')
                ->pluck('id')
                ->map(fn ($id) => $this->ringkasanMesin((int) $id, $dari, $sampai))
                ->filter(fn ($r) => $r['tersedia'])
                ->values()
                ->all();
        });
    }
}
