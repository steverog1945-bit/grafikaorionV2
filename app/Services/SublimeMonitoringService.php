<?php

namespace App\Services;

use App\Models\JerseyOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pemakaian Sublime Paper & Tinta Sublime dari data Monitoring Cetak.
 *
 * Sumber angka (bukan tebakan operator):
 * - `monitoring_events` mesin Sublime (default ESPON F7270): event
 *   `completed` = satu lembar/gambar selesai dicetak.
 * - Luas per job dibaca dari nama dokumen yang dikirim ke RIP. Operator
 *   produksi sudah menamai berkasnya dengan ukuran, mis.
 *   "madura koveksi 150 x 90 paper sublime.pdf" (cm) atau
 *   "badur sample 1490 x 2000.pdf" (mm). Satuan eksplisit (mm/cm/m) dipakai
 *   bila ada; tanpa satuan, nilai >= 400 dianggap mm, <= 10 dianggap meter,
 *   selebihnya cm.
 * - Tinta: `pemakaian_tinta` mesin tersebut (ml per m2 per warna) dikali luas.
 * - Kertas: luas dibagi `bahan_baku.nilai_konversi` (m2 per roll).
 *
 * Semua hasil di sini adalah **usulan/referensi**: satu mesin bisa mencetak
 * beberapa order pada periode yang sama and nama berkas tidak selalu
 * menyebut order. Karena itu angka tidak pernah otomatis memotong stok -
 * operator mengonfirmasi lewat form pemakaian (sumber = monitoring-cetak).
 */
class SublimeMonitoringService
{
    /** Kata kunci mesin Sublime bila config tidak diisi. */
    private const POLA_MESIN = ['%F7270%', '%SUBLIME%'];

    private bool $mesinSudahDicari = false;

    private ?object $mesin = null;

    /** Mesin monitoring yang dipakai untuk Sublime (null bila belum terdaftar). */
    public function mesin(): ?object
    {
        if ($this->mesinSudahDicari) {
            return $this->mesin;
        }
        $this->mesinSudahDicari = true;

        if (! Schema::hasTable('monitoring_mesins')) {
            return null;
        }

        $id = (int) (config('monitoring_cetak.sublime_mesin_id') ?? 0);
        if ($id > 0) {
            $this->mesin = DB::table('monitoring_mesins')->where('id', $id)->first();

            if ($this->mesin) {
                return $this->mesin;
            }
        }

        foreach (self::POLA_MESIN as $pola) {
            $this->mesin = DB::table('monitoring_mesins')->where('nama_mesin', 'like', $pola)->orderBy('id')->first();
            if ($this->mesin) {
                return $this->mesin;
            }
        }

        // Terakhir: mesin ERP bertipe Sublime yang punya agent terdaftar.
        if (Schema::hasTable('mesin')) {
            $this->mesin = DB::table('monitoring_mesins as mm')
                ->join('mesin as m', 'm.id_mesin', '=', 'mm.id_mesin')
                ->where('m.tipe_mesin', 'like', '%sublime%')
                ->orderBy('mm.id')
                ->first(['mm.*']);
        }

        return $this->mesin;
    }

    public function tersedia(): bool
    {
        return $this->mesin() !== null && Schema::hasTable('monitoring_events');
    }

    /**
     * Luas (m2) dari nama dokumen cetak. Null bila tidak ada pasangan ukuran
     * yang masuk akal.
     */
    public function luasDariNama(?string $docName): ?float
    {
        if ($docName === null || trim($docName) === '') {
            return null;
        }

        $teks = str_replace(['×', '✕'], 'x', $docName);
        $teks = str_replace(',', '.', $teks);

        if (! preg_match('/(\d+(?:\.\d+)?)\s*(mm|cm|m)?\s*x\s*(\d+(?:\.\d+)?)\s*(mm|cm|m)?/i', $teks, $m)) {
            return null;
        }

        $a = (float) $m[1];
        $b = (float) $m[3];
        $satuanA = strtolower($m[2] ?? '');
        $satuanB = strtolower($m[4] ?? '');
        $satuan = $satuanA !== '' ? $satuanA : $satuanB;

        if ($satuan === '') {
            $terbesar = max($a, $b);
            $satuan = $terbesar >= 400 ? 'mm' : ($terbesar <= 10 ? 'm' : 'cm');
        }

        $faktor = match ($satuan) {
            'mm' => 0.001,
            'cm' => 0.01,
            default => 1.0,
        };

        $luas = ($a * $faktor) * ($b * $faktor);

        // Batas kewajaran: 0,01 m2 s.d. 500 m2 per job. Di luar itu
        // kemungkinan besar angka di nama berkas bukan ukuran cetak
        // (mis. versi, jumlah, nomor halaman) - jangan dipakai.
        if ($luas < 0.01 || $luas > 500) {
            return null;
        }

        return round($luas, 4);
    }

