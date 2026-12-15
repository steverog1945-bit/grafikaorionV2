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
 *   "badur sample 1490 x 2000.pdf" (mm). Satuan eksplisit per sisi
 *   (mm/cm/m termasuk kata penuh "meter"/"millimeter") dipakai bila ada;
 *   tanpa satuan, terbesar >= 400 dianggap mm dan 40–399 dianggap cm.
 *   Pasangan polos kecil (<40) ambigu (versi/jumlah) dan ditolak.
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

    private ?object $mesinCache = null;

    private static ?bool $tabelEventsAda = null;

    private function tabelEventsAda(): bool
    {
        return self::$tabelEventsAda ??= Schema::hasTable('monitoring_events');
    }

    /** Mesin monitoring yang dipakai untuk Sublime (null bila belum terdaftar / nonaktif). */
    public function mesin(): ?object
    {
        if ($this->mesinSudahDicari) {
            return $this->mesinCache;
        }
        $this->mesinSudahDicari = true;

        if (! Schema::hasTable('monitoring_mesins')) {
            return null;
        }

        $id = (int) (config('monitoring_cetak.sublime_mesin_id') ?? 0);
        if ($id > 0) {
            $this->mesinCache = DB::table('monitoring_mesins')
                ->where('id', $id)
                ->where('aktif', true)
                ->first();

            if ($this->mesinCache) {
                return $this->mesinCache;
            }
        }

        foreach (self::POLA_MESIN as $pola) {
            $this->mesinCache = DB::table('monitoring_mesins')
                ->where('nama_mesin', 'like', $pola)
                ->where('aktif', true)
                ->orderBy('id')
                ->first();
            if ($this->mesinCache) {
                return $this->mesinCache;
            }
        }

        // Terakhir: mesin ERP bertipe Sublime yang punya agent terdaftar.
        if (Schema::hasTable('mesin')) {
            $this->mesinCache = DB::table('monitoring_mesins as mm')
                ->join('mesin as m', 'm.id_mesin', '=', 'mm.id_mesin')
                ->where('mm.aktif', true)
                ->where('m.tipe_mesin', 'like', '%sublime%')
                ->orderBy('mm.id')
                ->first(['mm.*']);
        }

        return $this->mesinCache;
    }

    public function tersedia(): bool
    {
        return $this->mesin() !== null && $this->tabelEventsAda();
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

        if (! preg_match('/(\d+(?:\.\d+)?)\s*(millimeter|meter|mm|cm|m)?\s*x\s*(\d+(?:\.\d+)?)\s*(millimeter|meter|mm|cm|m)?/i', $teks, $m)) {
            return null;
        }

        $a = (float) $m[1];
        $b = (float) $m[3];
        $normal = fn (?string $s): string => match (strtolower(trim((string) $s))) {
            '', null => '',
            'millimeter' => 'mm',
            'meter' => 'm',
            default => strtolower(trim((string) $s)),
        };
        $satuanA = $normal($m[2] ?? '');
        $satuanB = $normal($m[4] ?? '');

        $faktorDari = fn (string $satuan): float => match ($satuan) {
            'mm' => 0.001,
            'cm' => 0.01,
            default => 1.0,
        };

        if ($satuanA === '' && $satuanB === '') {
            // Tanpa satuan sama sekali. Nilai kecil polos ambigu (versi,
            // jumlah, nomor) — dulu dianggap meter sehingga "3 x 2"
            // terbaca 6 m2. Hanya rentang masuk-akal operator yang diterima:
            // >= 400 pola mm (1490 x 2000), 40–399 pola cm (150 x 90).
            $terbesar = max($a, $b);
            if ($terbesar >= 400) {
                $satuan = 'mm';
            } elseif ($terbesar >= 40) {
                $satuan = 'cm';
            } else {
                return null;
            }
            $faktorA = $faktorB = $faktorDari($satuan);
        } else {
            // Satuan eksplisit dipakai per sisi; sisi polos mewarisi satuan
            // sisi satunya. "150cm x 900mm" = 1,5 m x 0,9 m (bukan satu
            // faktor dipakai untuk kedua sisi seperti sebelumnya).
            $bersama = $satuanA !== '' ? $satuanA : $satuanB;
            $faktorA = $faktorDari($satuanA !== '' ? $satuanA : $bersama);
            $faktorB = $faktorDari($satuanB !== '' ? $satuanB : $bersama);
        }

        $luas = ($a * $faktorA) * ($b * $faktorB);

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
            'tersedia' => $mesin !== null && $this->tabelEventsAda(),
            'mesin' => $mesin ? [
                'id' => (int) $mesin->id,
                'nama' => (string) $mesin->nama_mesin,
                'id_mesin' => isset($mesin->id_mesin) ? (int) $mesin->id_mesin : null,
            ] : null,
            // Penanda jujur untuk UI: mesin belum terikat mesin ERP, atau
            // tinta memang tidak tersedia — jangan tampilkan sebagai 0.
            'mesin_erp_terikat' => $mesin !== null && isset($mesin->id_mesin) && (int) $mesin->id_mesin > 0,
            'tinta_tersedia' => false,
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
            if (count($hasil['dokumen']) < 5) {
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

        $idMesinErp = isset($mesin->id_mesin) ? (int) $mesin->id_mesin : 0;

        // Kertas Sublime: roll aktif (SUBLIME PAPER) - luas / konversi m2 per
        // roll. Bila mesin monitoring terikat mesin ERP, roll disaring ke
        // bahan milik mesin itu saja (bukan semua roll bernama SUBLIME).
        // qty tiap bahan adalah SETARA bila seluruh luas memakai bahan itu.
        if (Schema::hasTable('bahan_baku')) {
            $hasil['kertas'] = DB::table('bahan_baku as b')
                ->where('b.status', 'aktif')
                ->where(function ($q) {
                    $q->where('b.kode_bahan', 'like', '%SUBLIME%')
                        ->orWhere('b.nama_bahan', 'like', '%SUBLIME%');
                })
                ->where('b.satuan_stok', 'roll')
                ->where('b.nilai_konversi', '>', 0)
                ->when($idMesinErp > 0, fn ($q) => $q->where('b.id_mesin', $idMesinErp))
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
        }

        // Tinta mesin: pemakaian ml/m2 x luas. qty stok = ml / konversi satuan.
        // Bahan berkualifikasi 0 dilewati: dulu qty jatuh ke nilai ml mentah
        // (tampil "20 liter" untuk 20 ml — meleset 1000x saat operator mengisi).
        if ($idMesinErp > 0 && Schema::hasTable('pemakaian_tinta') && Schema::hasTable('bahan_baku')) {
            $tinta = DB::table('pemakaian_tinta as pt')
                ->join('bahan_baku as b', 'b.id_bahan', '=', 'pt.id_bahan')
                ->where('pt.id_mesin', $idMesinErp)
                ->where('pt.dasar', 'm2')
                ->where('pt.is_active', 1)
                ->where('b.status', 'aktif')
                ->where('b.nilai_konversi', '>', 0)
                ->orderBy('b.nama_bahan')
                ->get(['b.id_bahan', 'b.kode_bahan', 'b.nama_bahan', 'b.satuan_stok', 'b.nilai_konversi', 'pt.pemakaian']);

            $hasil['tinta'] = $tinta->map(function ($t) use ($luasTotal) {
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
        $tokenUtuh = $this->tokenOrderUtuh($order);
        $punyaToken = $tokens !== [] || $tokenUtuh !== null;

        // Pencocokan per TOKEN UTUH pada nama berkas (bukan substring bebas):
        // token "star" tidak lagi cocok dengan berkas "start...". Nomor order
        // hanya cocok sebagai chuỗi utuh ternormalisasi, bukan pecahan
        // tanggalnya (semua order di tanggal yang sama dulu berbagi token
        // tanggal "20261215" dan saling cocok).
        $filter = ! $punyaToken ? null : function (string $nama) use ($tokens, $tokenUtuh): bool {
            $rendah = mb_strtolower($nama);

            if ($tokenUtuh !== null) {
                $ternormalisasi = preg_replace('/[^a-z0-9]/', '', $rendah);
                if ($ternormalisasi !== null && str_contains($ternormalisasi, $tokenUtuh)) {
                    return true;
                }
            }

            if ($tokens !== []) {
                $potongan = preg_split('/[^a-z0-9]+/', $rendah) ?: [];
                $himpunan = array_flip($potongan);
                foreach ($tokens as $token) {
                    if (isset($himpunan[$token])) {
                        return true;
                    }
                }
            }

            return false;
        };

        $orderan = $this->ringkasan($dari, $sampai, $filter);
        $semua = $filter === null ? $orderan : $this->ringkasan($dari, $sampai);

        // "Cocok" berarti benar-benar ada job atas nama order ini. Bila tidak
        // ada, field utama order TETAP hasil saringan (0 job) — total mesin
        // hanya hidup di sub-array `semua` sebagai pembanding dan tidak
        // pernah menjadi angka utama panel maupun bahan isian form. Dulu
        // total mesin menimpa field utama sehingga operator bisa mencatat
        // pemakaian order lain ke order ini tanpa sadar.
        $adaJobOrder = $punyaToken && $orderan['job'] > 0;

        $orderan['cocok_nama'] = $adaJobOrder;
        $orderan['token'] = $tokens;
        $orderan['token_order'] = $tokenUtuh;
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
     * Awal jendela produksi: awal siklus produksi yang SEDANG berjalan.
     * Transisi ke "proses" membuka siklus; transisi keluar dari "proses"
     * menutupnya — jadi order yang diproses ulang memakai siklus terakhir,
     * bukan proses pertama yang pernah ada.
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

        $mulaiSiklus = null;
        foreach ($logs as $log) {
            $nilai = json_decode((string) $log->new_values, true);
            if (! is_array($nilai) || ! array_key_exists('status', $nilai)) {
                continue;
            }
            if ($nilai['status'] === 'proses') {
                $mulaiSiklus ??= Carbon::parse($log->created_at);
            } else {
                $mulaiSiklus = null;
            }
        }

        return $mulaiSiklus ?? $created;
    }

    /**
     * Token nama dari konsumen/tim yang mungkin muncul utuh di nama berkas
     * cetak. Token pendek dan token numerik murni (tanggal/angka) dibuang:
     * pecahan nomor order seperti "20261215" dulu mencocokkan semua berkas
     * pada tanggal yang sama. Nomor order dicocokkan terpisah sebagai
     * token utuh ternormalisasi (tokenOrderUtuh).
     *
     * @return list<string>
     */
    private function tokenOrder(JerseyOrder $order): array
    {
        $sumber = array_filter([
            (string) ($order->konsumen->nama_konsumen ?? $order->customer_name ?? ''),
            (string) ($order->team_name ?? ''),
        ]);

        $tokens = [];
        foreach ($sumber as $teks) {
            foreach (preg_split('/[^a-z0-9]+/i', mb_strtolower($teks)) ?: [] as $token) {
                if (mb_strlen($token) >= 4 && preg_match('/[a-z]/', $token)) {
                    $tokens[$token] = true;
                }
            }
        }

        return array_keys($tokens);
    }

    /** Nomor order utuh ternormalisasi (tanpa pemisah), mis. "jo20261215001". */
    private function tokenOrderUtuh(JerseyOrder $order): ?string
    {
        $norm = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) ($order->order_number ?? ''))));

        return ($norm !== null && mb_strlen($norm) >= 6) ? $norm : null;
    }
}
