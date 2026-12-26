<?php

namespace App\Http\Controllers;

use App\Models\BahanBaku;
use App\Models\Kategori;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Enums\StatusPembayaran;
use App\Enums\StatusSpk;

class LaporanController extends Controller
{
    /**
     * Laporan Kebocoran Tagihan (rekonsiliasi berkas-vs-nota, read-only):
     * sebutan pekerjaan/finishing di teks bebas (nama file, catatan) yang
     * TIDAK tertagih di nota = pekerjaan berjalan tanpa masuk tagihan.
     *
     * Sumber: RekonsiliasiNotaService::perNota() per nota dalam rentang
     * (baca-saja, mirip loop di command `berkas:rekonsiliasi`), ditambah
     * temuan audit AI yang tersimpan di nota_audit_ai. Tidak menyimpan
     * apa pun - setiap buka laporan memindai ulang rentang yang dipilih.
     */
    public function kebocoranTagihan(Request $request)
    {
        // Rentang dikawal RentangTanggal (format rusak -> fallback default,
        // lebar maks 366 hari) - dulu dibatasi manual 92 hari di bawah, kini
        // seragam dengan laporan lain.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->subDays(30)->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $dari = \Carbon\Carbon::parse($tglDari);
        $sampai = \Carbon\Carbon::parse($tglSampai);

        $notas = DB::table('transaksi')
            ->leftJoin('konsumen', 'konsumen.id_konsumen', '=', 'transaksi.id_konsumen')
            ->where('transaksi.tgl_order', '>=', $dari->format('Y-m-d') . ' 00:00:00')
            ->where('transaksi.tgl_order', '<', $sampai->copy()->addDay()->format('Y-m-d') . ' 00:00:00')
            ->orderByDesc('transaksi.tgl_order')
            ->get([
                'transaksi.id_transaksi', 'transaksi.nomor_nota', 'transaksi.tgl_order',
                'transaksi.status_nota', 'konsumen.nama_konsumen',
            ]);

        $grup = [];
        $jumlahNotaBermasalah = 0;
        $jumlahTemuan = 0;
        foreach ($notas as $nota) {
            $temuan = \App\Services\RekonsiliasiNotaService::perNota((int) $nota->id_transaksi);
            if ($temuan === []) {
                continue;
            }
            $grup[] = ['nota' => $nota, 'temuan' => $temuan];
            $jumlahNotaBermasalah++;
            $jumlahTemuan += count($temuan);
        }

        // Temuan audit AI tersimpan (dari command `nota:audit-ai`), rentang
        // yang sama - advisory, tampil terpisah dari temuan deterministik.
        $temuanAi = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('nota_audit_ai')) {
            $temuanAi = DB::table('nota_audit_ai')
                ->join('transaksi', 'transaksi.id_transaksi', '=', 'nota_audit_ai.id_transaksi')
                ->leftJoin('konsumen', 'konsumen.id_konsumen', '=', 'transaksi.id_konsumen')
                ->where('transaksi.tgl_order', '>=', $dari->format('Y-m-d') . ' 00:00:00')
                ->where('transaksi.tgl_order', '<', $sampai->copy()->addDay()->format('Y-m-d') . ' 00:00:00')
                ->orderByDesc('nota_audit_ai.id_nota_audit_ai')
                ->get([
                    'nota_audit_ai.*', 'transaksi.nomor_nota', 'transaksi.tgl_order', 'konsumen.nama_konsumen',
                ]);
        }