    /**
     * Ringkasan pemakaian mesin Sublime pada rentang waktu.
     *
     * @param  callable(string):bool|null  $filterNama  filter doc_name (untuk per order)
     */
    public function ringkasan(CarbonInterface $dari, CarbonInterface $sampai, ?callable $filterNama = null): array
    {
        $mesin = $this->mesin();
        $hasil = [
            'tersedia' => $mesin !== null && Schema::hasTable('monitoring_events'),
            'mesin' => $mesin ? [
                'id' => (int) $mesin->id,
                'nama' => (string) $mesin->nama_mesin,
                'id_mesin' => isset($mesin->id_mesin) ? (int) $mesin->id_mesin : null,
            ] : null,
            'dari' => Carbon::instance($dari instanceof \DateTimeInterface ? $dari : now())->toIso8601String(),
            'sampai' => Carbon::instance($sampai instanceof \DateTimeInterface ? $sampai : now())->toIso8601String(),
            'job' => 0,
            'job_terhitung' => 0,
            'luas_m2' => 0.0,
            'tanpa_dimensi' => 0,
            'kertas' => [],
            'tinta' => [],
            'dokumen' => [],
        ];

        if (! $hasil['tersedia']) {
            return $hasil;
        }

        $events = DB::table('monitoring_events')
            ->where('monitoring_mesin_id', (int) $mesin->id)
            ->where('event', 'completed')
            ->whereBetween('created_at', [$dari, $sampai])
            ->orderBy('id')
            ->get(['id', 'doc_name', 'created_at']);

        $luasTotal = 0.0;
        foreach ($events as $e) {
            $nama = (string) ($e->doc_name ?? '');
            if ($filterNama && ! $filterNama($nama)) {
                continue;
            }

            $hasil['job']++;
            $luas = $this->luasDariNama($nama);
            if ($luas === null) {
                $hasil['tanpa_dimensi']++;
                continue;
            }

            $hasil['job_terhitung']++;
            $luasTotal += $luas;
            if (count($hasil['dokumen']) < 20) {
                $hasil['dokumen'][] = [
                    'doc_name' => $nama,
                    'luas_m2' => $luas,
                    'created_at' => (string) $e->created_at,
                ];
            }
        }

        $luasTotal = round($luasTotal, 4);
        $hasil['luas_m2'] = $luasTotal;

        if ($luasTotal <= 0) {
            return $hasil;
        }

        // Kertas Sublime: roll aktif (SUBLIME PAPER) - luas / konversi m2 per roll.
        $hasil['kertas'] = DB::table('bahan_baku')
            ->where('status', 'aktif')
            ->where(function ($q) {
                $q->where('kode_bahan', 'like', '%SUBLIME%')
                    ->orWhere('nama_bahan', 'like', '%SUBLIME%');
            })
            ->where('satuan_stok', 'roll')
            ->where('nilai_konversi', '>', 0)
            ->orderBy('nama_bahan')
            ->get(['id_bahan', 'kode_bahan', 'nama_bahan', 'satuan_stok', 'nilai_konversi'])
            ->map(fn ($b) => [
                'id_bahan' => (int) $b->id_bahan,
                'kode_bahan' => (string) $b->kode_bahan,
                'nama_bahan' => (string) $b->nama_bahan,
                'satuan_stok' => (string) $b->satuan_stok,
                'konversi' => (float) $b->nilai_konversi,
                'qty' => round($luasTotal / (float) $b->nilai_konversi, 4),
            ])->all();

        // Tinta mesin: pemakaian ml/m2 x luas. qty stok = ml / konversi satuan.
        $idMesinErp = isset($mesin->id_mesin) ? (int) $mesin->id_mesin : 0;
        if ($idMesinErp > 0 && Schema::hasTable('pemakaian_tinta')) {
            $tinta = DB::table('pemakaian_tinta as pt')
                ->join('bahan_baku as b', 'b.id_bahan', '=', 'pt.id_bahan')
                ->where('pt.id_mesin', $idMesinErp)
                ->where('pt.dasar', 'm2')
                ->where('pt.is_active', 1)
                ->where('b.status', 'aktif')
                ->orderBy('b.nama_bahan')
                ->get(['b.id_bahan', 'b.kode_bahan', 'b.nama_bahan', 'b.satuan_stok', 'b.nilai_konversi', 'pt.pemakaian']);

            $hasil['tinta'] = $tinta->map(function ($t) use ($luasTotal) {
                $ml = $luasTotal * (float) $t->pemakaian;
                $konversi = (float) $t->nilai_konversi;
                $qty = $konversi > 0 ? $ml / $konversi : $ml;

                return [
                    'id_bahan' => (int) $t->id_bahan,
                    'kode_bahan' => (string) $t->kode_bahan,
                    'nama_bahan' => (string) $t->nama_bahan,
                    'satuan_stok' => (string) $t->satuan_stok,
                    'ml' => round($ml, 3),
                    'qty' => round($qty, 4),
                ];
            })->all();
        }

        return $hasil;
    }

    /**
     * Ringkasan untuk SATU order: memakai jendela produksi order (sejak status
     * menjadi "proses", atau sejak order dibuat) dan menyaring job yang nama
     * berkasnya menyebut konsumen/tim/nomor order. Ringkasan seluruh mesin
     * pada jendela yang sama ikut dikirim sebagai pembanding.
     */
    public function untukOrder(JerseyOrder $order): array
    {
        $dari = $this->mulaiProduksi($order);
        $sampai = now();

        $tokens = $this->tokenOrder($order);
        $filter = $tokens === [] ? null : function (string $nama) use ($tokens): bool {
            $nama = mb_strtolower($nama);
            foreach ($tokens as $token) {
                if (mb_strpos($nama, $token) !== false) {
                    return true;
                }
            }

            return false;
        };

        $orderan = $this->ringkasan($dari, $sampai, $filter);
        $semua = $filter === null ? $orderan : $this->ringkasan($dari, $sampai);

        // "Cocok" berarti benar-benar ada job atas nama order ini, bukan
        // sekadar token nama tersedia. Saat nama tidak ditemukan pada berkas
        // cetak, panel menampilkan TOTAL MESIN (bukan nol yang tidak berguna),
        // dengan penanda jelas bahwa itu bukan alokasi order ini.
        $adaJobOrder = $tokens !== [] && $orderan['job'] > 0;
        if (! $adaJobOrder) {
            $orderan = $semua;
        }

        $orderan['cocok_nama'] = $adaJobOrder;
        $orderan['token'] = $tokens;
        $orderan['semua'] = [
            'luas_m2' => $semua['luas_m2'],
            'job' => $semua['job'],
            'job_terhitung' => $semua['job_terhitung'],
            'tanpa_dimensi' => $semua['tanpa_dimensi'],
        ];

        // Jendela order belum berisi job sama sekali (mis. order baru dibuat,
        // mesin belum mencetak). Panel jangan terlihat "mati": sertakan
        // aktivitas mesin 7 hari terakhir sebagai pembanding bahwa feed hidup.
        $orderan['pembanding_7hari'] = null;
        if ($orderan['job'] === 0) {
            $minggu = $this->ringkasan(now()->subDays(7), $sampai);
            $orderan['pembanding_7hari'] = [
                'job' => $minggu['job'],
                'job_terhitung' => $minggu['job_terhitung'],
                'luas_m2' => $minggu['luas_m2'],
                'tanpa_dimensi' => $minggu['tanpa_dimensi'],
            ];
        }

        return $orderan;
    }

    /**
     * Awal jendela produksi: audit log terakhir yang mengubah status order
     * menjadi "proses" (dipilih yang paling awal pada siklus produksi
     * berjalan), atau created_at order bila belum pernah diproses.
     */
    private function mulaiProduksi(JerseyOrder $order): CarbonInterface
    {
        $created = $order->created_at ? Carbon::parse($order->created_at) : now();

        if (! Schema::hasTable('audit_logs')) {
            return $created;
        }

        $logs = DB::table('audit_logs')
            ->where('auditable_type', JerseyOrder::class)
            ->where('auditable_id', $order->id)
            ->where('event', 'updated')
            ->orderBy('id')
            ->get(['new_values', 'created_at']);

        foreach ($logs as $log) {
            $nilai = json_decode((string) $log->new_values, true);
            if (is_array($nilai) && ($nilai['status'] ?? null) === 'proses') {
                return Carbon::parse($log->created_at);
            }
        }

        return $created;
    }

    /**
     * Token nama yang mungkin muncul di nama berkas cetak: nama konsumen,
     * tim, dan nomor order. Token pendek dibuang supaya "FC"/"Tim" tidak
     * mencocokkan berkas sembarang.
     *
     * @return list<string>
     */
    private function tokenOrder(JerseyOrder $order): array
    {
        $sumber = array_filter([
            (string) ($order->konsumen->nama_konsumen ?? $order->customer_name ?? ''),
            (string) ($order->team_name ?? ''),
            (string) ($order->order_number ?? ''),
        ]);

        $tokens = [];
        foreach ($sumber as $teks) {
            foreach (preg_split('/[^a-z0-9]+/i', mb_strtolower($teks)) ?: [] as $token) {
                if (mb_strlen($token) >= 4) {
                    $tokens[$token] = true;
                }
            }
        }

        return array_keys($tokens);
    }
}