        return view('laporan.kebocoran-tagihan', [
            'dari' => $dari, 'sampai' => $sampai,
            'grup' => $grup, 'temuanAi' => $temuanAi,
            'jumlahNotaDiperiksa' => $notas->count(),
            'jumlahNotaBermasalah' => $jumlahNotaBermasalah,
            'jumlahTemuan' => $jumlahTemuan,
        ]);
    }

    /**
     * Template pesan WA bawaan untuk tombol "Kirim WA Tagihan" di Laporan
     * Piutang. Placeholder: {nama} {nota} {tanggal} {total} {status} {sisa} {wa}.
     * Operator bisa mengganti lewat editor template di halaman yang sama;
     * NULL = pakai ini.
     */
    private const WA_TEMPLATE_DEFAULT = "Halo {nama}, ini Orion Grafika.\nMengingatkan nota {nota} ({tanggal}) sebesar Rp {total} masih berstatus {status}.\nMohon konfirmasi pembayarannya. Terima kasih.";

    /** Normalisasi nomor WA Indonesia: 08xx / +62 / spasi / tanda baca -> 62xxx */
    private function nomorWa(?string $telepon): ?string
    {
        $s = preg_replace('/\D+/', '', (string) $telepon);
        if ($s === '') {
            return null;
        }
        if (substr($s, 0, 3) === '620') {
            $s = '62' . substr($s, 3);
        } elseif (substr($s, 0, 1) === '0') {
            $s = '62' . substr($s, 1);
        } elseif (substr($s, 0, 2) !== '62') {
            $s = '62' . $s;
        }
        return strlen($s) >= 10 && strlen($s) <= 16 ? $s : null;
    }

    /** Pesan WA dari template + data nota ({nama} {nota} {tanggal} {total} {status} {sisa} {wa}) */
    private function isiPesanWa(object $t, string $template): string
    {
        return strtr($template, [
            '{nama}' => (string) ($t->nama_konsumen ?? 'Pelanggan'),
            '{nota}' => (string) $t->nomor_nota,
            '{tanggal}' => \Carbon\Carbon::parse($t->tgl_order)->translatedFormat('d M Y'),
            '{total}' => number_format((float) $t->total_bayar, 0, ',', '.'),
            '{status}' => (string) ($t->status_pembayaran ?? StatusPembayaran::BelumBayar->value),
            '{sisa}' => number_format(max(0, (float) $t->total_bayar - (float) $t->total_dibayar), 0, ',', '.'),
            '{wa}' => (string) (\App\Models\AppSetting::current()->telepon ?? ''),
        ]);
    }

    /**
     * Jumlah baris per halaman saat cetak diatur oleh
     * Controller::perHalamanLaporan() (print=1 => full data).
     *
     * Laporan Rekap Transaksi Order - baca langsung dari transaksi, tidak ada
     * tabel rekap terpisah supaya tidak mungkin selisih dengan data aslinya.
     */
    public function order(Request $request)
    {
        $query = DB::table('transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->join('golongan_konsumen', 'konsumen.id_golongan', '=', 'golongan_konsumen.id_golongan')
            ->leftJoin('users', 'transaksi.id_user_kasir', '=', 'users.id_user')
            ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
            ->select(
                'transaksi.id_transaksi',
                'transaksi.nomor_nota',
                'transaksi.no_po',
                'transaksi.tipe_order',
                'transaksi.tgl_order',
                'transaksi.created_at',
                'transaksi.total_bayar',
                'transaksi.status_pembayaran',
                'transaksi.status_nota',
                'transaksi.metode_pembayaran',
                'konsumen.nama_konsumen',
                'golongan_konsumen.nama_golongan',
                DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_operator')
            )
            // Piutang RIIL per nota = total_bayar dikurangi yang sudah
            // dibayar (pembayaran_riwayat) - sebelumnya resume "Total
            // Piutang" memakai total_bayar PENUH untuk nota berstatus
            // bukan Lunas, jadi overstate untuk nota yang sudah DP
            // sebagian. Kolom ini dipakai baik di tabel maupun resume.
            ->selectSub(function ($q) {
                $q->from('pembayaran_riwayat')
                    ->selectRaw('COALESCE(SUM(nominal), 0)')
                    ->whereNull('voided_at')
                    ->whereColumn('pembayaran_riwayat.id_transaksi', 'transaksi.id_transaksi');
            }, 'total_dibayar');

        // Default rekap HARI INI SAJA - berlaku sama di semua laporan,
        // supaya begitu dibuka langsung menampilkan pergerakan hari itu
        // tanpa perlu isi filter dulu.
        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $query->where('transaksi.tgl_order', '>=', $tglDari . ' 00:00:00')
              ->where('transaksi.tgl_order', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('status_pembayaran')) {
            $query->where('transaksi.status_pembayaran', $request->status_pembayaran);
        }
        if ($request->filled('id_golongan')) {
            $query->where('konsumen.id_golongan', $request->id_golongan);
        }
        // Sebelumnya text-input dicocokkan LIKE ke nama_konsumen (rawan
        // typo/salah pilih kalau nama mirip) - diganti pilih pasti lewat
        // id_konsumen dari dropdown Select2 (live search) di baris ini.
        if ($request->filled('id_konsumen')) {
            $query->where('transaksi.id_konsumen', $request->id_konsumen);
        }

        // Resume dihitung dari query YANG SAMA (sebelum pagination) supaya konsisten dengan filter.
        // Nota yang sudah dibatalkan tetap ditampilkan di listing (untuk jejak
        // audit, ditandai badge Dibatalkan) tapi dikeluarkan dari resume angka
        // supaya total transaksi/piutang tidak ikut menghitung order yang
        // sudah batal.
        $resumeQuery = (clone $query)->where('transaksi.status_nota', '!=', 'Dibatalkan');
        $jumlahTransaksi = $resumeQuery->count();
        $totalTransaksi = (clone $resumeQuery)->sum('transaksi.total_bayar');
        $totalPiutang = (clone $resumeQuery)
            ->where('transaksi.status_pembayaran', '!=', 'Lunas')
            ->get()
            ->sum(fn ($t) => max(0, $t->total_bayar - $t->total_dibayar));

        // Breakdown per Divisi/Mesin (proxy kategori - lihat catatan di
        // laporan.order.blade.php, tabel produk tidak punya kolom
        // kategori) - biaya cetak/design/finishing dijumlah dari
        // transaksi_detail, DIBATASI ke nota yang sama persis dengan hasil
        // filter resume di atas supaya kedua bagian laporan selalu sinkron.
        $idNotaSesuaiFilter = (clone $resumeQuery)->pluck('transaksi.id_transaksi');
        $breakdownDivisi = DB::table('transaksi_detail')
            ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->whereIn('transaksi_detail.id_transaksi', $idNotaSesuaiFilter)
            // Baris Batal tidak dihitung - sama dengan rumus total nota di
            // Kasir (prosesBayar/bayarForm mengecualikan Batal), supaya
            // breakdown tidak melebihi total tagihan nota yang ada barisnya.
            ->where('transaksi_detail.status_spk', '!=', 'Batal')
            ->select(
                DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya') as divisi"),
                DB::raw('SUM(transaksi_detail.biaya_cetak) as total_biaya_cetak'),
                DB::raw('SUM(transaksi_detail.biaya_desain) as total_biaya_desain'),
                DB::raw('SUM(transaksi_detail.biaya_finishing) as total_biaya_finishing')
            )
            ->groupBy(DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya')"))
            ->orderByDesc(DB::raw('SUM(transaksi_detail.biaya_cetak)'))
            ->get();

        // Rincian per PRODUK di dalam tiap divisi (bukan cuma total per
        // divisi) - dipakai laporan cetak supaya rinciannya selengkap
        // referensi (tiap divisi jadi tabel produk tersendiri, sama
        // seperti pola "Ringkasan per Divisi" di Laporan Produksi).
        // DIBATASI ke nota yang sama persis dengan filter resume, sama
        // seperti breakdownDivisi.
        $breakdownProdukMentah = DB::table('transaksi_detail')
            ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('jasa', 'transaksi_detail.id_jasa', '=', 'jasa.id_jasa')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->whereIn('transaksi_detail.id_transaksi', $idNotaSesuaiFilter)
            // Baris Batal tidak dihitung - konsisten dengan breakdownDivisi
            // di atas & rumus total nota Kasir.
            ->where('transaksi_detail.status_spk', '!=', 'Batal')
            ->select(
                DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya') as divisi"),
                DB::raw("COALESCE(produk.nama_produk, jasa.nama_jasa, '-') as produk"),
                DB::raw('COUNT(DISTINCT transaksi_detail.id_transaksi) as jml_nota'),
                DB::raw('SUM(transaksi_detail.qty) as total_qty'),
                DB::raw('SUM(transaksi_detail.subtotal) as total_subtotal')
            )
            ->groupBy(DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya')"), DB::raw("COALESCE(produk.nama_produk, jasa.nama_jasa, '-')"))
            ->orderBy('produk')
            ->get();
        $breakdownProduk = $breakdownProdukMentah
            ->groupBy('divisi')
            ->sortKeys();

        // Paginasi lebih kecil dari laporan lain (10, bukan 20) - tiap nota
        // sekarang tampil sebagai blok PENUH (header + tabel item + total),
        // bukan satu baris ringkas, supaya satu halaman tidak kepanjangan.
        $data = $query->orderByDesc('transaksi.tgl_order')->paginate($this->perHalamanLaporan())->withQueryString();

        // Detail item per nota - HANYA untuk nota di halaman yang sedang
        // tampil (bukan seluruh hasil filter) supaya query tetap ringan.
        // SELALU ditampilkan penuh (bukan lagi expand/collapse) sesuai
        // permintaan user - rincian konsumen & item pesanan harus langsung
        // terlihat semua tanpa perlu klik.
        $idNotaHalamanIni = collect($data->items())->pluck('id_transaksi');
        $itemPerNota = DB::table('transaksi_detail')
            ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('jasa', 'transaksi_detail.id_jasa', '=', 'jasa.id_jasa')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->whereIn('transaksi_detail.id_transaksi', $idNotaHalamanIni)
            ->select('transaksi_detail.*', 'produk.nama_produk', 'jasa.nama_jasa', 'mesin.nama_mesin as divisi')
            ->orderBy('transaksi_detail.id_detail')
            ->get()
            ->groupBy('id_transaksi');

        // Rincian inputan finishing (dimensi potong/media, ukuran & jumlah
        // keping jahit, satuan) untuk item pada halaman ini saja - permintaan
        // owner: detail transaksi harus menampilkan semua inputan operator.
        $finishingItems = \App\Services\FinishingItemService::untukDetail(
            $itemPerNota->flatten(1)->pluck('id_detail')->all()
        );

        $golongan = DB::table('golongan_konsumen')->orderBy('nama_golongan')->get();
        // Filter konsumen = select2 AJAX; server hanya merender konsumen yang
        // sedang terpilih di URL (supaya namanya tampil), sisanya via search.
        $konsumenAwal = request()->filled('id_konsumen')
            ? DB::table('konsumen')->where('id_konsumen', (int) request('id_konsumen'))->get(['id_konsumen', 'nama_konsumen', 'telepon'])
            : collect();

        return view('laporan.order', compact(
            'data', 'golongan', 'konsumenAwal', 'jumlahTransaksi', 'totalTransaksi', 'totalPiutang', 'breakdownDivisi', 'breakdownProduk', 'itemPerNota', 'finishingItems',
            'tglDari', 'tglSampai'
        ));
    }

    /**
     * Laporan Produksi - gabungan ringkasan per divisi/produk (sesuai kebutuhan
     * rekap produk) dan detail per SPK (sesuai kebutuhan laporan produksi),
     * karena keduanya membaca baris transaksi_detail yang persis sama, hanya
     * beda cara mengelompokkannya.
     */
    public function produksi(Request $request)
    {
        $base = DB::table('transaksi_detail')
            ->join('transaksi', 'transaksi_detail.id_transaksi', '=', 'transaksi.id_transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->join('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->leftJoin('users', 'transaksi.id_user_kasir', '=', 'users.id_user')
            ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan');

        // Default rekap HARI INI SAJA (bukan lagi seluruh riwayat) - berlaku
        // sama di semua laporan, supaya begitu dibuka langsung menampilkan
        // pergerakan hari itu tanpa perlu isi filter dulu.
        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $base->where('transaksi.tgl_order', '>=', $tglDari . ' 00:00:00')
             ->where('transaksi.tgl_order', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('id_mesin')) {
            $base->where('produk.id_mesin', $request->id_mesin);
        }
        if ($request->filled('status_spk')) {
            // Diterapkan ke $base (sebelum di-clone) supaya ringkasan dan
            // detail SELALU menghitung dari himpunan baris yang sama persis.
            // Sebelumnya filter ini hanya ditempel ke $detailQuery di bawah,
            // jadi kartu "Ringkasan per Divisi & Produk" (termasu total
            // keseluruhannya) tetap menghitung SEMUA status walau user sudah
            // memfilter status di halaman yang sama - laporan yang dicetak
            // jadi tidak sinkron antara ringkasan dan detailnya sendiri.
            $base->where('transaksi_detail.status_spk', $request->status_spk);
        }

        // --- RINGKASAN PER DIVISI & PRODUK ---
        // m2 HANYA dihitung untuk produk metode_hitung='ukuran' (outdoor/
        // area, harga dari panjang x lebar) - produk metode 'quantity'
        // (harga per pcs) tidak punya makna luas, dibiarkan 0.
        //
        // PENTING: m2 SENGAJA TIDAK dijumlahkan lintas divisi jadi satu
        // angka gabungan (permintaan eksplisit user, mengacu ke referensi -
        // tiap divisi/kategori di sana selalu tampil sebagai bagian/blok
        // SENDIRI dengan totalnya masing-masing, tidak pernah digabung jadi
        // satu total besar lintas divisi yang unitnya beda-beda). Baris
        // mentah dikelompokkan PER DIVISI di PHP (bukan cuma di-flatten)
        // supaya tiap divisi punya subtotalnya sendiri di view.
        // Ringkasan hanya pekerjaan yang berlaku: nota dibatalkan dan SPK Batal tidak dihitung (kecuali yang
        // difilter memang status Batal). Detail di bawah tetap menampilkannya sebagai jejak.
        $ringkasanQuery = (clone $base)->where('transaksi.status_nota', '!=', 'Dibatalkan');
        if ($request->status_spk !== StatusSpk::Batal->value) {
            $ringkasanQuery->where('transaksi_detail.status_spk', '!=', 'Batal');
        }
        $ringkasanMentah = $ringkasanQuery
            ->select(
                'mesin.nama_mesin as divisi',
                'produk.nama_produk',
                'produk.metode_hitung',
                DB::raw('COUNT(DISTINCT transaksi_detail.id_transaksi) as total_transaksi'),
                DB::raw('SUM(transaksi_detail.qty) as total_order'),
                DB::raw('SUM(COALESCE(transaksi_detail.qty_cetak, 0)) as total_cetak'),
                DB::raw("SUM(CASE WHEN produk.metode_hitung = 'ukuran' THEN (transaksi_detail.p_ukuran * transaksi_detail.l_ukuran / 10000) * transaksi_detail.qty ELSE 0 END) as total_m2_order"),
                DB::raw("SUM(CASE WHEN produk.metode_hitung = 'ukuran' THEN (transaksi_detail.p_ukuran * transaksi_detail.l_ukuran / 10000) * COALESCE(transaksi_detail.qty_cetak, 0) ELSE 0 END) as total_m2_cetak")
            )
            ->groupBy('mesin.nama_mesin', 'produk.nama_produk', 'produk.metode_hitung')
            ->orderBy('produk.nama_produk')
            ->get();

        $ringkasanPerDivisi = $ringkasanMentah
            ->groupBy(fn ($r) => $r->divisi ?? 'Lainnya')
            ->sortKeys()
            ->map(fn ($baris, $namaDivisi) => (object) [
                'divisi' => $namaDivisi,
                'baris' => $baris,
                // Subtotal divisi ini SAJA - qty pcs dan m2 dipisah (bukan
                // dijumlah jadi satu angka) karena satuannya beda.
                'subtotal_qty_order_pcs' => $baris->where('metode_hitung', '!=', 'ukuran')->sum('total_order'),
                'subtotal_qty_cetak_pcs' => $baris->where('metode_hitung', '!=', 'ukuran')->sum('total_cetak'),
                'subtotal_m2_order' => $baris->where('metode_hitung', 'ukuran')->sum('total_m2_order'),
                'subtotal_m2_cetak' => $baris->where('metode_hitung', 'ukuran')->sum('total_m2_cetak'),
            ]);

        // Total keseluruhan LAPORAN (jumlah nota &amp; qty pesanan) tetap
        // ditampilkan di resume atas - ini beda dari m2, memang lazim
        // dijumlahkan lintas divisi (sama seperti "Jumlah Transaksi" di
        // Laporan Order), karena satuannya konsisten (pcs/nota).
        $totalOrderKeseluruhan = $ringkasanMentah->sum('total_order');
        $totalCetakKeseluruhan = $ringkasanMentah->sum('total_cetak');

        // --- DETAIL PER SPK (status_spk sudah diterapkan di $base di atas) ---
        $detail = (clone $base)
            ->select(
                'transaksi_detail.id_detail',
                'transaksi_detail.nama_file',
                'transaksi_detail.qty',
                'transaksi_detail.qty_cetak',
                'transaksi_detail.p_ukuran',
                'transaksi_detail.l_ukuran',
                'transaksi_detail.status_spk',
                'produk.metode_hitung',
                'transaksi.nomor_nota',
                'transaksi.tgl_order',
                'konsumen.nama_konsumen',
                'mesin.nama_mesin as divisi',
                DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as desainer')
            )
            ->orderByDesc('transaksi_detail.id_detail')
            ->paginate($this->perHalamanLaporan())
            ->withQueryString();

        $divisis = DB::table('mesin')->orderBy('nama_mesin')->get();

        return view('laporan.produksi', compact(
            'ringkasanPerDivisi', 'detail', 'divisis', 'totalOrderKeseluruhan', 'totalCetakKeseluruhan',
            'tglDari', 'tglSampai'
        ));
    }

    /**
     * Laporan Kas - rekap sesi kas_harian lintas tanggal. Sebelumnya kas
     * hanya bisa dilihat satu sesi per satu sesi (cetak closing per sesi
     * atau halaman Kelola Kas yang cuma menampilkan hari ini) - tidak ada
     * cara melihat tren/rekap kas lintas periode. Murni baca dari
     * kas_harian yang sudah lengkap, tidak ada tabel/kolom baru.
     */
    public function kas(Request $request)
    {
        // Laporan Kas seluruhnya berisi rekap sesi + tombol cetak closing.
        // Permintaan owner: membukanya harus dengan password Administrator,
        // jadi halaman ini dialihkan ke gerbang dulu (Administrator yang
        // sedang login otomatis lolos).
        $gerbang = app(\App\Services\GerbangLaporanClosing::class);
        if (! $gerbang->terbuka()) {
            return redirect()->route('laporan.kas.gerbang', $gerbang->parameter($request));
        }

        $query = DB::table('kas_harian')
            ->leftJoin('users', 'kas_harian.id_user', '=', 'users.id_user')
            ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
            ->select(
                'kas_harian.*',
                DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_kasir')
            );

        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        // Perf dataset besar: rentang sargable (DATE() mematikan index).
        $query->where('kas_harian.tgl_kas', '>=', $tglDari . ' 00:00:00')
              ->where('kas_harian.tgl_kas', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('status_lock')) {
            $query->where('kas_harian.status_lock', $request->status_lock);
        }

        // Ringkasan dihitung dari query YANG SAMA (sebelum pagination) supaya
        // konsisten dengan filter - pola yang sama dipakai laporan Order.
        $ringkasanQuery = clone $query;
        $totalTunaiMasuk = (clone $ringkasanQuery)->sum('kas_harian.total_tunai_masuk');
        $totalTransferMasuk = (clone $ringkasanQuery)->sum('kas_harian.total_transfer_masuk');
        $totalDebitMasuk = (clone $ringkasanQuery)->sum('kas_harian.total_debit_masuk');
        $totalKeluar = (clone $ringkasanQuery)->sum('kas_harian.total_tunai_keluar');
        $totalSelisih = (clone $ringkasanQuery)->sum('kas_harian.selisih');
        $jumlahSesi = (clone $ringkasanQuery)->count();

        $data = $query->orderByDesc('kas_harian.tgl_kas')->paginate($this->perHalamanLaporan())->withQueryString();

        // Rincian transaksi manual (pemasukan/pengeluaran non-penjualan) per
        // sesi kas, supaya langsung terlihat semua tanpa perlu klik - pola
        // sama dengan itemPerNota di laporan Order.
        $idSesiHalamanIni = collect($data->items())->pluck('id_kas');
        $manualPerSesi = DB::table('kas_manual')
            ->leftJoin('users', 'kas_manual.id_user', '=', 'users.id_user')
            ->whereIn('kas_manual.id_kas', $idSesiHalamanIni)
            ->select('kas_manual.*', 'users.username as nama_user')
            ->orderBy('kas_manual.waktu')
            ->get()
            ->groupBy('id_kas');

        return view('laporan.kas', compact(
            'data', 'tglDari', 'tglSampai',
            'totalTunaiMasuk', 'totalTransferMasuk', 'totalDebitMasuk', 'totalKeluar', 'totalSelisih', 'jumlahSesi',
            'manualPerSesi'
        ));
    }

    /**
     * Laporan Belanja Bahan - pembukuan pembelian bahan baku TERPISAH dari
     * Laporan Kas (kas fisik laci kasir) dan Keuangan Jersey. Pembelian
     * bahan sebelumnya cuma terlihat lewat jurnal akuntansi (akun 1200/
     * 2000) tanpa daftar operasional per faktur - laporan ini murni baca
     * dari pembelian_bahan, tidak ada tabel/kolom baru.
     */
    public function belanjaBahan(Request $request)
    {
        $query = DB::table('pembelian_bahan')
            ->leftJoin('kedatangan_bahan', 'pembelian_bahan.id_kedatangan', '=', 'kedatangan_bahan.id_kedatangan')
            ->leftJoin('supplier', 'kedatangan_bahan.id_supplier', '=', 'supplier.id_supplier')
            ->select('pembelian_bahan.*', 'supplier.nama_supplier')
            // Faktur yang dibatalkan (soft delete, jurnalnya sudah dibalik) bukan belanja.
            ->whereNull('pembelian_bahan.deleted_at');

        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $query->where('pembelian_bahan.tgl_transaksi', '>=', $tglDari . ' 00:00:00')->where('pembelian_bahan.tgl_transaksi', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('status_pembayaran')) {
            $query->where('pembelian_bahan.status_pembayaran', $request->status_pembayaran);
        }
        if ($request->filled('tipe_pembelian')) {
            $query->where('pembelian_bahan.tipe_pembelian', $request->tipe_pembelian);
        }

        $ringkasanQuery = clone $query;
        $totalBelanja = (clone $ringkasanQuery)->sum('pembelian_bahan.grand_total');
        // Hutang = SISA faktur (total dikurangi pembayaran yang tidak di-void), sama dengan Laporan Hutang Supplier dan
        // akun Hutang Usaha; dulu memakai total faktur penuh sehingga cicilan tidak mengurangi angkanya.
        $totalHutang = (float) (clone $ringkasanQuery)->where('pembelian_bahan.status_pembayaran', '!=', 'Lunas')
            ->select(DB::raw('COALESCE(SUM(pembelian_bahan.grand_total - COALESCE((SELECT SUM(ph.nominal) FROM pembayaran_hutang ph WHERE ph.id_pembelian = pembelian_bahan.id_pembelian AND ph.voided_at IS NULL), 0)), 0) AS sisa'))
            ->value('sisa');
        $jumlahFaktur = (clone $ringkasanQuery)->count();

        $data = $query->orderByDesc('pembelian_bahan.tgl_transaksi')->paginate($this->perHalamanLaporan())->withQueryString();

        // Rincian bahan yang dibeli per faktur, supaya langsung terlihat
        // semua tanpa perlu klik - pola sama dengan itemPerNota di laporan
        // Order.
        $idFakturHalamanIni = collect($data->items())->pluck('id_pembelian');
        $itemPerFaktur = DB::table('pembelian_bahan_detail')
            ->leftJoin('bahan_baku', 'pembelian_bahan_detail.id_bahan', '=', 'bahan_baku.id_bahan')
            ->whereIn('pembelian_bahan_detail.id_pembelian', $idFakturHalamanIni)
            ->select('pembelian_bahan_detail.*', 'bahan_baku.nama_bahan', 'bahan_baku.satuan_stok')
            ->orderBy('pembelian_bahan_detail.id_detail')
            ->get()
            ->groupBy('id_pembelian');

        return view('laporan.belanja-bahan', compact(
            'data', 'tglDari', 'tglSampai', 'totalBelanja', 'totalHutang', 'jumlahFaktur', 'itemPerFaktur'
        ));
    }

    /**
     * Laporan Order Jersey - pola sama dengan laporan Order percetakan
     * biasa (resume Jumlah Order/Total Transaksi/Total Piutang + breakdown
     * + detail per order), tapi TERPISAH karena modul jersey punya tabel
     * &amp; alur sendiri (jersey_orders, bukan transaksi). Piutang pakai
     * accessor sisa_tagihan (total - deposit, deposit = ledger riil dari
     * jersey_order_payments) - sudah akurat sejak awal, beda dengan
     * laporan Order biasa yang baru diperbaiki di method order() di atas.
     */
    public function orderJersey(Request $request)
    {
        $query = \App\Models\JerseyOrder::with(['konsumen', 'designer', 'desainer.karyawan']);

        // Default rekap HARI INI SAJA - berlaku sama di semua laporan.
        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $query->where('order_date', '>=', $tglDari . ' 00:00:00')
              ->where('order_date', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('status_pembayaran')) {
            $query->where('status_pembayaran', $request->status_pembayaran);
        }
        if ($request->filled('jersey_designer_id')) {
            $query->where('jersey_designer_id', $request->jersey_designer_id);
        }
        if ($request->filled('id_konsumen')) {
            $query->where('id_konsumen', $request->id_konsumen);
        }

        // Resume &amp; breakdown dihitung dari SELURUH hasil filter (bukan cuma
        // halaman yang tampil) - pola sama dengan laporan Order/Kas/Belanja
        // Bahan, supaya angkanya benar-benar total, bukan per-halaman.
        $semuaSesuaiFilter = (clone $query)->get();
        $jumlahOrder = $semuaSesuaiFilter->count();
        $totalTransaksi = $semuaSesuaiFilter->sum('total');
        $totalPiutang = $semuaSesuaiFilter->sum(fn ($o) => $o->sisa_tagihan);

        $breakdownDesainer = $semuaSesuaiFilter
            ->groupBy(fn ($o) => $o->designer->name ?? ($o->designer_name ?: 'Belum Ditentukan'))
            ->map(fn ($grup, $nama) => (object) [
                'nama' => $nama,
                'jumlah_order' => $grup->count(),
                'total' => $grup->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();

        $idOrderSesuaiFilter = $semuaSesuaiFilter->pluck('id');
        $breakdownKategori = DB::table('jersey_order_lines')
            ->leftJoin('jersey_categories', 'jersey_order_lines.jersey_category_id', '=', 'jersey_categories.id')
            ->whereIn('jersey_order_lines.jersey_order_id', $idOrderSesuaiFilter)
            ->select(
                DB::raw("COALESCE(jersey_categories.name, 'Belum Ditentukan') as kategori"),
                DB::raw('SUM(jersey_order_lines.qty) as total_qty'),
                DB::raw('SUM(jersey_order_lines.subtotal) as total_subtotal')
            )
            ->groupBy(DB::raw("COALESCE(jersey_categories.name, 'Belum Ditentukan')"))
            ->orderByDesc(DB::raw('SUM(jersey_order_lines.subtotal)'))
            ->get();

        $data = $query->orderByDesc('order_date')->paginate($this->perHalamanLaporan())->withQueryString();

        // Detail barang per order - hanya untuk order di halaman yang
        // sedang tampil, sama seperti pola detail-per-nota di laporan
        // Order percetakan biasa.
        $idOrderHalamanIni = collect($data->items())->pluck('id');
        $linePerOrder = \App\Models\JerseyOrderLine::whereIn('jersey_order_id', $idOrderHalamanIni)
            ->orderBy('id')
            ->get()
            ->groupBy('jersey_order_id');

        $designers = \App\Models\JerseyDesigner::orderBy('name')->get();
        // Filter konsumen = select2 AJAX (lihat catatan yang sama di order()).
        $konsumenAwal = request()->filled('id_konsumen')
            ? DB::table('konsumen')->where('id_konsumen', (int) request('id_konsumen'))->get(['id_konsumen', 'nama_konsumen', 'telepon'])
            : collect();

        return view('laporan.order-jersey', compact(
            'data', 'designers', 'konsumenAwal', 'jumlahOrder', 'totalTransaksi', 'totalPiutang',
            'breakdownDesainer', 'breakdownKategori', 'linePerOrder', 'tglDari', 'tglSampai'
        ));
    }

    /**
     * Laporan Daftar Piutang - nota yang belum Lunas dengan sisa tagihan
     * riil (total_bayar dikurangi yang sudah dibayar lewat
     * pembayaran_riwayat) masih > 0. Piutang RIIL cuma bisa dihitung
     * setelah baris diambil (hasil selisih dua kolom), jadi filter
     * "piutang > 0" dan sortir dilakukan di koleksi PHP, bukan di SQL -
     * makanya paginasi juga dibangun manual dari koleksi yang sudah
     * difilter, bukan ->paginate() langsung dari query builder.
     */
    /**
     * Laporan Hutang Supplier (Accounts Payable aging): sisa hutang tiap
     * faktur (grand_total - pembayaran aktif) dikelompokkan per supplier dan
     * per umur keterlambatan terhadap jatuh tempo.
     */
    public function hutang(Request $request)
    {
        $hariIni = now()->startOfDay();

        $faktur = DB::table('pembelian_bahan as p')
            ->leftJoin('kedatangan_bahan as k', 'k.id_kedatangan', '=', 'p.id_kedatangan')
            ->leftJoin('supplier as s', 's.id_supplier', '=', 'k.id_supplier')
            ->whereNull('p.deleted_at')
            ->selectRaw('p.id_pembelian, p.no_faktur, p.tgl_transaksi, p.jatuh_tempo_tgl, p.grand_total, s.id_supplier, s.nama_supplier,
                (SELECT COALESCE(SUM(h.nominal), 0) FROM pembayaran_hutang h WHERE h.id_pembelian = p.id_pembelian AND h.voided_at IS NULL) as dibayar')
            ->orderBy('p.tgl_transaksi')
            ->get()
            ->map(function ($f) use ($hariIni) {
                $f->sisa = round((float) $f->grand_total - (float) $f->dibayar, 2);
                $acuan = \Carbon\Carbon::parse($f->jatuh_tempo_tgl ?: $f->tgl_transaksi)->startOfDay();
                $f->hari_telat = $acuan->lt($hariIni) ? $acuan->diffInDays($hariIni) : 0;
                $f->bucket = match (true) {
                    $f->hari_telat === 0 => 'belum',
                    $f->hari_telat <= 30 => 'b30',
                    $f->hari_telat <= 60 => 'b60',
                    default => 'b60plus',
                };

                return $f;
            })
            ->filter(fn ($f) => $f->sisa > 0.01)
            ->values();

        $perSupplier = $faktur->groupBy(fn ($f) => $f->nama_supplier ?? 'Supplier Umum')->map(function ($rows, $nama) {
            $row = ['nama' => $nama, 'id_supplier' => $rows->first()->id_supplier, 'total' => round($rows->sum('sisa'), 2), 'faktur' => $rows];
            foreach (['belum', 'b30', 'b60', 'b60plus'] as $b) {
                $row[$b] = round($rows->where('bucket', $b)->sum('sisa'), 2);
            }

            return $row;
        })->sortByDesc('total')->values();

        $total = [
            'total' => round($faktur->sum('sisa'), 2),
            'belum' => round($faktur->where('bucket', 'belum')->sum('sisa'), 2),
            'b30' => round($faktur->where('bucket', 'b30')->sum('sisa'), 2),
            'b60' => round($faktur->where('bucket', 'b60')->sum('sisa'), 2),
            'b60plus' => round($faktur->where('bucket', 'b60plus')->sum('sisa'), 2),
        ];

        return view('laporan.hutang', compact('perSupplier', 'total'));
    }

    public function piutang(Request $request)
    {
        $query = DB::table('transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->where('transaksi.status_nota', '!=', 'Dibatalkan')
            ->where('transaksi.status_pembayaran', '!=', 'Lunas')
            ->select(
                'transaksi.id_transaksi',
                'transaksi.nomor_nota',
                'transaksi.tgl_order',
                'transaksi.total_bayar',
                'transaksi.status_pembayaran',
                'konsumen.nama_konsumen',
                'konsumen.telepon',
                'konsumen.id_konsumen'
            )
            ->selectSub(function ($q) {
                $q->from('pembayaran_riwayat')
                    ->selectRaw('COALESCE(SUM(nominal), 0)')
                    ->whereNull('voided_at')
                    ->whereColumn('pembayaran_riwayat.id_transaksi', 'transaksi.id_transaksi');
            }, 'total_dibayar');

        // Default rekap HARI INI SAJA - sama seperti laporan lain.
        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );
        $query->where('transaksi.tgl_order', '>=', $tglDari . ' 00:00:00')
              ->where('transaksi.tgl_order', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('id_konsumen')) {
            $query->where('transaksi.id_konsumen', $request->id_konsumen);
        }

        $semua = $query->get()
            ->map(function ($t) {
                $t->piutang = max(0, $t->total_bayar - $t->total_dibayar);
                return $t;
            })
            ->filter(fn ($t) => $t->piutang > 0)
            ->values();

        $sortBy = $request->get('sort_by', 'tanggal_terbaru');
        $semua = match ($sortBy) {
            'piutang_terbesar' => $semua->sortByDesc('piutang')->values(),
            'piutang_terkecil' => $semua->sortBy('piutang')->values(),
            'nama_az' => $semua->sortBy('nama_konsumen')->values(),
            'tanggal_terlama' => $semua->sortBy('tgl_order')->values(),
            default => $semua->sortByDesc('tgl_order')->values(),
        };

        // Kirim WA tagihan (wa.me, tanpa API): siapkan tautan per nota.
        // Hanya role dengan hak lihat harga yang boleh menagih - role lain
        // hanya melihat daftar piutang tanpa tombol WA.
        $waBoleh = \App\Support\AksesHarga::bolehLihat();
        $waTemplateRow = \App\Models\AppSetting::current();
        $waTemplate = trim((string) ($waTemplateRow->wa_pesan_template ?? ''));
        if ($waTemplate === '') {
            $waTemplate = self::WA_TEMPLATE_DEFAULT;
        }
        $semua = $semua->map(function ($t) use ($waBoleh, $waTemplate) {
            if ($waBoleh) {
                $tel = $this->nomorWa($t->telepon ?? null);
                $t->wa_link = $tel ? 'https://wa.me/' . $tel . '?text=' . rawurlencode($this->isiPesanWa($t, $waTemplate)) : null;
            } else {
                $t->wa_link = null;
            }
            return $t;
        });

        $jumlahNota = $semua->count();
        $totalPiutang = $semua->sum('piutang');

        $perPage = $this->perHalamanLaporan(15);
        $page = (int) $request->get('page', 1);
        $data = new \Illuminate\Pagination\LengthAwarePaginator(
            $semua->forPage($page, $perPage)->values(),
            $semua->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Filter konsumen = select2 AJAX (lihat catatan yang sama di order()).
        $konsumenAwal = request()->filled('id_konsumen')
            ? DB::table('konsumen')->where('id_konsumen', (int) request('id_konsumen'))->get(['id_konsumen', 'nama_konsumen', 'telepon'])
            : collect();

        return view('laporan.piutang', compact(
            'data', 'konsumenAwal', 'jumlahNota', 'totalPiutang', 'sortBy', 'tglDari', 'tglSampai', 'waTemplate', 'waBoleh'
        ));
    }

    /**
     * Simpan template pesan WA milik operator sendiri. Placeholder:
     * {nama} {nota} {tanggal} {total} {status} {sisa} {wa}.
     * Kosong = kembali ke bawaan aplikasi. Hanya role dengan hak harga.
     */
    public function simpanWaTemplate(Request $request)
    {
        abort_unless(
            \App\Support\AksesHarga::bolehLihat(),
            403,
            'Template piutang memuat nilai uang - hanya untuk role yang berhak melihat harga.'
        );

        $request->validate(['wa_pesan_template' => 'nullable|string|max:2000']);

        if (! \Illuminate\Support\Facades\Schema::hasColumn('app_settings', 'wa_pesan_template')) {
            return back()->with('error', 'Kolom wa_pesan_template belum ada - minta IT menjalankan migrasi database terlebih dahulu.');
        }

        \App\Models\AppSetting::current()->update([
            'wa_pesan_template' => trim((string) $request->input('wa_pesan_template')) ?: null,
        ]);
        \App\Models\AppSetting::clearCache();

        return back()->with('status', 'Template pesan WhatsApp tersimpan.');
    }

    /**
     * Prediksi Restock Cerdas — diport dari erpV3 (2026-11-13).
     * CATATAN PENTING: di V2 nilai kartu_stok.tipe untuk pemakaian bahan
     * adalah 'OUT' (dipakai di banyak service), BUKAN 'keluar' seperti di
     * erpV3 - port apa adanya akan selalu 0 dan daftar jadi kosong.
     */
    public function restock()
    {
        abort_unless(
            \App\Support\AksesHarga::bolehLihat(),
            403,
            'Halaman prediksi restock menampilkan detail stok & harga bahan - hanya untuk role yang berhak melihat harga.'
        );

        $from = now()->subDays(60);

        $pakai = DB::table('kartu_stok')
            ->where('tipe', 'OUT')
            ->where('tanggal', '>=', $from)
            ->selectRaw('id_bahan, SUM(qty) as s')
            ->groupBy('id_bahan')
            ->pluck('s', 'id_bahan');

        $bahan = DB::table('bahan_baku')
            ->selectRaw('id_bahan, nama_bahan, stok, stok_minimal, satuan_stok')
            ->orderBy('stok', 'asc')
            ->limit(200)
            ->get()
            ->map(function ($b) use ($pakai) {
                $p60 = (float) ($pakai[$b->id_bahan] ?? 0);
                $perHari = $p60 > 0 ? $p60 / 60 : 0.0;
                $b->pakai_60d = $p60;
                $b->per_hari = $perHari;
                $b->sisa_hari = $perHari > 0 ? (int) floor((float) $b->stok / $perHari) : null;

                // False positive: bahan dengan minimum 0 (owner tidak pernah
                // menyetel) DAN tidak pernah dipakai 60 hari terakhir BUKAN
                // kandidat beli - keluarkan dari daftar.
                if ((float) $b->stok_minimal <= 0 && $perHari <= 0) {
                    return null;
                }

                if ((float) $b->stok <= (float) $b->stok_minimal) {
                    $b->level = 'kritis';
                } elseif ($b->sisa_hari !== null && $b->sisa_hari < 14) {
                    $b->level = 'perhatian';
                } else {
                    $b->level = 'aman';
                }

                // Saran qty beli: tutup dulu gap ke stok minimal, lalu cadangan
                // 14 hari pemakaian berjalan - yang lebih besar yang diambil,
                // dibulatkan ke atas. Bukan ramalan - titik awal negosiasi
                // dengan supplier.
                $gapMin = max(0, (float) $b->stok_minimal - (float) $b->stok);
                $gapBuffer = $perHari > 0 ? max(0, $perHari * 14 - (float) $b->stok) : 0;
                $b->saran_beli = max($gapMin, $gapBuffer) > 0 ? (int) ceil(max($gapMin, $gapBuffer)) : 0;

                return $b;
            })
            ->filter()
            ->values();

        $bahan = $bahan->sortBy(fn ($b) => $b->sisa_hari === null ? PHP_INT_MAX : $b->sisa_hari)
            ->values()
            ->take(30);

        return view('laporan.restock', compact('bahan'));
    }

    /**
     * Laporan Stok Bahan Baku - evaluasi pengadaan/pembelanjaan bahan.
     * BEDA dari 6 laporan lain di atas: ini snapshot KONDISI SAAT INI
     * (stok masih ada berapa), bukan rekap transaksi periode tertentu -
     * jadi TIDAK pakai filter tanggal seperti laporan lain.
     *
     * Status per bahan dihitung dari stok vs stok_minimal (kolom yang
     * sudah ada di bahan_baku, dipakai juga di master/bahan untuk
     * menandai teks merah, tapi belum pernah ada laporan konsolidasinya):
     * - Habis          : stok <= 0
     * - Menipis        : stok > 0 dan stok <= stok_minimal (stok_minimal harus > 0 dulu)
     * - Belum Ada Batas: stok > 0 tapi stok_minimal belum diisi (<= 0) -
     *   dari audit data riil, 25 dari 26 bahan justru dalam kondisi ini,
     *   jadi ditandai eksplisit (bukan dianggap "Aman" begitu saja)
     *   supaya kelihatan mana yang batas minimalnya perlu diisi dulu.
     * - Aman           : stok > stok_minimal, stok_minimal > 0
     */
    public function stokBahan(Request $request)
    {
        $query = BahanBaku::with(['kategori', 'satuanStok', 'merk'])
            ->where('status', 'aktif');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_bahan', 'like', '%' . $request->search . '%')
                  ->orWhere('kode_bahan', 'like', '%' . $request->search . '%');
            });
        }
        if ($request->filled('id_kategori')) {
            $query->where('id_kategori', $request->id_kategori);
        }

        $semua = $query->get()->map(function ($b) {
            $b->status_stok = match (true) {
                $b->stok <= 0 => 'Habis',
                $b->stok_minimal > 0 && $b->stok <= $b->stok_minimal => 'Menipis',
                $b->stok_minimal <= 0 => 'Belum Ada Batas',
                default => 'Aman',
            };
            return $b;
        });

        if ($request->filled('status_stok')) {
            $semua = $semua->where('status_stok', $request->status_stok)->values();
        }

        // Urutan default: yang paling butuh perhatian (Habis) tampil
        // duluan, supaya evaluasi pengadaan langsung fokus ke situ.
        $urutanStatus = ['Habis' => 0, 'Menipis' => 1, 'Belum Ada Batas' => 2, 'Aman' => 3];
        $semua = $semua->sortBy(fn ($b) => [$urutanStatus[$b->status_stok], $b->nama_bahan])->values();

        $jumlahHabis = $semua->where('status_stok', 'Habis')->count();
        $jumlahMenipis = $semua->where('status_stok', 'Menipis')->count();
        $jumlahBelumAdaBatas = $semua->where('status_stok', 'Belum Ada Batas')->count();
        $jumlahBahan = $semua->count();

        $perPage = $this->perHalamanLaporan(20);
        $page = (int) $request->get('page', 1);
        $data = new \Illuminate\Pagination\LengthAwarePaginator(
            $semua->forPage($page, $perPage)->values(),
            $semua->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $kategoriList = Kategori::orderBy('nama_kategori')->get();

        return view('laporan.stok-bahan', compact(
            'data', 'kategoriList', 'jumlahBahan', 'jumlahHabis', 'jumlahMenipis', 'jumlahBelumAdaBatas'
        ));
    }

    /**
     * Laporan HPP & Margin - membaca HPP per baris nota dari transaksi_detail:
     * hpp_snapshot (bahan BOM) ditambah komponen additive bila kolomnya ada -
     * hpp_printing + hpp_curring (listrik mesin) + hpp_overhead (overhead tetap
     * per jam mesin).
     *
     * KETERBATASAN yang perlu disadari (bukan bug, batas data yang memang
     * tersedia): finishing non-bahan, jasa, tenaga kerja langsung, dan biaya
     * lain yang tidak dicatat aplikasi belum termasuk. Baris jasa selalu
     * hpp_snapshot=0 (tidak berbasis BOM sama sekali). Margin yang ditampilkan
     * karena itu adalah margin kotor yang sudah dikurangi bahan + listrik +
     * overhead tercatat, bukan margin bersih sesungguhnya.
     */
    /**
     * Job Costing (LEVEL 2, bagian 24 dokumen audit): biaya aktual per nota =
     * HPP total saat order (bahan + listrik printing/curring + overhead, sesuai
     * kolom yang ada) + biaya rework yang sudah diproses + biaya waste terkait
     * item nota itu. Tenaga kerja langsung dan finishing non-bahan belum
     * tercatat di aplikasi.
     */
    public function jobCosting(Request $request)
    {
        // Rentang dikawal RentangTanggal (lihat catatan yang sama di order()).
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->startOfMonth()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        $data = DB::table('transaksi as t')
            ->join('transaksi_detail as d', 'd.id_transaksi', '=', 't.id_transaksi')
            ->leftJoin('konsumen as k', 'k.id_konsumen', '=', 't.id_konsumen')
            ->where('t.status_nota', '!=', 'Dibatalkan')
            ->where('t.tgl_order', '>=', $tglDari . ' 00:00:00')
            ->where('t.tgl_order', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00')
            ->groupBy('t.id_transaksi', 't.nomor_nota', 't.tgl_order', 'k.nama_konsumen')
            ->selectRaw("t.id_transaksi, t.nomor_nota, t.tgl_order, k.nama_konsumen,
                SUM(" . \App\Support\OmzetBersih::sql() . ") as omzet, " . \App\Support\HppTotal::sumSql('d') . " as hpp,
                (SELECT COALESCE(SUM(r.biaya_material), 0) FROM rework r JOIN transaksi_detail d2 ON d2.id_detail = r.id_detail
                    WHERE d2.id_transaksi = t.id_transaksi AND r.status = 'Selesai') as biaya_rework,
                (SELECT COALESCE(SUM(w.biaya), 0) FROM waste_log w JOIN transaksi_detail d3 ON d3.id_detail = w.id_detail
                    WHERE d3.id_transaksi = t.id_transaksi AND w.status = 'Diterapkan') as biaya_waste")
            ->orderByDesc('t.tgl_order')
            ->get()
            ->map(function ($r) {
                $r->biaya_aktual = round((float) $r->hpp + (float) $r->biaya_rework + (float) $r->biaya_waste, 2);
                $r->laba = round((float) $r->omzet - $r->biaya_aktual, 2);
                $r->margin = (float) $r->omzet > 0 ? round($r->laba / (float) $r->omzet * 100, 1) : 0;
                $r->margin_estimasi = (float) $r->omzet > 0 ? round(((float) $r->omzet - (float) $r->hpp) / (float) $r->omzet * 100, 1) : 0;

                return $r;
            });

        $total = [
            'omzet' => $data->sum('omzet'), 'hpp' => $data->sum('hpp'),
            'rework' => $data->sum('biaya_rework'), 'waste' => $data->sum('biaya_waste'),
            'aktual' => $data->sum('biaya_aktual'), 'laba' => $data->sum('laba'),
        ];
        $total['margin'] = $total['omzet'] > 0 ? round($total['laba'] / $total['omzet'] * 100, 1) : 0;

        return view('laporan.job-costing', compact('data', 'total', 'tglDari', 'tglSampai'));
    }

    public function hpp(Request $request)
    {
        // Rentang dikawal RentangTanggal (§8I diperluas): format rusak ->
        // fallback default (bukan 422/500), akhir < awal -> ditukar, lebar
        // rentang maks 366 hari, akhir di masa depan -> dipotong hari ini.
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        $query = DB::table('transaksi_detail')
            ->join('transaksi', 'transaksi_detail.id_transaksi', '=', 'transaksi.id_transaksi')
            ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('jasa', 'transaksi_detail.id_jasa', '=', 'jasa.id_jasa')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->where('transaksi.status_nota', '!=', 'Dibatalkan')
            ->where('transaksi.tgl_order', '>=', $tglDari . ' 00:00:00')
            ->where('transaksi.tgl_order', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        if ($request->filled('id_mesin')) {
            $query->where('produk.id_mesin', $request->id_mesin);
        }

        // Printing + curring (additive HPP); pre-migration balik ke 0 supaya
        // halaman lama + checkout tetap berjalan.
        $schemaPrintingCurring = \Illuminate\Support\Facades\Schema::hasColumn('transaksi_detail', 'hpp_printing')
            && \Illuminate\Support\Facades\Schema::hasColumn('transaksi_detail', 'hpp_curring');
        $sqlHppPrinting = $schemaPrintingCurring ? 'COALESCE(transaksi_detail.hpp_printing, 0)' : '0';
        $sqlHppCurring = $schemaPrintingCurring ? 'COALESCE(transaksi_detail.hpp_curring, 0)' : '0';

        // Overhead tetap (air/gaji) dialokasikan per jam mesin; pre-migration = 0.
        $schemaOverhead = \Illuminate\Support\Facades\Schema::hasColumn('transaksi_detail', 'hpp_overhead');
        $sqlHppOverhead = $schemaOverhead ? 'COALESCE(transaksi_detail.hpp_overhead, 0)' : '0';

        $resumeQuery = clone $query;
        $jumlahItem = $resumeQuery->count();
        $omzetBersih = \App\Support\OmzetBersih::sql('transaksi_detail', 'transaksi');
        $totalOmzet = (float) (clone $query)->sum(DB::raw($omzetBersih));
        $totalHpp = (clone $query)->sum('transaksi_detail.hpp_snapshot');
        $totalHppPrinting = (float) (clone $query)->sum(DB::raw($sqlHppPrinting));
        $totalHppCurring = (float) (clone $query)->sum(DB::raw($sqlHppCurring));
        $totalHppOverhead = (float) (clone $query)->sum(DB::raw($sqlHppOverhead));
        $totalHppPrintingCurring = round($totalHppPrinting + $totalHppCurring + $totalHppOverhead, 2);
        $totalHppFull = round((float) $totalHpp + $totalHppPrinting + $totalHppCurring + $totalHppOverhead, 2);
        $totalMargin = $totalOmzet - $totalHpp;
        $totalMarginFull = $totalOmzet - $totalHppFull;
        $marginPersen = $totalOmzet > 0 ? ($totalMargin / $totalOmzet) * 100 : 0;
        $marginPersenFull = $totalOmzet > 0 ? ($totalMarginFull / $totalOmzet) * 100 : 0;
        $hppPrintingCurringAktif = $totalHppPrintingCurring > 0;

        $breakdownDivisi = (clone $query)
            ->select(
                DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya') as divisi"),
                DB::raw("SUM({$omzetBersih}) as total_omzet"),
                DB::raw(\App\Support\HppTotal::sumSql('transaksi_detail') . ' as total_hpp')
            )
            ->groupBy(DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya')"))
            ->orderByDesc('total_omzet')
            ->get()
            ->map(function ($d) {
                $d->margin = $d->total_omzet - $d->total_hpp;
                $d->margin_persen = $d->total_omzet > 0 ? ($d->margin / $d->total_omzet) * 100 : 0;
                return $d;
            });

        $data = $query
            ->select(
                'transaksi_detail.id_detail',
                'transaksi.nomor_nota',
                'transaksi.tgl_order',
                DB::raw("COALESCE(produk.nama_produk, jasa.nama_jasa, transaksi_detail.nama_file) as nama_item"),
                DB::raw("COALESCE(mesin.nama_mesin, 'Lainnya') as divisi"),
                'transaksi_detail.qty',
                DB::raw("{$omzetBersih} as subtotal"),
                'transaksi_detail.hpp_snapshot',
                DB::raw("{$sqlHppPrinting} as hpp_printing"),
                DB::raw("{$sqlHppCurring} as hpp_curring"),
                DB::raw("{$sqlHppOverhead} as hpp_overhead"),
                DB::raw("(transaksi_detail.hpp_snapshot + {$sqlHppPrinting} + {$sqlHppCurring} + {$sqlHppOverhead}) as hpp_total"),
            )
            ->orderByDesc('transaksi.tgl_order')
            ->paginate($this->perHalamanLaporan())
            ->withQueryString();

        $mesinList = DB::table('mesin')->orderBy('nama_mesin')->get();

        return view('laporan.hpp', compact(
            'data', 'totalOmzet', 'totalHpp', 'totalMargin', 'marginPersen', 'jumlahItem',
            'breakdownDivisi', 'mesinList', 'tglDari', 'tglSampai',
            'totalHppPrinting', 'totalHppCurring', 'totalHppOverhead', 'totalHppPrintingCurring', 'totalHppFull',
            'totalMarginFull', 'marginPersenFull', 'hppPrintingCurringAktif'
        ));
    }

    /**
     * Laporan Pemasukan - pembayaran penjualan per hari, dipecah
     * Cash / Transfer + QRIS / Debit.
     *
     * Sumber: `pembayaran_riwayat` (bukan `kas_manual`, bukan saldo laci
     * closing). Baris void dan nota dibatalkan tidak dihitung. `Deposit`
     * (uang yang sudah diterima lebih dulu) sengaja dikecualikan: ini
     * melunasi nota dari saldo deposit konsumen, bukan pemasukan baru.
     * Transfer + QRIS BRI satu kategori; Debit tetap terpisah. Cash = Tunai.
     */
    public function pemasukan(Request $request)
    {
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        return view('laporan.pemasukan', $this->dataPemasukan($tglDari, $tglSampai) + [
            'tglDari' => $tglDari,
            'tglSampai' => $tglSampai,
        ]);
    }

    /**
     * Data Laporan Pemasukan satu rentang tanggal.
     *
     * Dipakai halaman Pemasukan sendiri dan halaman gabungan Pemasukan &
     * Pengeluaran, supaya angka di kedua halaman tidak mungkin berbeda.
     *
     * @return array{harian: \Illuminate\Support\Collection, totalCash: float|int, totalTransferQris: float|int, totalDebit: float|int, totalPemasukan: float|int}
     */
    private function dataPemasukan(string $tglDari, string $tglSampai): array
    {
        $query = DB::table('pembayaran_riwayat as p')
            ->join('transaksi as t', 't.id_transaksi', '=', 'p.id_transaksi')
            ->whereNull('p.voided_at')
            ->whereRaw("COALESCE(t.status_nota, 'Aktif') <> 'Dibatalkan'")
            ->whereIn('p.metode', ['Tunai', 'Transfer', 'QRIS BRI', 'Debit'])
            ->where('p.tgl_bayar', '>=', $tglDari . ' 00:00:00')
            ->where('p.tgl_bayar', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00');

        $kolomKategori = [
            'cash' => "SUM(CASE WHEN p.metode = 'Tunai' THEN p.nominal ELSE 0 END)",
            'transfer_qris' => "SUM(CASE WHEN p.metode IN ('Transfer','QRIS BRI') THEN p.nominal ELSE 0 END)",
            'debit' => "SUM(CASE WHEN p.metode = 'Debit' THEN p.nominal ELSE 0 END)",
        ];

        $harianQuery = clone $query;
        $harian = $harianQuery
            ->selectRaw('DATE(p.tgl_bayar) as tanggal')
            ->selectRaw($kolomKategori['cash'] . ' as cash')
            ->selectRaw($kolomKategori['transfer_qris'] . ' as transfer_qris')
            ->selectRaw($kolomKategori['debit'] . ' as debit')
            ->selectRaw('SUM(p.nominal) as total')
            ->groupByRaw('DATE(p.tgl_bayar)')
            ->orderByRaw('DATE(p.tgl_bayar) ASC')
            ->get();

        $totalCash = (clone $query)->where('p.metode', 'Tunai')->sum('p.nominal');
        $totalTransferQris = (clone $query)->whereIn('p.metode', ['Transfer', 'QRIS BRI'])->sum('p.nominal');
        $totalDebit = (clone $query)->where('p.metode', 'Debit')->sum('p.nominal');
        $totalPemasukan = $totalCash + $totalTransferQris + $totalDebit;

        return compact(
            'harian', 'totalCash', 'totalTransferQris', 'totalDebit', 'totalPemasukan'
        );
    }

    /**
     * Laporan Pengeluaran - HANYA pengeluaran kas tak terduga
     * (`kas_manual` status Keluar yang dicatat lewat Kas Tidak Terduga,
     * penanda jurnal `KAS-MANUAL-{id}`).
     *
     * Sengaja dikecualikan: kas_manual Keluar dari closing untuk
     * setoran/pengurangan laci ("Setoran closing (modal laci)...",
     * KAS-SETORAN-...), setoran/pengembalian deposit konsumen, Kas Kecil,
     * pembayaran hutang, koreksi, dan `kas_manual` Masuk. Kas kurang
     * (`kas_harian.selisih < 0`) pun tidak termasuk: scope ini khusus
     * pengeluaran kas tak terduga.
     */
    public function pengeluaran(Request $request)
    {
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        return view('laporan.pengeluaran', $this->dataPengeluaran($tglDari, $tglSampai) + [
            'tglDari' => $tglDari,
            'tglSampai' => $tglSampai,
        ]);
    }

    /**
     * Data Laporan Pengeluaran satu rentang tanggal (halaman terpisah &
     * halaman gabungan memakai perhitungan yang sama).
     *
     * @return array{data: \Illuminate\Contracts\Pagination\LengthAwarePaginator, totalPengeluaran: float|int, jumlahPengeluaran: int}
     */
    private function dataPengeluaran(string $tglDari, string $tglSampai): array
    {
        $query = DB::table('kas_manual as m')
            ->leftJoin('users', 'users.id_user', '=', 'm.id_user')
            ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
            ->where('m.status', 'Keluar')
            ->where('m.waktu', '>=', $tglDari . ' 00:00:00')
            ->where('m.waktu', '<', \Carbon\Carbon::parse($tglSampai)->addDay()->format('Y-m-d') . ' 00:00:00')
            ->whereRaw("COALESCE(m.keterangan, '') NOT LIKE 'Setoran closing (modal laci)%'")
            ->whereRaw("COALESCE(m.keterangan, '') NOT LIKE 'Setoran closing%'")
            ->whereRaw("COALESCE(m.keterangan, '') NOT LIKE 'Setoran modal laci%'")
            // Setoran/pengembalian deposit konsumen (dana konsumen, bukan
            // pengeluaran kas tak terduga); di produksi tidak memakai
            // KAS-MANUAL-, tetapi tetap dikecualikan tegas.
            ->whereRaw("COALESCE(m.keterangan, '') NOT LIKE 'Setoran deposit%'")
            ->whereRaw("COALESCE(m.keterangan, '') NOT LIKE 'Pengembalian deposit%'")
            // Hanya baris Kas Tidak Terduga, dikenali dari jurnal
            // KAS-MANUAL-{id_kas_manual}; kas_manual Keluar dari
            // KonsumenDeposit / closing / sumber lain tidak ikut.
            ->whereExists(function ($j) {
                $j->select(DB::raw('1'))
                    ->from('jurnal_umum')
                    ->whereNull('jurnal_umum.deleted_at')
                    ->whereRaw("jurnal_umum.no_referensi = CONCAT('KAS-MANUAL-', m.id_kas_manual)");
            });

        $totalPengeluaran = (clone $query)->sum('m.nominal');
        $jumlahPengeluaran = (clone $query)->count();

        $data = (clone $query)
            ->select(
                'm.*',
                DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_user')
            )
            ->orderByDesc('m.waktu')
            ->paginate($this->perHalamanLaporan())
            ->withQueryString();

        return compact('data', 'totalPengeluaran', 'jumlahPengeluaran');
    }

    /**
     * Laporan Pemasukan & Pengeluaran - SATU halaman, satu kali cetak.
     *
     * Menggabungkan Laporan Pemasukan dan Laporan Pengeluaran (scope sama
     * persis dengan halaman masing-masing) supaya satu rentang tanggal bisa
     * dibaca sebagai satu lembar: uang masuk penjualan, kas tak terduga
     * keluar, dan selisihnya. Halaman terpisah tetap ada untuk yang
     * membutuhkannya.
     *
     * Hak akses dijaga PER BAGIAN: menu 68 = bagian pemasukan, menu 69 =
     * bagian pengeluaran. Role yang hanya punya satu izin tidak melihat
     * angka bagian lainnya (bukan cuma disembunyikan di tampilan).
     */
    public function pemasukanPengeluaran(Request $request)
    {
        [$tglDari, $tglSampai] = \App\Support\RentangTanggal::dariRequest(
            $request, now()->format('Y-m-d'), now()->format('Y-m-d'), 'tgl_dari', 'tgl_sampai'
        );

        $user = $request->user();
        $bolehPemasukan = \App\Support\Izin::boleh($user, [68]);
        $bolehPengeluaran = \App\Support\Izin::boleh($user, [69]);

        $pemasukan = $bolehPemasukan ? $this->dataPemasukan($tglDari, $tglSampai) : [];
        $pengeluaran = $bolehPengeluaran ? $this->dataPengeluaran($tglDari, $tglSampai) : [];

        $totalPemasukan = (float) ($pemasukan['totalPemasukan'] ?? 0);
        $totalPengeluaran = (float) ($pengeluaran['totalPengeluaran'] ?? 0);

        return view('laporan.pemasukan-pengeluaran', $pemasukan + $pengeluaran + [
            'tglDari' => $tglDari,
            'tglSampai' => $tglSampai,
            'bolehPemasukan' => $bolehPemasukan,
            'bolehPengeluaran' => $bolehPengeluaran,
            'selisih' => $totalPemasukan - $totalPengeluaran,
        ]);
    }
}
