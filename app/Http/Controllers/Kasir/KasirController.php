<?php

namespace App\Http\Controllers\Kasir;

use App\Services\KasSesiService;
use App\Services\StatusPembayaran;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Services\AccountingService;
use App\Http\Controllers\KonsumenDepositController;
use App\Enums\StatusOrder;
use App\Enums\StatusNota;

class KasirController extends Controller
{
    public function index(Request $request)
    {
        // §8I catch-up: tolak format tanggal yang rusak sebelum dipakai di
        // Carbon::parse() di bawah - tanpa ini input rusak melempar 500.
        $request->validate(['tgl_mulai' => 'nullable|date', 'tgl_selesai' => 'nullable|date']);

        // 1. Hitung jumlah antrean baru = order menunggu diterima kasir
        //    (status_order='Menunggu Kasir', nota belum dibatalkan) - SAMA
        //    PERSIS dengan waitingList() agar lencana & daftar sinkron.
        $waitingCount = DB::table('transaksi')
            ->where('status_order', 'Menunggu Kasir')
            ->where('status_nota', '!=', 'Dibatalkan')
            ->count();

        // 2. Query Monitoring Utama - SEMUA status pembayaran (Belum Bayar/DP/
        // Lunas) ikut ditampilkan & bisa difilter di sini, TAPI hanya untuk
        // nota yang transaksinya sudah dibuka kasir (lihat syarat status_order
        // di bawah). Status pembayaran dan status order adalah dua hal berbeda:
        // nota yang sudah "Diterima Kasir" tapi uangnya belum masuk tetap
        // berstatus "Belum Bayar" dan memang harus bisa ditagih dari sini.
        // Total uang diterima per nota, dihitung sekali lewat LEFT JOIN
        // teragregasi. Dipakai untuk status turunan DAN untuk filter, bukan
        // hanya tampilan - kalau filter memakai kolom salinan sementara
        // badge memakai status turunan, kasir bisa memfilter "Belum
        // Lunas" lalu bertemu nota yang badge-nya justru "LUNAS".
        $agregatTerbayar = DB::raw('(SELECT id_transaksi, SUM(nominal) AS jml_terbayar FROM pembayaran_riwayat WHERE voided_at IS NULL GROUP BY id_transaksi) pr');

        // Status TURUNAN: satu-satunya sumber kebenaran status di halaman ini,
        // dipakai badge DAN filter (lihat catatan filter di bawah).
        $statusTurunan = StatusPembayaran::sqlCase('transaksi.total_bayar', 'COALESCE(pr.jml_terbayar, 0)');

        // Syarat WHERE halaman ini dipakai DUA kali: sekali untuk menghitung
        // total baris, sekali untuk mengambil 20 id halaman yang sedang dibuka.
        $terapkanFilter = function ($query) use ($request, $statusTurunan) {
            if ($request->filled('id_konsumen')) {
                $query->where('transaksi.id_konsumen', $request->id_konsumen);
            }

            if ($request->filled('nomor_nota')) {
                $query->where('transaksi.nomor_nota', 'like', "%{$request->nomor_nota}%");
            }

            // Perf dataset besar: rentang sargable, bukan whereDate() (DATE()
            // mematikan index (tgl_order,status_nota)). Tanpa filter tanggal
            // dari operator, TIDAK ada batas yang dipaksakan - seluruh nota
            // yang transaksinya sudah dibuka tetap ditampilkan.
            if ($request->filled('tgl_mulai')) {
                $query->where('transaksi.tgl_order', '>=', $request->tgl_mulai . ' 00:00:00');
            }
            if ($request->filled('tgl_selesai')) {
                $query->where('transaksi.tgl_order', '<', \Carbon\Carbon::parse($request->tgl_selesai)->addDay()->format('Y-m-d') . ' 00:00:00');
            }

            // Status: kalau operator MEMILIH status tertentu, ikuti pilihannya
            // (termasuk pilihan eksplisit "-- Semua Status --" = tidak difilter
            // sama sekali, ditandai dari hidden input "status_filtered" yang ikut
            // terkirim setiap kali form filter ini disubmit). Kalau halaman baru
            // dibuka TANPA filter apa pun (nav pertama dari sidebar), default-nya
            // tampilkan yang masih perlu ditagih saja (Belum Bayar + DP) - nota
            // yang sudah Lunas tetap bisa dicari kapan saja lewat filter status.
            //
            // Filter memakai status TURUNAN, sama persis dengan kolom yang dipakai
            // badge. Kalau filter masih membaca kolom salinan
            // transaksi.status_pembayaran, nota yang salinannya tertinggal akan
            // muncul di daftar "Belum Lunas" dengan badge "LUNAS" - persis
            // ambiguitas yang dikeluhkan kasir.
            if ($request->filled('status_bayar')) {
                // "Belum Lunas" bukan nilai status, melainkan gabungan dua status
                // (Belum Bayar + DP) - keduanya berarti masih ada sisa tagihan
                // yang harus ditagih. Tanpa cabang khusus ini, memilih "Belum
                // Lunas" akan mengembalikan daftar kosong karena tidak ada nota
                // berstatus persis bernama "Belum Lunas".
                if ($request->status_bayar === 'Belum Lunas') {
                    $query->whereIn(DB::raw("({$statusTurunan})"), ['Belum Bayar', 'DP']);
                } else {
                    $query->whereRaw("({$statusTurunan}) = ?", [$request->status_bayar]);
                }
            } elseif (!$request->has('status_filtered')) {
                $query->whereIn(DB::raw("({$statusTurunan})"), ['Belum Bayar', 'DP']);
            }

            return $query;
        };

        // 1) Total baris. Query hitung sengaja TETAP memakai join konsumen +
        //    users: pada 1 juta nota, perencana MariaDB memilih rencana yang
        //    jauh lebih baik bila kedua join itu ada (15 detik) dibanding tanpa
        //    join (143 detik), meski kolomnya tidak dipakai untuk menghitung.
        $kueriHitung = DB::table('transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->join('users', 'transaksi.id_user_kasir', '=', 'users.id_user')
            ->leftJoin($agregatTerbayar, 'pr.id_transaksi', '=', 'transaksi.id_transaksi')
            // Nota yang sudah dibatalkan (lihat PenjualanController::batalkanNota)
            // tidak perlu terus "dimonitor" pembayarannya di sini - sebelumnya
            // luput dikecualikan waktu fitur batal-nota ditambahkan, jadi nota
            // DP/Lunas yang belakangan dibatalkan tetap nyangkut di daftar ini.
            ->where('transaksi.status_nota', '!=', 'Dibatalkan')
            // Alur linear kasir: tabel ini hanya menampilkan nota yang
            // TRANSYKSINYA SUDAH DIBUKA kasir. Nota yang baru diinput dan belum
            // dibuka tetap hidup di "Antrean Baru" (lihat waitingList()).
            //
            // Tanpa syarat ini kedua halaman membaca kumpulan baris yang sama:
            // nota waitingList() (status_order='Menunggu Kasir') ikut muncul di
            // tabel ini karena query ini tidak pernah menyaring status_order,
            // sehingga kasir melihat nota yang sama di dua tempat dan tidak tahu
            // harus lewat mana. Kebalikan dari biasanya, "Belum Bayar" tetap
            // ikut tampil di sini - yang menentukan bukan status pembayaran,
            // tapi apakah transaksinya sudah dibuka.
            ->where('transaksi.status_order', 'Diterima Kasir');

        $totalBaris = (clone $terapkanFilter($kueriHitung))->count();

        // 2) Ambil 20 id halaman ini. Query ID sengaja TIDAK menyertakan join
        //    konsumen/users: join itu hanya dibutuhkan kolom tampilan, dan
        //    kehadirannya membuat perencana berjalan dari konsumen (BNL 99 ribu
        //    baris) lalu filesort seluruh 1 juta baris - 16-20 detik. Tanpa
        //    join itu, ORDER BY updated_at memakai transaksi_updated_at_index:
        //    0,02-0,05 detik.
        //
        //    Kenapa updated_at, bukan COALESCE(updated_at, tgl_order): ekspresi
        //    COALESCE mematikan indeks dan memaksa filesort seluruh tabel
        //    (diukur 63-85 detik). Kesetaraan urutan dijaga migrasi
        //    2026_12_07_120000 yang mengisi updated_at NULL dari tgl_order
        //    (baris lama), dan seluruh jalur insert transaksi memang sudah
        //    mengisi updated_at sejak awal.
        $kueriId = DB::table('transaksi')
            ->leftJoin($agregatTerbayar, 'pr.id_transaksi', '=', 'transaksi.id_transaksi')
            ->where('transaksi.status_nota', '!=', 'Dibatalkan')
            ->where('transaksi.status_order', 'Diterima Kasir');

        $terapkanFilter($kueriId);

        $halamanSekarang = LengthAwarePaginator::resolveCurrentPage();
        $idHalaman = $kueriId
            ->orderBy('transaksi.updated_at', 'desc')
            // Tie-breaker: dua nota bisa punya updated_at sama persis (insert
            // dalam detik yang sama). Tanpa kunci kedua, urutan baris di antara
            // mereka ditentukan mesin dan bisa berubah antar halaman.
            ->orderBy('transaksi.id_transaksi', 'desc')
            ->forPage($halamanSekarang, 20)
            ->pluck('transaksi.id_transaksi')
            ->all();

        // 3) Ambil kolom tampilan hanya untuk 20 id di atas - LEFT JOIN
        //    teragregasi tetap dipakai supaya badge status dan total masuk
        //    berasal dari catatan pembayaran, bukan kolom salinan.
        $barisHalaman = collect();
        if ($idHalaman !== []) {
            $urutanId = implode(',', array_map('intval', $idHalaman));
            $barisHalaman = DB::table('transaksi')
                ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
                ->join('users', 'transaksi.id_user_kasir', '=', 'users.id_user')
                ->leftJoin($agregatTerbayar, 'pr.id_transaksi', '=', 'transaksi.id_transaksi')
                ->whereIn('transaksi.id_transaksi', $idHalaman)
                ->select(
                    'transaksi.*',
                    'konsumen.nama_konsumen',
                    'users.username',
                    DB::raw('COALESCE(pr.jml_terbayar, 0) as total_masuk'),
                    DB::raw(StatusPembayaran::sqlCase('transaksi.total_bayar', 'COALESCE(pr.jml_terbayar, 0)') . ' as display_status_pembayaran')
                )
                // FIELD() mempertahankan urutan id dari langkah 2. Tanpa ini
                // MySQL bebas mengembalikan 20 baris itu dalam urutan apa pun.
                ->orderByRaw("FIELD(transaksi.id_transaksi, {$urutanId})")
                ->get();
        }

        $transaksi = new LengthAwarePaginator(
            $barisHalaman,
            $totalBaris,
            20,
            $halamanSekarang,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        // Dropdown filter Konsumen = select2 AJAX. Dulu daftar pilihan dibatasi
        // "konsumen yang pernah bertransaksi" karena seluruh master terlalu
        // berat; dengan AJAX, pencarian server-side membatasi hasil 20 baris
        // per kueri, jadi master penuh pun bisa dicari tanpa payload besar.
        $konsumenAwal = request()->filled('id_konsumen')
            ? DB::table('konsumen')->where('id_konsumen', (int) request('id_konsumen'))->get(['id_konsumen', 'nama_konsumen'])
            : collect();

        // tglMulaiDefault / tglSelesaiDefault sengaja TIDAK ikut di compact():
        // rentang tanggal default pernah dipaksakan ke query, lalu dibatalkan
        // lagi - tanpa filter dari operator, semua nota yang transaksinya sudah
        // dibuka tetap ditampilkan. compact() dengan variabel yang tidak ada
        // akan memunculkan warning "Undefined variable" di PHP 8.
        return view('kasir.monitoring_transaksi', compact('transaksi', 'waitingCount', 'konsumenAwal'));
    }

    public function waitingList()
    {
        // Antrean Baru: transaksi yang menunggu Kasir menerima (status_order = Menunggu Kasir)
        // dan belum dibatalkan. Urut berdasar tgl_order (BUKAN created_at).
        $waiting = DB::table('transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->where('transaksi.status_order', 'Menunggu Kasir')
            ->where('transaksi.status_nota', '!=', 'Dibatalkan')
            ->select('transaksi.*', 'konsumen.nama_konsumen')
            ->orderBy('transaksi.tgl_order', 'desc')
            ->get();

        return view('kasir.waiting_list', compact('waiting'));
    }

    public function bayarForm($id)
    {
        $transaksi = DB::table('transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->leftJoin('golongan_konsumen', 'konsumen.id_golongan', '=', 'golongan_konsumen.id_golongan')
            ->where('transaksi.id_transaksi', $id)
            ->select('transaksi.*', 'konsumen.nama_konsumen', 'konsumen.telepon', 'golongan_konsumen.nama_golongan')
            ->first();

        if (!$transaksi) {
            return redirect()->route('kasir.index')->with('error', 'Transaksi tidak ditemukan!');
        }

        // P0-2: nota batal tidak boleh dibuka form pembayarannya - hanya
        // bisa dilihat (riwayat). Cegah kasir membayar nota yang sudah dibatalkan.
        if ($transaksi->status_nota === 'Dibatalkan') {
            return redirect()->route('penjualan.show', $transaksi->id_transaksi)
                ->with('error', "Nota {$transaksi->nomor_nota} sudah DIBATALKAN - pembayaran tidak bisa diproses.");
        }

        // Gate: transaksi harus sudah diterima Kasir (status_order = Diterima Kasir)
        // agar form pembayaran bisa diproses. Jika belum, arahkan ke halaman terima.
        if ($transaksi->status_order !== StatusOrder::DiterimaKasir->value) {
            return redirect()->route('kasir.index')
                ->with('error', "Transaksi {$transaksi->nomor_nota} belum diterima Kasir. Klik 'Terima Transaksi' terlebih dahulu.");
        }

        // LEFT JOIN (bukan INNER) - baris Jasa punya id_produk NULL (lihat
        // migrasi add_jasa_support_to_transaksi_detail). INNER JOIN produk
        // sebelumnya diam-diam membuang baris Jasa dari halaman ini sama
        // sekali, termasuk dari TOTAL NOTA - nota jadi tertagih kurang dari
        // seharusnya tanpa ada tanda apa pun ke kasir.
        $items = DB::table('transaksi_detail')
            ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
            ->leftJoin('jasa', 'transaksi_detail.id_jasa', '=', 'jasa.id_jasa')
            ->where('transaksi_detail.id_transaksi', $id)
            ->where('transaksi_detail.status_spk', '!=', 'Batal')
            ->select(
                'transaksi_detail.*',
                'produk.nama_produk',
                'produk.metode_hitung',
                'jasa.nama_jasa'
            )
            ->get();

        // qty_hitung = satuan hitung SEBENARNYA yang dipakai untuk Harga per
        // item (m² untuk produk metode 'ukuran', pcs untuk 'quantity'/jasa) -
        // PERSIS rumus yang sama dengan HargaService/PenjualanController::
        // store()/StokReversalService & prosesBayar() di bawah. Dihitung di
        // sini (bukan dipercaya dari kolom qty mentah) supaya tampilan Harga
        // & preview Custom Harga di blade selalu cocok dengan apa yang nanti
        // benar-benar disimpan server saat submit.
        foreach ($items as $item) {
            $item->qty_hitung = ($item->metode_hitung === 'ukuran')
                ? round(((float) $item->p_ukuran * (float) $item->l_ukuran / 10000) * (float) $item->qty, 4)
                : (float) $item->qty;
        }

        // Rincian inputan finishing operator (dimensi potong/media, ukuran &
        // jumlah keping jahit, satuan) untuk ditampilkan di Rincian Barang.
        $finishingItems = \App\Services\FinishingItemService::untukDetail($items->pluck('id_detail')->all());

        $totalTerbayar = (float) (DB::table('pembayaran_riwayat')->where('id_transaksi', $id)->whereNull('voided_at')->sum('nominal') ?? 0);
        $sisaTagihan = $transaksi->total_bayar - $totalTerbayar;

        // Rincian "uang yang benar-benar sudah diterima" - dipakai untuk
        // mengisi field Uang Diterima dengan nominal yang sama persis pada
        // nota yang sudah lunas (bukti pendataan, bukan entri baru), sekaligus
        // menampilkan metode pembayarannya (Tunai/Transfer/Debit/Deposit) di
        // bawah status. Tanpa daftar ini, form hanya tahu totalnya sehingga
        // metode yang mana tidak bisa ditampilkan.
        $penerimaan = DB::table('pembayaran_riwayat as p')
            ->leftJoin('bank_perusahaan as b', 'b.id_bank', '=', 'p.id_bank')
            ->where('p.id_transaksi', $id)
            ->whereNull('p.voided_at')
            ->orderBy('p.tgl_bayar')
            ->orderBy('p.id_pembayaran')
            ->select('p.nominal', 'p.metode', 'p.tgl_bayar', 'p.kembalian', 'p.id_bank', 'b.nama_bank')
            ->get();

        // Status memakai aturan yang sama dengan seluruh halaman lain (lihat
        // App\Services\StatusPembayaran) - bukan kolom salinan, supaya form
        // tidak pernah menampilkan "LUNAS" di satu baris dan "BELUM BAYAR" di
        // baris paling bawah untuk nota yang sama.
        $statusPembayaran = StatusPembayaran::dari((float) $transaksi->total_bayar, $totalTerbayar);
        $notaSudahLunas   = $statusPembayaran === StatusPembayaran::LUNAS && $totalTerbayar > 0;

        $banks = DB::table('bank_perusahaan')->orderBy('nama_bank')->get();
        $saldoDeposit = KonsumenDepositController::saldoUntuk($transaksi->id_konsumen);

        // Metode uang yang SUDAH diterima ditampilkan apa adanya. Sebelumnya
        // form selalu memulai dengan radio "Tunai" tercentang, sehingga nota
        // yang pelunasannya lewat Transfer (sudah benar di kelola kas) terlihat
        // "terkunci Tunai" saat dibuka kembali - terutama karena fieldset nota
        // lunas dinonaktifkan. Untuk nota lunas, pilihan awal mengikuti metode
        // pembayaran terakhir; nota yang belum lunas tidak diubah (tetap
        // Tunai) supaya input pembayaran berikutnya tidak terpilih otomatis.
        $metodeTercatat       = $penerimaan->pluck('metode')->unique()->values();
        $labelMetodeTercatat  = $penerimaan
            ->map(fn ($p) => $p->metode === 'Transfer' && !empty($p->nama_bank) ? 'Transfer ' . $p->nama_bank : $p->metode)
            ->unique()->join(', ');
        $metodeAwal           = ($notaSudahLunas && $metodeTercatat->isNotEmpty())
            ? (string) $penerimaan->last()->metode
            : 'Tunai';
        $bankAwal             = ($notaSudahLunas && $metodeAwal === 'Transfer' && $penerimaan->last()->id_bank)
            ? (int) $penerimaan->last()->id_bank
            : null;

        // Konsumen ini PERNAH setor deposit tapi saldoDeposit sekarang 0 -
        // dibedakan dari "memang tidak pernah punya deposit sama sekali",
        // supaya kasir dapat keterangan jelas kenapa opsi Deposit tidak bisa
        // dipakai (lihat pesan di form_pembayaran.blade.php), bukan cuma
        // opsi yang diam-diam disabled tanpa alasan.
        $depositSudahHabis = $saldoDeposit <= 0 && DB::table('konsumen_deposit')
            ->where('id_konsumen', $transaksi->id_konsumen)
            ->where('tipe', 'Setoran')
            ->exists();

        return view('kasir.form_pembayaran', compact('transaksi', 'items', 'finishingItems', 'totalTerbayar', 'sisaTagihan', 'banks', 'saldoDeposit', 'depositSudahHabis', 'penerimaan', 'statusPembayaran', 'notaSudahLunas', 'labelMetodeTercatat', 'metodeAwal', 'bankAwal'));
    }

    /**
     * Terima Transaksi - business action POST yang mengubah status_order
     * Menunggu Kasir -> Diterima Kasir secara atomik + mengaktifkan SPK
     * idempotent. GET bayarForm() tetap READ-only.
     */
    public function terimaTransaksi(Request $request, $id)
    {
        if (!$request->isMethod('post')) {
            abort(405, 'Method Not Allowed. Gunakan POST untuk menerima transaksi.');
        }

        $request->validate([
            'submit_id' => 'required|string|max:100',
            'lanjut'    => 'nullable|in:bayar', // hanya aksi yang dikenal; nilai lain ditolak
        ]);

        $submitId = (string) $request->input('submit_id');
        $sudahDiproses = (array) $request->session()->get('terima_submit_id', []);
        if (in_array($submitId, $sudahDiproses, true)) {
            return $this->responTerima($request, 'error', 'Transaksi ini sudah pernah diterima. Cek Monitoring Kasir sebelum mencoba lagi.');
        }

        DB::beginTransaction();
        try {
            $transaksi = DB::table('transaksi')
                ->where('id_transaksi', $id)
                ->lockForUpdate()
                ->first();

            if (!$transaksi) {
                throw new \Exception('Transaksi tidak ditemukan.');
            }
            if (($transaksi->status_nota ?? null) === StatusNota::Dibatalkan->value || ($transaksi->status_order ?? null) === StatusOrder::Dibatalkan->value) {
                throw new \Exception('Transaksi tidak dapat diterima karena sudah dibatalkan.');
            }
            if (($transaksi->status_order ?? StatusOrder::MenungguKasir->value) === StatusOrder::DiterimaKasir->value) {
                throw new \Exception('Transaksi sudah diterima oleh Kasir.');
            }

            // Guard state machine tunggal - Diterima->Menunggu & Batal->Terima ditolak di sini.
            \App\Services\StatusTransitionGuard::validateStatusOrder(
                (string) ($transaksi->status_order ?? StatusOrder::MenungguKasir->value),
                'Diterima Kasir'
            );

            DB::table('transaksi')
                ->where('id_transaksi', $id)
                ->update(['status_order' => 'Diterima Kasir', 'updated_at' => now()]);

            // SPK idempotent: detail 'Antre' SUDAH dibuat saat nota disimpan
            // (PenjualanController::store) dalam transaksi yang sama - di sini
            // TIDAK ada insert baru, jadi retry tidak bisa membuat SPK #124.
            // Touch updated_at saja agar baris aktif tercatat tersentuh.
            DB::table('transaksi_detail')
                ->where('id_transaksi', $id)
                ->where('status_spk', 'Antre')
                ->update(['updated_at' => now()]);

            $sudahDiproses[] = $submitId;
            while (count($sudahDiproses) > 50) {
                array_shift($sudahDiproses);
            }
            $request->session()->put('terima_submit_id', $sudahDiproses);

            DB::commit();

            // Soft-gate advisory rekonsiliasi (bukan blokir): nota yang baru
            // diterima inilah "umpan" SPK - kasir diberi tahu SEKARANG bila
            // berkas/catatan menyebut pekerjaan yang tidak tertagih. Alur
            // terima tidak berubah walau pemeriksaan gagal.
            $peringatanRek = '';
            try {
                $temuanRek = \App\Services\RekonsiliasiNotaService::perNota($id);
                if ($temuanRek !== []) {
                    $nama = array_slice(array_values(array_unique(array_map(fn ($t) => $t['nama_finishing'], $temuanRek))), 0, 3);
                    $peringatanRek = ' PERINGATAN rekonsiliasi: ' . count($temuanRek) . ' pekerjaan disebut di berkas/catatan tetapi tidak tertagih (' . implode(', ', $nama) . ') - periksa panel Rekonsiliasi di Berkas Order sebelum produksi.';
                }
            } catch (\Throwable) {
                // advisory: kegagalan pemeriksaan tidak boleh menggagalkan terima nota
            }

            // "Terima dan Bayar" - SPK sudah diaktifkan di atas (status_order =
            // Diterima Kasir, identik dengan tombol Terima Saja). Konsumen
            // langsung diarahkan ke form pembayaran yang penuh rincian cetak -
            // baik bayar lunas maupun DP. Jika konsumen berubah pikiran di
            // kasir, nota tetap berstatus Diterima dan masuk Monitoring Kasir
            // untuk ditagih nanti.
            if ((string) $request->input('lanjut') === 'bayar') {
                return redirect()->route('kasir.bayarForm', ['id' => $id, 'sumber' => 'langsung'])
                    ->with('success', 'Nota diterima. Silakan bayar - lunas atau DP.' . $peringatanRek);
            }

            return $this->responTerima($request, 'success', 'Transaksi berhasil diterima. SPK siap diproses.' . $peringatanRek);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            $pesan = collect($e->errors())->flatten()->first() ?: 'Transaksi tidak dapat diterima karena statusnya sudah berubah.';
            return $this->responTerima($request, 'error', $pesan);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('kasir.terimaTransaksi: ' . $e->getMessage());
            return $this->responTerima($request, 'error', 'Transaksi tidak dapat diterima. Silakan muat ulang halaman.');
        }
    }

    private function responTerima(Request $request, string $tipe, string $pesan)
    {
        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json(
                ['ok' => $tipe === 'success', 'message' => $pesan],
                $tipe === 'success' ? 200 : 422
            );
        }

        return $tipe === 'success'
            ? redirect()->route('kasir.index')->with('success', $pesan)
            : back()->with('error', $pesan);
    }

    public function prosesBayar(Request $request)
    {
        // F1 (audit putaran 2): idempotensi per-SUBMIT, sebelum menyentuh
        // database. submit_id unik diisi JS tiap kali tombol bayar disubmit
        // (lihat form_pembayaran.blade.php); kalau id yang SAMA datang lagi,
        // itu klik ganda / retry jaringan - ditolak. Pembayaran berkala yang
        // sah (DP dulu, pelunasan kemudian) tetap lolos karena tiap klik
        // menghasilkan submit_id berbeda. Sesi Laravel (database driver)
        // mengerucutkan request bersamaan dari user yang sama, jadi dua
        // request dengan id identik selalu dieksekusi serial.
        $submitId = (string) $request->input('submit_id');
        if ($submitId !== '') {
            $sudahDiproses = (array) $request->session()->get('pembayaran_submit_id', []);
            if (in_array($submitId, $sudahDiproses, true)) {
                return back()->with('error', 'Pembayaran ini sudah pernah diproses. Cek Monitoring Kasir sebelum mencoba lagi.');
            }
        }

        DB::beginTransaction();
        try {
            $id_transaksi = $request->id_transaksi;

            // Kunci nota HARUS menjadi bacaan PERTAMA di transaksi ini. MySQL (REPEATABLE READ) memotret
            // data pada bacaan pertama; bila kunci baru diambil setelah bacaan lain, proses yang menunggu
            // kunci tetap menghitung "total sudah dibayar" dari potret lama dan ikut mencatat pembayaran.
            // Terbukti dengan uji proses paralel: 6 pelunasan bersamaan semuanya tercatat (6x tagihan).
            $notaTerkunci = DB::table('transaksi')->where('id_transaksi', $id_transaksi)->lockForUpdate()->first();
            if (!$notaTerkunci) {
                throw new \Exception('Nota tidak ditemukan.');
            }
            // Gate order lifecycle: pembayaran hanya untuk nota yang sudah
            // diterima kasir. Mencegah bypass bayarForm via POST langsung.
            if (($notaTerkunci->status_order ?? StatusOrder::MenungguKasir->value) !== StatusOrder::DiterimaKasir->value) {
                throw new \Exception("Nota {$notaTerkunci->nomor_nota} belum diterima Kasir - klik 'Terima Transaksi' di Antrian Baru terlebih dahulu.");
            }
            $uangDiterimaSekarang = (float) (str_replace('.', '', $request->jumlah_bayar) ?: 0);
            $kembalian = 0.0;
            // Diskon nota tersimpan di transaksi. Isian "0" berarti diskon sengaja dihapus; isian yang tidak dikirim sama
            // sekali berarti diskon yang sudah disepakati tetap berlaku (bukan kembali ke harga sebelum diskon).
            $diskon = $request->filled('diskon')
                ? (float) str_replace('.', '', $request->diskon)
                : (float) ($notaTerkunci->diskon ?? 0);
            $metode = $request->metode_pembayaran;

            if ($uangDiterimaSekarang < 0) {
                throw new \Exception("Jumlah bayar tidak boleh negatif.");
            }
            if ($diskon < 0) {
                throw new \Exception("Diskon tidak boleh negatif.");
            }
            if (!in_array($metode, ['Tunai', 'Debit', 'Transfer', 'QRIS BRI', 'Deposit'], true)) {
                throw new \Exception("Metode pembayaran tidak dikenali.");
            }

            // Invariant: Transfer WAJIB membawa rekening tujuan yang terdaftar.
            // Sebelumnya syaratnya $request->filled('id_bank'), jadi request
            // tanpa field / dengan string kosong lolos dan tercatat dengan
            // id_bank NULL - identitas bank tujuan hilang dari riwayat, nota,
            // API, dan audit. UI hanya kenyamanan; guard ini berlaku juga
            // untuk POST langsung.
            $idBank = null;
            if ($metode === 'Transfer') {
                if (!$request->filled('id_bank') || (int) $request->id_bank <= 0) {
                    throw new \Exception('Pembayaran Transfer wajib memilih rekening bank tujuan.');
                }
                $idBank = (int) $request->id_bank;
                if (!DB::table('bank_perusahaan')->where('id_bank', $idBank)->exists()) {
                    throw new \Exception("Rekening bank tujuan tidak ditemukan.");
                }
            }

            // 1. Update Detail Barang ("Custom Harga" per item). Kasir memang
            // sengaja diberi wewenang untuk menyesuaikan harga & biaya di sini -
            // itu TIDAK dihapus, malah diperluas supaya biaya_cetak/biaya_desain/
            // biaya_finishing juga bisa dikoreksi (mis. operator lupa
            // menambahkannya saat nota dibuat), plus "potongan" (diskon per
            // item) untuk kasus itu juga.
            //
            // SEBELUMNYA baris ini HANYA mengganti subtotal = harga_baru * qty,
            // diam-diam MEMBUANG biaya_cetak/biaya_finishing yang sudah
            // tersimpan (kolom aslinya tidak disentuh sama sekali) - subtotal
            // jadi tidak sinkron lagi dengan biaya_cetak/finishing yang masih
            // tampil di SPK/Produksi/cetak nota. Sekarang SEMUA komponen
            // (harga, cetak, desain, finishing, potongan) dibaca & disimpan
            // bersamaan supaya subtotal selalu konsisten dengan kolom-kolom
            // penyusunnya.
            //
            // qty dipakai dari data transaksi_detail yang tersimpan (bukan
            // dari field tersembunyi di request) supaya tidak bisa dikalikan
            // dengan qty palsu untuk memperbesar/memperkecil subtotal di luar
            // penyesuaian harga yang sesungguhnya dimaksud.
            if ($request->items) {
                foreach ($request->items as $id_detail => $data) {
                    // lockForUpdate() - sudah di dalam transaction luar
                    // (baris 171), cuma menambah lock supaya klik ganda
                    // "Simpan" pada form koreksi harga yang sama tidak
                    // saling menimpa hasil hitungan biaya_cetak/subtotal.
                    $detailRow = DB::table('transaksi_detail')
                        ->where('id_detail', $id_detail)
                        ->where('id_transaksi', $id_transaksi)
                        ->lockForUpdate()
                        ->first();

                    if (!$detailRow) {
                        continue;
                    }

                    // Biaya Cetak SEKARANG komponen UTAMA subtotal (menggantikan
                    // "Harga per satuan hitung x qty", bukan lagi ditambahkan di
                    // atasnya - lihat catatan yang sama di PenjualanController::
                    // store()). "Harga" per-unit yang dulu dikalikan qty di sini
                    // TIDAK LAGI dipakai untuk hitungan - field itu murni acuan/
                    // referensi Price List di UI, tidak lagi disetorkan ke
                    // subtotal supaya tidak dobel-hitung dengan Biaya Cetak.
                    $bersihkan = fn ($v) => (float) str_replace('.', '', (string) ($v ?? 0));

                    $biayaCetakBaru = $bersihkan($data['biaya_cetak'] ?? $detailRow->biaya_cetak);
                    $biayaDesainBaru = $bersihkan($data['biaya_desain'] ?? $detailRow->biaya_desain);
                    $biayaFinishingBaru = $bersihkan($data['biaya_finishing'] ?? $detailRow->biaya_finishing);
                    $potonganBaru = $bersihkan($data['potongan'] ?? 0);

                    // JARING PENGAMAN: item LAMA (biaya_cetak masih 0 di
                    // database, dari sebelum Biaya Cetak jadi komponen
                    // utama) yang hidden input-nya di client belum sempat
                    // direkonsiliasi (lihat reconcileSemuaBiayaCetak() di
                    // form_pembayaran.blade.php) TIDAK BOLEH diam-diam
                    // menol-kan subtotal yang sudah ada cuma karena ketiga
                    // field biaya ini kosong di request - persis bug yang
                    // pernah membuat "harga di rincian barang jadi 0 setelah
                    // disimpan" (termasuk semua proses DP/Deposit). Kalau
                    // ketiganya 0 TAPI baris ini sudah punya subtotal
                    // tersimpan > 0, dipulihkan dulu dari situ - diperlakukan
                    // sebagai "belum sempat disentuh", bukan sengaja
                    // dikosongkan (potongan lama ikut dikembalikan supaya
                    // hasilnya persis subtotal yang sudah ada sebelum baris
                    // formula di bawah menghitung ulang dengan potongan BARU
                    // dari request ini).
                    if ($biayaCetakBaru <= 0 && $biayaDesainBaru <= 0 && $biayaFinishingBaru <= 0 && (float) $detailRow->subtotal > 0) {
                        $biayaCetakBaru = (float) $detailRow->subtotal + (float) $detailRow->potongan;
                    }

                    foreach (['Biaya cetak' => $biayaCetakBaru, 'Biaya desain' => $biayaDesainBaru, 'Biaya finishing' => $biayaFinishingBaru, 'Potongan' => $potonganBaru] as $label => $nilai) {
                        if ($nilai < 0) {
                            throw new \Exception("{$label} tidak boleh negatif.");
                        }
                    }

                    $subtotalBaru = $biayaCetakBaru + $biayaDesainBaru + $biayaFinishingBaru - $potonganBaru;

                    if ($subtotalBaru < 0) {
                        throw new \Exception("Potongan untuk item \"{$detailRow->nama_file}\" tidak boleh lebih besar dari total item itu sendiri.");
                    }

                    // Komisi desainer mengikuti biaya desain. Persen tetap dari saat nota dibuat; item yang baru diberi biaya
                    // desain memakai desainer default dan kelasnya sekarang. Komisi yang sudah dibayar mengunci biaya desain.
                    $komisi = [];
                    if (abs($biayaDesainBaru - (float) $detailRow->biaya_desain) > 0.001) {
                        if ($detailRow->komisi_status === 'Dibayar') {
                            throw new \Exception("Komisi desain item \"{$detailRow->nama_file}\" sudah dibayar ke desainer - biaya desain tidak bisa diubah lagi.");
                        }
                        $idDesainer = $detailRow->id_desainer ?: ($biayaDesainBaru > 0 ? \App\Services\DesainKomisiService::tentukanDesainer(null) : null);
                        $persen = $detailRow->id_desainer && (float) $detailRow->biaya_desain > 0
                            ? (float) $detailRow->komisi_desain_persen
                            : \App\Services\DesainKomisiService::hitung($idDesainer, $biayaDesainBaru)['persen'];
                        $nilaiKomisi = $idDesainer && $biayaDesainBaru > 0 ? round($biayaDesainBaru * $persen / 100, 2) : 0.0;
                        $komisi = [
                            'id_desainer' => $idDesainer,
                            'komisi_desain_persen' => $persen,
                            'komisi_desain' => $nilaiKomisi,
                            'komisi_status' => $nilaiKomisi > 0 ? 'Belum' : null,
                        ];
                    }

                    DB::table('transaksi_detail')->where('id_detail', $id_detail)->update([
                        'biaya_cetak'     => $biayaCetakBaru,
                        'biaya_desain'    => $biayaDesainBaru,
                        'biaya_finishing' => $biayaFinishingBaru,
                        'potongan'        => $potonganBaru,
                        'subtotal'        => $subtotalBaru,
                    ] + $komisi);
                }
            }

            $totalNotaBaru = DB::table('transaksi_detail')
                ->where('id_transaksi', $id_transaksi)
                ->where('status_spk', '!=', 'Batal')
                ->sum('subtotal');

            if ($diskon > $totalNotaBaru) {
                throw new \Exception("Diskon tidak boleh lebih besar dari total nota.");
            }

            // Pengaman salah ketik: diskon yang menghabiskan SELURUH total nota (tagihan jadi Rp 0) hampir selalu salah
            // input dan membuat total nota tampil Rp 0 di Monitoring Kasir. Nota gratis dibuat lewat potongan item / nominal wajar.
            if ($totalNotaBaru > 0 && $diskon >= $totalNotaBaru) {
                throw new \Exception("Diskon sama dengan total nota - tagihan akan menjadi Rp 0. Periksa kembali nominal diskon.");
            }

            $grandTotalFinal = $totalNotaBaru - $diskon;

            // Diskon/potongan/biaya item tidak boleh menurunkan total di bawah uang yang sudah diterima: piutang nota
            // menjadi minus dan kelebihannya menggantung tanpa kembalian maupun deposit.
            $sudahDiterima = (float) DB::table('pembayaran_riwayat')->where('id_transaksi', $id_transaksi)->whereNull('voided_at')->sum('nominal');
            if ($grandTotalFinal < $sudahDiterima - 0.01) {
                throw new \Exception('Total nota baru (Rp ' . number_format($grandTotalFinal, 0, ',', '.') . ') lebih kecil dari uang yang sudah diterima (Rp '
                    . number_format($sudahDiterima, 0, ',', '.') . '). Kurangi diskon/potongan, atau batalkan pembayarannya dulu lewat void.');
            }

            // P0-2: nota yang sudah Dibatalkan TIDAK boleh menerima pembayaran
            // baru (form bisa saja dibuka sebelum nota dibatalkan, disubmit
            // sesudahnya). Submit tanpa uang (koreksi harga/status) tetap
            // diperbolehkan supaya alur pemeliharaan tidak macet.
            // F1: lockForUpdate() - dua pembayaran nyaris bersamaan untuk nota
            // yang sama tidak boleh sama-sama membaca status/total-terbayar
            // lama sebelum salah satu commit (guard Dibatalkan & overpayment
            // jadi serial per-nota, tidak ada dobel pembayaran).
            $transaksiRow = DB::table('transaksi')->where('id_transaksi', $id_transaksi)->lockForUpdate()->first();

            if (!$transaksiRow) {
                throw new \Exception("Nota tidak ditemukan.");
            }
            if ($uangDiterimaSekarang > 0 && $transaksiRow->status_nota === 'Dibatalkan') {
                throw new \Exception("Nota {$transaksiRow->nomor_nota} sudah DIBATALKAN - tidak bisa menerima pembayaran.");
            }

            // P0-4: cegah overpayment - total bayar baru tidak boleh melebihi
            // sisa tagihan yang masih ada (potongan/diskon boleh menurunkan
            // sisa tagihan; yang dicek adalah hasil akhirnya).
            if ($uangDiterimaSekarang > 0) {
                $totalBayarLama = (float) DB::table('pembayaran_riwayat')->where('id_transaksi', $id_transaksi)->whereNull('voided_at')->sum('nominal');
                $sisaTagihan = $grandTotalFinal - $totalBayarLama;
                if ($uangDiterimaSekarang - $sisaTagihan > 0.01) {
                    // Uang tunai yang diserahkan boleh lebih besar dari tagihan: selisihnya kembalian, bukan
                    // pembayaran. Yang masuk ke riwayat, kas, dan jurnal tetap sebesar sisa tagihan. Nota yang
                    // sudah lunas tetap ditolak, dan metode non-tunai tidak punya kembalian.
                    if ($metode !== 'Tunai' || $sisaTagihan <= 0.01) {
                        throw new \Exception("Pembayaran melebihi sisa tagihan. Sisa tagihan: Rp " . number_format(max(0, $sisaTagihan), 0, ',', '.') . ".");
                    }
                    $kembalian = round($uangDiterimaSekarang - $sisaTagihan, 2);
                    $uangDiterimaSekarang = round($sisaTagihan, 2);
                }
            }

            // 2. Catat Pembayaran (Hanya jika uang > 0)
            if ($uangDiterimaSekarang > 0) {
                $kas = KasSesiService::aktifUntukTransaksi();

                if (!$kas) {
                    throw new \Exception("Kasir belum dibuka! Silakan buka kas terlebih dahulu.");
                }

                // Kas aktif itu MILIK SATU ORANG SAJA (lihat catatan di
                // storeKas()) - kalau yang sedang login BUKAN pemilik sesi
                // kas yang aktif (mis. Administrator sementara Kasir sedang
                // buka kas), pembayaran ditolak SAMA SEKALI, bukan diam-diam
                // tercatat ke sesi kas orang lain seperti sebelumnya.
                if ((int) $kas->id_user !== (int) auth()->id()) {
                    throw new \Exception("Anda tidak dapat melakukan transaksi. Cek kembali saldo kas kasir Anda. Kas kasir akan terus berjalan sebelum terjadi closing kas kasir.");
                }

                $nomorNota = $transaksiRow->nomor_nota;

                if ($metode === 'Deposit') {
                    // Lock baris konsumen sebagai mutex SEBELUM hitung saldo -
                    // saldoUntuk() cuma SUM() atas baris konsumen_deposit (tidak
                    // ada satu baris "saldo" yang bisa di-lockForUpdate langsung),
                    // jadi tanpa ini dua pembayaran Deposit yang hampir bersamaan
                    // untuk konsumen yang sama bisa sama-sama membaca saldo lama
                    // yang sama sebelum salah satu insert 'Pemakaian'-nya commit -
                    // deposit bisa terpakai melebihi yang disetor (double-spend).
                    DB::table('konsumen')->where('id_konsumen', $transaksiRow->id_konsumen)->lockForUpdate()->first();

                    // Bukan uang tunai/transfer baru - ini menarik saldo deposit
                    // yang sudah disetor sebelumnya (lihat KonsumenDepositController).
                    // Validasi saldo di sini juga (bukan cuma client-side) supaya
                    // tidak bisa "bayar" dari saldo yang tidak ada.
                    $saldoDeposit = KonsumenDepositController::saldoUntuk((int) $transaksiRow->id_konsumen, true);
                    if ($uangDiterimaSekarang > $saldoDeposit) {
                        throw new \Exception("Saldo deposit tidak cukup. Tersedia: Rp " . number_format($saldoDeposit, 0, ',', '.'));
                    }

                    DB::table('konsumen_deposit')->insert([
                        'id_konsumen'  => $transaksiRow->id_konsumen,
                        'tipe'         => 'Pemakaian',
                        'nominal'      => $uangDiterimaSekarang,
                        'metode_bayar' => 'Deposit',
                        'keterangan'   => "Pembayaran nota {$nomorNota}",
                        'tgl_deposit'  => now()->toDateString(),
                        'id_transaksi' => $id_transaksi,
                        'id_user'      => Auth::id(),
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]);
                }

                // Kunci baris kas_harian LEBIH AWAL (sebelum insert pembayaran_riwayat)
                // supaya urutan lock konsisten dengan pastikanLaciCukup (kas_harian dulu)
                // dan tidak terjadi deadlock ABBA.
                if ($metode !== 'Deposit') {
                    DB::table('kas_harian')->where('id_kas', $kas->id_kas)->lockForUpdate()->first();
                }

                // Referensi jurnal dihitung SEBELUM insert supaya
                // no_referensi_jurnal tersimpan di baris pembayaran ini -
                // koreksi metode (KoreksiPembayaranService) butuh penunjuk
                // PASTI ke kelompok jurnal milik baris yang di-void.
                // Deposit tidak ikut: koreksinya ditolak otomatis, dan
                // referensinya dihitung di dalam postPembayaranDeposit.
                $noReferensiJurnal = $metode !== 'Deposit'
                    ? AccountingService::referensiPembayaran($nomorNota)
                    : null;

                $idBayarRiwayat = DB::table('pembayaran_riwayat')->insertGetId([
                    'id_transaksi' => $id_transaksi,
                    'nominal'      => $uangDiterimaSekarang,
                    'metode'       => $metode,
                    'id_bank'      => $idBank,
                    'tgl_bayar'    => now(),
                    'keterangan'   => "Pembayaran via Kasir",
                    'no_referensi_jurnal' => $noReferensiJurnal,
                    'id_kas'       => $kas->id_kas,
                    // Catatan serah uang untuk nota: yang diserahkan pelanggan dan kembaliannya.
                    'uang_diterima' => round($uangDiterimaSekarang + $kembalian, 2),
                    'kembalian'    => $kembalian,
                ]);

                // pembayaran_riwayat tidak punya kolom pengguna/sesi kas, jadi
                // "siapa yang menerima uang ini" hanya bisa dijawab lewat audit.
                \App\Services\AuditLogger::log(
                    'created',
                    'pembayaran_riwayat',
                    (int) $idBayarRiwayat,
                    null,
                    ['nomor_nota' => $nomorNota, 'nominal' => (float) $uangDiterimaSekarang, 'metode' => $metode, 'id_bank' => $idBank, 'id_kas' => (int) $kas->id_kas],
                    "Pembayaran nota {$nomorNota} ({$metode}) Rp " . number_format((float) $uangDiterimaSekarang, 0, ',', '.')
                );

                // Kolom monitoring total_terbayar ikut diperbarui (recompute
                // dari sumber kebenaran, bukan increment - lihat TerbayarSinkron).
                \App\Services\TerbayarSinkron::sinkronkan((int) $id_transaksi);

                // Update Saldo Kas - Deposit TIDAK menambah kas hari ini, karena
                // uangnya sudah masuk kas saat setoran deposit dulu, bukan hari ini.
                // QRIS BRI uangnya masuk rekening BRI merchant (bukan laci) - ikut
                // kolom total_transfer seperti Transfer, bukan saldo laci.
                if ($metode == 'Tunai') {
                    DB::table('kas_harian')->where('id_kas', $kas->id_kas)->increment('saldo_akhir', $uangDiterimaSekarang);
                } elseif (in_array($metode, ['Transfer', 'QRIS BRI'], true)) {
                    DB::table('kas_harian')->where('id_kas', $kas->id_kas)->increment('total_transfer', $uangDiterimaSekarang);
                }

                if ($metode === 'Deposit') {
                    AccountingService::postPembayaranDeposit($nomorNota, $uangDiterimaSekarang);
                } else {
                    AccountingService::postPembayaran($nomorNota, $uangDiterimaSekarang, $metode, $noReferensiJurnal);
                }
            }

            // 3. Update Status - DIHITUNG JUJUR dari pembayaran_riwayat yang
            // BENAR-BENAR ada, bukan dipaksa jadi DP begitu form ini
            // disubmit apa pun isinya. Sebelumnya status SELALU dipaksa jadi
            // DP (bahkan untuk klik "Simpan" dengan uang 0 - lihat riwayat
            // git), jadi ada transaksi berstatus DP di database TANPA satu
            // pun baris pembayaran_riwayat menyertainya - kalau dibuka lagi
            // kelihatan seperti "nilai DP-nya hilang" padahal memang tidak
            // pernah ada uang yang tercatat sama sekali. Sekarang DP hanya
            // bisa dicapai lewat pembayaran yang sungguhan tercatat > 0;
            // kalau belum ada uang masuk sama sekali, tetap "Belum Bayar"
            // (sekarang aman ditinggal di status ini - Monitoring Kasir
            // sudah menampilkan & bisa memfilter Belum Bayar juga).
            $totalTerbayarSemua = DB::table('pembayaran_riwayat')->where('id_transaksi', $id_transaksi)->whereNull('voided_at')->sum('nominal') ?? 0;

            // Toleransi 0.004 rupiah di sini juga (sama dengan
            // StatusPembayaran::dari()/sqlCase() yang dipakai Monitoring Kasir
            // & layar lain): tanpa toleransi, pembayaran yang secara ekonomi
            // sudah pas bisa tercatat DP hanya karena pecahan sen, sementara
            // layar lain yang memakai StatusPembayaran menilai nota itu Lunas.
            if ($grandTotalFinal > 0 && $totalTerbayarSemua + 0.004 >= $grandTotalFinal) {
                $status = 'Lunas';
            } elseif ($totalTerbayarSemua > 0) {
                $status = 'DP';
            } else {
                $status = 'Belum Bayar';
            }

            // Total nota berubah (diskon/potongan/biaya item): piutang & pendapatan di jurnal ikut disamakan.
            if ($transaksiRow->status_nota !== 'Dibatalkan') {
                AccountingService::sesuaikanTotalNota($transaksiRow->nomor_nota, (float) $grandTotalFinal);
            }

            // §9: guard status pembayaran - menolak mundur (Lunas -> DP/Belum Bayar).
            \App\Services\StatusTransitionGuard::validateStatusPembayaran(
                (string) $transaksiRow->status_pembayaran,
                $status
            );

            $updateData = [
                'total_bayar'       => $grandTotalFinal,
                'diskon'            => $diskon,
                'status_pembayaran' => $status,
                'updated_at'        => now()
            ];

            // metode_pembayaran cuma dicatat kalau nota INI memang baru
            // menerima uang sungguhan - jangan sampai klik "Simpan" (0
            // rupiah) diam-diam menuliskan metode dari radio button yang
            // sedang aktif di form, padahal tidak ada uang yang berpindah
            // lewat metode itu sama sekali.
            if ($uangDiterimaSekarang > 0) {
                $updateData['metode_pembayaran'] = $metode;
            }

            DB::table('transaksi')->where('id_transaksi', $id_transaksi)->update($updateData);

            // P0-4/F1: catat submit_id ini sudah diproses (anti klik-ganda
            // server-side). Dibatasi 50 id terakhir supaya sesi tidak tumbuh
            // tanpa batas.
            if ($submitId !== '') {
                $sudahDiproses = (array) $request->session()->get('pembayaran_submit_id', []);
                $sudahDiproses[] = $submitId;
                while (count($sudahDiproses) > 50) {
                    array_shift($sudahDiproses);
                }
                $request->session()->put('pembayaran_submit_id', $sudahDiproses);
            }

            DB::commit();
            \App\Support\JalurLanjut::set('Pekerjaan masuk antrian produksi', 'spk.index', 'Lihat Antrian SPK');
            if ($request->has('cetak_nota') && $request->cetak_nota) {
                return redirect()->route('kasir.print-opsi', $id_transaksi)->with('success', 'Transaksi berhasil diproses.'
                    . ($kembalian > 0 ? ' Kembalian untuk pelanggan: Rp ' . number_format($kembalian, 0, ',', '.') . '.' : ''));
            }
            return redirect()->route('kasir.index')->with('success', 'Transaksi berhasil diproses ke Monitoring.'
                . ($kembalian > 0 ? ' Kembalian untuk pelanggan: Rp ' . number_format($kembalian, 0, ',', '.') . '.' : ''));

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', \App\Support\PesanError::untuk($e, 'Gagal'));
        }
    }

    /** Pemilik sesi atau Administrator boleh closing. */
    private static function bolehTutup(object $kas): bool
    {
        return (int) $kas->id_user === (int) auth()->id() || optional(auth()->user()->role)->nama_role === 'Administrator';
    }

    /**
     * Manajemen Kas Harian.
     *
     * Filter riwayat: ?tgl_dari=YYYY-MM-DD & ?tgl_sampai=YYYY-MM-DD
     * (juga menerima ?tgl=YYYY-MM-DD lama sebagai satu hari) plus
     * ?konsumen=nama dan ?metode=Tunai|Debit|Transfer|QRIS BRI|Deposit.
     * Tanpa filter perilaku tetap "sesi berjalan penuh" seperti semula -
     * filter hanya menajamkan rentang query, bukan mengganti sumber data.
     */
    public function kelolaKas(Request $request)
    {
        $hari_ini = now()->toDateString();
        $kasAktif = KasSesiService::aktif();

        // Jumlah nota di Antrean Baru - ditampilkan sebagai lencana pada
        // tombol "Closing Kas" supaya kasir tahu lebih dulu bahwa closing
        // akan ditolak sampai antrean diproses.
        $waitingCount = $this->antreanMenungguKasir()->count();

        // Rentang tanggal default hari ini; ?tgl= lama tetap satu hari.
        $tglDari = $this->tanggalValid($request->query('tgl_dari'))
            ?? $this->tanggalValid($request->query('tgl'))
            ?? $hari_ini;
        $tglSampai = $this->tanggalValid($request->query('tgl_sampai'))
            ?? $tglDari;

        // Rentang terbalik ditukar, bukan ditolak.
        if ($tglDari > $tglSampai) {
            [$tglDari, $tglSampai] = [$tglSampai, $tglDari];
        }

        // Pencarian nama konsumen; wildcard di-escape agar "%" tidak
        // menampilkan semua baris.
        $konsumenFilter = trim((string) $request->query('konsumen', ''));
        $konsumenValid = $konsumenFilter !== '' && mb_strlen($konsumenFilter) <= 60
            ? $konsumenFilter
            : null;
        $konsumenLike = $konsumenValid !== null
            ? '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $konsumenValid) . '%'
            : null;

        // Filter METODE: daftar eksplisit (Deposit ikut), bukan string mentah
        // dari query string masuk ke WHERE.
        $metodeFilter = (string) $request->query('metode', '');
        $metodeValid = in_array($metodeFilter, ['Tunai', 'Debit', 'Transfer', 'QRIS BRI', 'Deposit'], true)
            ? $metodeFilter
            : null;


        // "Status Rolling Saldo Akhir" - kalau sesi kas yang PALING BARU
        // ditutup (tanggal berapa pun sebelum hari ini, bukan cuma kemarin
        // persis - jaga-jaga ada hari libur/lewat tanpa buka kas) ditutup
        // dengan status 'Rolling', saldo fisik hasil hitungannya dibawa
        // lanjut jadi SARAN saldo awal hari ini (tetap bisa ditimpa manual
        // di prompt "Buka Saldo Kasir" - bukan otomatis dipaksakan).
        $saldoRolling = null;
        $kasSebelumnya = null;
        if (!$kasAktif) {
            // Tanpa filter tanggal, sama seperti guard di storeKas(). Filter
            // tgl_kas < hari_ini membuat sesi yang baru saja ditutup di hari
            // yang sama tidak terlihat, sehingga saran menunjuk ke sesi yang
            // sudah lama - padahal uangnya masih di laci itu juga.
            $kasSebelumnya = DB::table('kas_harian')
                ->where('status_lock', 'closed')
                ->orderByDesc('waktu_tutup')
                ->first();
            if ($kasSebelumnya) {
                // Acuan isi laci berlaku untuk DUA status, bukan cuma Rolling.
                // Sebelumnya hanya 'Rolling' yang jadi acuan, padahal closing
                // "Tidak Rolling" juga bisa menyisakan uang di laci
                // (sisa_modal_laci = fisik - setoran) - akibatnya sisa laci itu
                // tidak pernah muncul lagi saat buka saldo dan kasir mengetik
                // angkanya dari ingatan tanpa dijaga sistem.
                //   - Rolling       : seluruh fisik tetap di laci.
                //   - Tidak Rolling : sisa_modal_laci (0 = laci kosong, mulai
                //                     saldo baru).
                // Baris pra-migrasi setoran (2026-11-05) aman: Tidak Rolling
                // memang berarti laci dikosongkan, dan Rolling fallback ke
                // saldo_fisik.
                $saldoRolling = $kasSebelumnya->status_rolling === 'Rolling'
                    ? (float) $kasSebelumnya->saldo_fisik
                    : (float) $kasSebelumnya->sisa_modal_laci;
            }
        }

        $mutasi = DB::table('pembayaran_riwayat')
            ->join('transaksi', 'pembayaran_riwayat.id_transaksi', '=', 'transaksi.id_transaksi')
            ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
            ->leftJoin('bank_perusahaan', 'pembayaran_riwayat.id_bank', '=', 'bank_perusahaan.id_bank')
            ->leftJoin(
                DB::raw('(SELECT id_transaksi, SUM(nominal) AS jml_terbayar FROM pembayaran_riwayat WHERE voided_at IS NULL GROUP BY id_transaksi) pr'),
                'pr.id_transaksi', '=', 'transaksi.id_transaksi'
            )
            // Baris hasil koreksi metode (void) tidak lagi pembayaran sah -
            // penggantinya tampil sebagai baris tersendiri dengan keterangan
            // "Koreksi metode (...)", jadi jangan dobel di rekap ini.
            ->whereNull('pembayaran_riwayat.voided_at')
            ->whereBetween('pembayaran_riwayat.tgl_bayar', [$tglDari . ' 00:00:00', $tglSampai . ' 23:59:59'])
            ->when($konsumenLike !== null, fn ($q) => $q->where('konsumen.nama_konsumen', 'like', $konsumenLike))
            ->when($metodeValid !== null, fn ($q) => $q->where('pembayaran_riwayat.metode', $metodeValid))
            // Status turunan, bukan kolom salinan - supaya badge di daftar
            // mutasi dan badge di Monitoring Kasir tidak pernah berbeda untuk
            // nota yang sama.
            ->select('pembayaran_riwayat.*', 'transaksi.nomor_nota', 'transaksi.status_nota', 'konsumen.nama_konsumen', 'bank_perusahaan.nama_bank', 'bank_perusahaan.nomor_rekening')
            ->selectRaw(StatusPembayaran::sqlCase('transaksi.total_bayar', 'COALESCE(pr.jml_terbayar, 0)') . ' as display_status_pembayaran')
            ->orderBy('pembayaran_riwayat.tgl_bayar', 'desc')
            ->get();

        // "Kas Tidak Terduga" - mutasi tunai yang tidak terikat nota (lihat
        // migrasi create_kas_manual_table). Ditampilkan terpisah dari
        // $mutasi (yang murni pembayaran_riwayat/nota) supaya kolom-kolom
        // yang tidak relevan (Nota, Konsumen, Metode) tidak perlu dipaksakan
        // ada isinya untuk baris ini.
        $mutasiManual = DB::table('kas_manual')
            ->join('users', 'kas_manual.id_user', '=', 'users.id_user')
            ->whereBetween('kas_manual.waktu', [$tglDari . ' 00:00:00', $tglSampai . ' 23:59:59'])
            ->select('kas_manual.*', 'users.username as dicatat_oleh')
            ->orderBy('kas_manual.waktu', 'desc')
            ->get();

        $data_kas = collect([(object) [
            'nominal_tunai' => $mutasi->where('metode', 'Tunai')->sum('nominal'),
            'nominal_transfer' => $mutasi->whereIn('metode', ['Transfer', 'QRIS BRI'])->sum('nominal'),
            'nominal_debit' => $mutasi->where('metode', 'Debit')->sum('nominal'),
            'nominal_manual_masuk' => $mutasiManual->where('status', 'Masuk')->sum('nominal'),
            'nominal_manual_keluar' => $mutasiManual->where('status', 'Keluar')->sum('nominal'),
        ]]);

        // Sesi yang baru saja ditutup (id_kas datang dari flash simpanClosing).
        // Kalau kasir sudah membuka sesi baru di sebelum sempat mencetak, flash
        // ini sudah habis. Untuk sesi yang barusan ditutup, pintasan ke
        // Laporan Kas (filter status_lock=closed) ada di halaman Kelola Kas, dan
        // Laporan Kas itu punya tombol print per sesi.
        $kasBaruDitutup = null;
        if ($idBaru = session('kas_baru_ditutup')) {
            $kasBaruDitutup = DB::table('kas_harian')
                ->leftJoin('users', 'kas_harian.id_user', '=', 'users.id_user')
                ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
                ->where('kas_harian.id_kas', $idBaru)
                ->select('kas_harian.*', DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_kasir'))
                ->first();
        }

        // Master rekening bank untuk pilihan koreksi metode -> Transfer.
        $daftarBank = DB::table('bank_perusahaan')->orderBy('nama_bank')->get();

        return view('kasir.kelola_kas', compact(
            'kasAktif',
            'mutasi',
            'mutasiManual',
            'data_kas',
            'tglDari',
            'tglSampai',
            'hari_ini',
            'konsumenValid',
            'metodeValid',
            'saldoRolling',
            'kasSebelumnya',
            'kasBaruDitutup',
            'daftarBank',
            'waitingCount'
        ));
    }

    /**
     * Tanggal query "YYYY-MM-DD" yang valid, selain itu null.
     *
     * Dipakai filter tanggal Kelola Kas supaya nilai aneh dari query string
     * diabaikan (bukan error 500) sekaligus mencegah tanggal palsu masuk ke
     * whereBetween. Format saja tidak cukup: "2026-13-40" berbentuk tanggal
     * tetapi bukan tanggal nyata, dan Carbon::parse di view akan meledak.
     */
    private function tanggalValid($nilai): ?string
    {
        if (! is_string($nilai) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return null;
        }

        $tanggal = \DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);

        return $tanggal !== false && $tanggal->format('Y-m-d') === $nilai ? $nilai : null;
    }

    /**
     * Koreksi metode pembayaran nota (mis. uang tunai salah diinput Transfer).
     * Sesi kas masih terbuka -> dieksekusi langsung (pemilik sesi membetulkan
     * kesalahannya sendiri hari itu, tetap teraudit penuh). Sesi kas sudah
     * ditutup -> diajukan lewat Approval Workflow ('koreksi_pembayaran_nota')
     * karena yang disentuh catatan sesi yang sudah dibekukan closing.
     */
    public function koreksiMetodeBayar(Request $request, $idPembayaran)
    {
        $data = $request->validate([
            'metode_pembayaran' => 'required|in:Tunai,Debit,Transfer,QRIS BRI',
            'id_bank'           => 'nullable|integer|exists:bank_perusahaan,id_bank',
            'alasan'            => 'required|string|min:5|max:500',
        ]);

        $pembayaran = DB::table('pembayaran_riwayat')->where('id_pembayaran', $idPembayaran)->first();
        if (!$pembayaran) {
            abort(404);
        }
        if ($pembayaran->voided_at) {
            return back()->with('error', 'Pembayaran ini sudah pernah di-void/dikoreksi - pakai baris penggantinya.');
        }
        if ($pembayaran->metode === $data['metode_pembayaran']) {
            return back()->with('error', 'Metode baru sama dengan metode lama - tidak ada yang perlu dikoreksi.');
        }

        // Deposit menyentuh saldo nyata pelanggan - jalurnya manual, bukan koreksi otomatis.
        if ($pembayaran->metode === 'Deposit' || $data['metode_pembayaran'] === 'Deposit') {
            return back()->with('error', 'Koreksi yang menyentuh Deposit tidak didukung otomatis. Gunakan jalur deposit manual dengan bantuan Administrator.');
        }

        $kas = \App\Services\KoreksiPembayaranService::sesiPembayaran($pembayaran);
        if (!$kas) {
            return back()->with('error', 'Sesi kas dari pembayaran ini tidak bisa dipastikan (data lama). Minta Administrator mengoreksinya manual lewat jurnal umum.');
        }

        if ($kas->status_lock === 'closed') {
            \App\Services\ApprovalService::ajukan(
                'koreksi_pembayaran_nota',
                'pembayaran_riwayat',
                (int) $idPembayaran,
                ['metode_baru' => $data['metode_pembayaran'], 'id_bank_baru' => $data['id_bank'] ?? null, 'alasan' => $data['alasan']],
                "Koreksi metode pembayaran Rp " . number_format((float) $pembayaran->nominal, 0, ',', '.')
                    . ": {$pembayaran->metode} -> {$data['metode_pembayaran']} (sesi kas sudah ditutup)"
            );

            return back()->with('success', 'Koreksi diajukan - menunggu persetujuan Administrator karena sesi kasnya sudah ditutup.');
        }

        try {
            \App\Services\KoreksiPembayaranService::koreksiMetode(
                (int) $idPembayaran,
                $data['metode_pembayaran'],
                $data['id_bank'] ?? null,
                $data['alasan']
            );
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\PesanError::untuk($e, 'Gagal mengoreksi pembayaran.'));
        }

        return back()->with('success', 'Metode pembayaran dikoreksi: ' . $pembayaran->metode . ' -> ' . $data['metode_pembayaran']
            . '. Uang fisik menyesuaikan klasifikasi barunya - bila berpindah dari/ke Tunai, pastikan isi laci benar-benar sesuai.');
    }

    /**
     * "Kas Tidak Terduga" - catat mutasi tunai yang tidak terikat nota
     * (pengeluaran operasional dadakan, kas masuk di luar penjualan).
     * Mengikuti referensi form "Alur Kas Kasir": Keterangan, Status
     * (Debet/Kas Masuk atau Kredit/Kas Keluar), Nominal - selalu Tunai
     * (uang fisik di laci), tidak ada pilihan metode seperti pembayaran
     * nota.
     */
    public function storeKasManual(Request $request)
    {
        $request->validate([
            'keterangan' => 'required|string|max:500',
            'status'     => 'required|in:Masuk,Keluar',
            'nominal'    => 'required|numeric|min:1',
        ]);

        DB::beginTransaction();
        try {
            $kas = KasSesiService::aktifUntukTransaksi();

            if (!$kas) {
                throw new \Exception(KasSesiService::alasanTerblokir() ?? 'Kasir belum dibuka! Silakan buka kas terlebih dahulu.');
            }

            // Sama seperti prosesBayar() - kas manual (mutasi tunai di luar
            // nota) cuma boleh dicatat oleh PEMILIK sesi kas yang aktif.
            if ((int) $kas->id_user !== (int) auth()->id()) {
                throw new \Exception('Anda tidak dapat melakukan transaksi. Cek kembali saldo kas kasir Anda. Kas kasir akan terus berjalan sebelum terjadi closing kas kasir.');
            }

            if ($request->status === 'Keluar') {
                KasSesiService::pastikanLaciCukup($kas, (float) $request->nominal);
            }

            $idKasManual = DB::table('kas_manual')->insertGetId([
                'id_kas'      => $kas->id_kas,
                'waktu'       => now(),
                'keterangan'  => $request->keterangan,
                'status'      => $request->status,
                'nominal'     => $request->nominal,
                'id_user'     => Auth::id(),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            AccountingService::postKasManual('KAS-MANUAL-' . $idKasManual, (float) $request->nominal, $request->status);

            DB::commit();
            return redirect()->route('kasir.kelola')->with('success', 'Mutasi kas tidak terduga berhasil dicatat.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('kasir.kelola')->with('error', \App\Support\PesanError::untuk($e, 'Gagal mencatat'));
        }
    }

   public function storeKas(Request $request)
{
    // P0-1: endpoint sekarang POST + CSRF (lihat routes/web.php &
    // kelola_kas.blade.php). Nominal divalidasi numerik di server -
    // sebelumnya cuma 'required' lalu langsung str_replace titik.
    $request->validate([
        'jumlah' => 'required|numeric|min:0',
        // Wajib HANYA kalau saldo awal berbeda dari isi laci sesi sebelumnya.
        // Dicek di dalam transaksi, bukan di sini, karena bergantung pada
        // sesi mana yang terakhir ditutup.
        'keterangan_pembukaan' => 'nullable|string|max:500',
    ]);
    $nominal = (float) str_replace('.', '', $request->jumlah);
    $keteranganPembukaan = (string) $request->keterangan_pembukaan;

    if ($nominal < 0) {
        return redirect()->route('kasir.kelola')->with('error', 'Nominal saldo awal tidak boleh negatif.');
    }

    // Hari Minggu = kas libur (bisa dinonaktifkan admin di Pengaturan
    // Aplikasi) - dicek PALING AWAL sebelum guard eksklusivitas di bawah,
    // supaya pesannya jelas menunjuk alasan hari libur, bukan "sudah dibuka
    // orang lain" yang membingungkan.
    if ($alasanLibur = \App\Services\JamKerjaService::alasanTutup()) {
        return redirect()->route('kasir.kelola')->with('error', 'Open Saldo tidak bisa dilakukan. ' . $alasanLibur);
    }

    // Open saldo bersifat EKSKLUSIF - hanya SATU sesi kas boleh aktif dalam
    // satu waktu, SIAPA PUN rolenya (termasuk Administrator). Sebelumnya
    // pengecekan ini hanya melihat kas milik user yang sedang login sendiri
    // (where id_user = auth()->id()), jadi Administrator tetap bisa buka
    // sesi kas KEDUA sementara punya Kasir masih terbuka - akibatnya dua
    // sesi kas aktif bersamaan, dan prosesBayar()/storeKasManual() (yang
    // mencari kas aktif tanpa peduli siapa pemiliknya) diam-diam mencatat
    // pembayaran ke SALAH SATU sesi secara tidak menentu, mengacaukan
    // pertanggungjawaban uang fisik per kasir. Sekarang dicek GLOBAL: kas
    // aktif milik siapa pun (termasuk diri sendiri) memblokir open saldo
    // baru sampai sesi itu di-closing.
    // Cek + insert di atas dibungkus transaksi, dan sebelum cek dilakukan
    // kita lockForUpdate() baris app_settings (selalu ada persis 1 baris)
    // sebagai "mutex" global. Tanpa ini, dua request storeKas() yang hampir
    // bersamaan bisa sama-sama lolos SELECT "belum ada kas aktif" sebelum
    // salah satu sempat INSERT - hasilnya dua sesi kas open sekaligus,
    // padahal baris di atas justru menegaskan itu harus eksklusif. Karena
    // belum ada baris kas_harian yang bisa di-lock (sesi barunya belum
    // ada), app_settings dipakai sebagai baris pengganti untuk lock.
    try {
        return DB::transaction(function () use ($nominal, $keteranganPembukaan) {
        DB::table('app_settings')->lockForUpdate()->first();

        $kasAktifSiapaPun = KasSesiService::aktif();

        if ($kasAktifSiapaPun) {
            $tglBuka = \Carbon\Carbon::parse($kasAktifSiapaPun->tgl_kas)->format('d/m/Y');
            if ((int) $kasAktifSiapaPun->id_user === (int) auth()->id()) {
                return redirect()->route('kasir.kelola')->with('error', "Sesi kas Anda (dibuka {$tglBuka}) masih berjalan dan belum di-closing. Lakukan closing kas dulu sebelum membuka sesi baru.");
            }
            $namaKasirAktif = DB::table('users')
                ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
                ->where('users.id_user', $kasAktifSiapaPun->id_user)
                ->select(DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama'))
                ->value('nama') ?? 'pengguna lain';
            return redirect()->route('kasir.kelola')->with('error', "Sesi kas milik {$namaKasirAktif} (dibuka {$tglBuka}) belum di-closing. Hanya satu sesi kas yang boleh aktif dalam satu waktu - closing dulu sebelum membuka sesi baru (Administrator dapat menutup paksa).");
        }

        // Saldo awal yang diketik harus sama dengan UANG YANG BENAR-BENAR
        // masih di laci. Sesi tertutup terakhir adalah acuannya, DUA-DUANYA
        // status:
        //   - Rolling       : seluruh saldo fisik tetap di laci.
        //   - Tidak Rolling : yang tersisa di laci = sisa_modal_laci
        //                     (fisik - setoran); 0 berarti laci dikosongkan.
        // Sebelumnya hanya Rolling yang jadi acuan - padahal data nyata
        // menunjukkan semua closing memilih "Tidak Rolling" dengan sisa laci
        // Rp 300.000+ tetap di laci, sehingga guard ini TIDAK PERNAH jalan.
        // Baris pra-migrasi setoran (2026-11-05) aman: Tidak Rolling memang
        // berarti laci dikosongkan (sisa_modal_laci default 0), dan Rolling
        // legacy fallback ke saldo_fisik.
        //
        // Tanpa guard ini, selisih saat buka kas hilang tanpa jejak. Bukti
        // nyata: sesi #2 ditutup dengan isi laci Rp436.193, lalu sesi #3
        // dibuka dengan saldo_awal Rp100.000 - sistem diam saja dan
        // Rp336.193 tidak tercatat di mana pun.
        //
        // ACUAN = sesi tertutup yang paling baru, TANPA filter tanggal.
        // Filter lama tgl_kas < hari_ini hanya benar untuk "bawa saldo dari
        // sebelum hari ini", tapi salah begitu kasir menutup lalu membuka
        // sesi di hari yang sama: sesi yang baru ditutup tgl_kas-nya sama
        // dengan hari ini sehingga tidak terlihat, dan acuan jatuh ke sesi
        // yang lebih lama. Akibatnya saldo yang BENAR justru ditolak minta
        // alasan - persis skenario yang paling sering dipakai kasir.
        // Karena hanya satu sesi boleh aktif sekaligus, sesi tertutup
        // terakhir menurut waktu_tutup selalu isi uang yang ada di laci.
        $kasSebelumnya = DB::table('kas_harian')
            ->where('status_lock', 'closed')
            ->orderByDesc('waktu_tutup')
            ->first();

        $isiLaciSebelumnya = null;
        if ($kasSebelumnya) {
            $isiLaciSebelumnya = $kasSebelumnya->status_rolling === 'Rolling'
                ? (float) $kasSebelumnya->saldo_fisik
                : (float) ($kasSebelumnya->sisa_modal_laci ?? 0);
        }

        // 0.005 tolerateansi floating point; selisih 1 rupiah pun tetap
        // dianggap berbeda karena uang tidak pernah berdesimal.
        $beda = $isiLaciSebelumnya !== null && abs($nominal - $isiLaciSebelumnya) > 0.005;

        if ($beda && trim((string) $keteranganPembukaan) === '') {
            $tgl = \Carbon\Carbon::parse($kasSebelumnya->tgl_kas)->format('d/m/Y');
            $statusAcuan = $kasSebelumnya->status_rolling === 'Rolling'
                ? 'status Rolling (saldo akhir dipakai lanjut)'
                : 'status Tidak Rolling (sisa modal laci)';
            return redirect()->route('kasir.kelola')->with('error', 'Saldo awal Rp '
                . number_format($nominal, 0, ',', '.')
                . ' TIDAK sama dengan uang yang tersisa di laci sesi terakhir ('
                . $tgl . ', ' . $statusAcuan . ') yang Rp ' . number_format($isiLaciSebelumnya, 0, ',', '.')
                . ' - selisih Rp ' . number_format(abs($nominal - $isiLaciSebelumnya), 0, ',', '.')
                . '. Hitung ulang uang di laci. Kalau memang berbeda, isi alasan pembukaannya.');
        }

        DB::table('kas_harian')->insert([
            'tgl_kas'     => now()->format('Y-m-d'),
            'id_user'     => auth()->id(),
            'saldo_awal'  => $nominal,
            'saldo_akhir' => $nominal,
            'status_lock' => 'open',
            'keterangan_pembukaan' => $beda ? trim($keteranganPembukaan) : null,
            'created_at'  => now(),
            'updated_at'  => now()
        ]);

        $pesan = $beda
            ? ' Kas Berhasil Dibuka dengan catatan selisih: ' . $keteranganPembukaan
            : '';

        // Setelah simpan, lempar ke halaman monitoring
        return redirect()->route('kasir.index')->with('success', 'Kas Berhasil Dibuka!' . $pesan);
        });
    } catch (\Throwable $e) {
        return redirect()->route('kasir.kelola')->with('error', \App\Support\PesanError::untuk($e, 'Gagal membuka kas'));
    }
}
/**
 * Rombak total mengikuti referensi "Closing Alur Kas Kasir" milik pemilik
 * aplikasi - rekap nota HARI INI per Mesin/Divisi (sebelumnya cuma rincian
 * pemasukan per metode bayar, tidak ada gambaran nota apa saja yang masuk
 * hari ini). "Nota Penjualan Barang"/"Piutang Penjualan Barang" di
 * referensi SENGAJA TIDAK direplikasi - app ini cuma py satu jenis
 * transaksi (transaksi+transaksi_detail, mencakup produk & jasa
 * sekaligus), tidak ada jalur "penjualan barang" terpisah dari "nota
 * order" seperti sistem lama pemilik aplikasi, jadi bagian itu tidak py
 * padanan data nyata untuk ditampilkan (bukan dihilangkan sengaja,
 * memang tidak ada). Begitu juga "Status Rolling Saldo Akhir" & "Bayar DP
 * Transaksi Ref" - tidak py alur kerja yang jelas padanannya di app ini,
 * jadi tidak dipaksakan dibangun tanpa tahu maksud pastinya.
 */
public function previewClosing()
{
    $hari_ini = now()->toDateString();
    $kas = KasSesiService::aktif();

    // Proteksi: Tidak bisa closing jika tidak ada kas aktif
    if (!$kas) {
        return redirect()->route('kasir.kelola')->with('error', 'Tidak ada alur kas aktif yang bisa ditutup!');
    }

    // Closing: pemilik sesi, atau Administrator (tutup paksa, mis. kasir lupa closing).
    if (!self::bolehTutup($kas)) {
        return redirect()->route('kasir.kelola')->with('error', 'Sesi kas ini milik kasir lain. Hanya pemilik sesi atau Administrator yang dapat melakukan closing.');
    }
    $mulaiSesi = KasSesiService::mulai($kas);
    $akhirSesi = KasSesiService::akhir($kas);
    $tutupPaksa = (int) $kas->id_user !== (int) auth()->id();

    // Pagar closing: sesi kas tidak boleh ditutup selama masih ada nota di
    // Antrean Baru (menunggu diterima kasir). Query-nya sama persis dengan
    // waitingList() & $waitingCount di index(), jadi daftar yang dilihat
    // kasir dan alasan closing ditolak selalu merujuk kumpulan nota yang sama.
    $antreanClosing = $this->antreanMenungguKasir();

    // REKAP TRANSAKSI - nota yang ORDER-nya dibuat hari ini (tgl_order),
    // dipecah per Mesin/Divisi produk (Jasa & produk tanpa mesin masuk
    // "Jasa / Lain-lain"). Ini "Nota Order Cetak" di referensi.
    //
    // Divisi yang TIDAK ada pekerjaannya tetap dimunculkan dengan angka nol.
    // Versi sebelumnya hanya/grouping dari transaksi_detail, jadi divisi
    // sepi lenyap dari laporan - padahal absennya itu informasi: divisi itu
    // tidak menerima order hari ini. Kalau daftar divisi ikut berubah-ubah
    // setiap hari, operator tidak bisa membandingkan hari ini dengan kemarin.
    $omzetPerDivisi = DB::table('transaksi_detail')
        ->join('transaksi', 'transaksi_detail.id_transaksi', '=', 'transaksi.id_transaksi')
        ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
        ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
        ->where('transaksi.tgl_order', '>=', $mulaiSesi)
        ->where('transaksi.status_nota', '!=', 'Dibatalkan')
        ->select(
            DB::raw("COALESCE(mesin.nama_mesin, 'Jasa / Lain-lain') as kategori"),
            // Setelah diskon nota, supaya piutang = total nota - terbayar (diskon bukan piutang).
            DB::raw('SUM(' . \App\Support\OmzetBersih::sql('transaksi_detail', 'transaksi') . ') as total')
        )
        ->groupBy('kategori')
        ->get()
        ->keyBy('kategori');

    // Sumber daftar divisi adalah tabel mesin, bukan hasil transaksi - supaya
    // lengkap dan tidak bergantung pada ada/tidaknya order.
    $semuaDivisi = DB::table('mesin')->orderBy('nama_mesin')->pluck('nama_mesin');

    // Bucket "Jasa / Lain-lain" tidak punya baris di tabel mesin (produk tanpa
    // mesin, atau baris jasa), jadi ditambahkan kalau memang ada isinya.
    $divisiAda = $omzetPerDivisi->keys()->reject(fn ($k) => $semuaDivisi->contains($k))->values();

    $rekapKategori = $semuaDivisi->concat($divisiAda)
        ->map(fn ($nama) => (object) [
            'kategori' => $nama,
            'total' => (float) ($omzetPerDivisi[$nama]->total ?? 0),
            'ada_order' => isset($omzetPerDivisi[$nama]),
        ])
        // Yang ada pekerjaannya dulu, lalu yang nol - diurutkan nama supaya
        // posisinya tidak bergeser antar hari.
        ->sortBy([['ada_order', 'desc'], ['total', 'desc'], ['kategori', 'asc']])
        ->values();

    $totalNotaOrder = (float) $rekapKategori->sum('total');

    // Piutang Nota Order - sisa tagihan (belum dibayar) KHUSUS dari nota
    // yang order-nya dibuat hari ini (bukan seluruh piutang lama).
    $notaHariIni = DB::table('transaksi')
        ->where('tgl_order', '>=', $mulaiSesi)
        ->where('status_nota', '!=', 'Dibatalkan')
        ->select('id_transaksi', 'total_bayar')
        ->get();
    $totalTerbayarNotaHariIni = DB::table('pembayaran_riwayat')
        ->whereIn('id_transaksi', $notaHariIni->pluck('id_transaksi'))
        ->whereNull('voided_at')
        ->sum('nominal');
    $piutangNotaOrder = max(0, $totalNotaOrder - (float) $totalTerbayarNotaHariIni);
    $totalPendapatan = $totalNotaOrder - $piutangNotaOrder;

    // REKAP PEMBAYARAN - seluruh pembayaran yang diterima HARI INI (tgl_bayar),
    // dipecah: "Bayar Pelunasan" (melunasi/mencicil nota yang ORDER-nya dari
    // hari-hari SEBELUMNYA) vs "Bayar Transaksi Hari Ini" (nota yang order &
    // bayarnya sama-sama hari ini).
    $pembayaranHariIni = DB::table('pembayaran_riwayat')
        ->join('transaksi', 'pembayaran_riwayat.id_transaksi', '=', 'transaksi.id_transaksi')
        ->where('pembayaran_riwayat.tgl_bayar', '>=', $mulaiSesi)
        ->where('pembayaran_riwayat.tgl_bayar', '<=', $akhirSesi)
        ->whereNull('pembayaran_riwayat.voided_at')
        ->select('pembayaran_riwayat.nominal', 'pembayaran_riwayat.metode', 'transaksi.tgl_order')
        ->get();
    // Pelunasan = nota yang dibuat SEBELUM sesi ini dimulai; sisanya transaksi sesi ini.
    $bayarPelunasan = (float) $pembayaranHariIni->filter(fn ($p) => \Carbon\Carbon::parse($p->tgl_order)->lt($mulaiSesi))->sum('nominal');
    $bayarHariIni = (float) $pembayaranHariIni->filter(fn ($p) => !\Carbon\Carbon::parse($p->tgl_order)->lt($mulaiSesi))->sum('nominal');

    // Hitung Rincian Pemasukan dari Riwayat Pembayaran (per metode, seluruh
    // pembayaran hari ini apa pun tanggal order-nya - dipakai utk mutasi laci).
    $pemasukan = DB::table('pembayaran_riwayat')
        ->where('tgl_bayar', '>=', $mulaiSesi)
        ->where('tgl_bayar', '<=', $akhirSesi)
        ->whereNull('voided_at')
        ->select(
            DB::raw("SUM(CASE WHEN metode = 'Tunai' THEN nominal ELSE 0 END) as tunai_masuk"),
            DB::raw("SUM(CASE WHEN metode IN ('Transfer', 'QRIS BRI') THEN nominal ELSE 0 END) as transfer_masuk"),
            DB::raw("SUM(CASE WHEN metode = 'Debit' THEN nominal ELSE 0 END) as debit_masuk"),
            DB::raw("SUM(CASE WHEN metode = 'Deposit' THEN nominal ELSE 0 END) as deposit_masuk")
        )->first();

    // "Kas Tidak Terduga" - satu-satunya sumber pengeluaran tunai riil di
    // app ini (nota selalu pemasukan, tidak pernah pengeluaran).
    $manual = DB::table('kas_manual')
        ->where('id_kas', $kas->id_kas)
        ->select(
            DB::raw("SUM(CASE WHEN status = 'Masuk' THEN nominal ELSE 0 END) as manual_masuk"),
            DB::raw("SUM(CASE WHEN status = 'Keluar' THEN nominal ELSE 0 END) as manual_keluar")
        )->first();
    $manualMasuk = (float) ($manual->manual_masuk ?? 0);
    $pengeluaran_tunai = (float) ($manual->manual_keluar ?? 0);

    // Kalkulasi Saldo Akhir Laci (Hanya Tunai - Transfer/Debit/Deposit tidak
    // pernah menyentuh uang fisik di laci).
    $saldo_akhir_sistem = ($kas->saldo_awal + $pemasukan->tunai_masuk + $manualMasuk) - $pengeluaran_tunai;

    // Daftar akun tujuan setoran (semua akun aktif kecuali Kas sendiri) -
    // dipakai untuk mutasi kas closing (transfer Kas -> akun tujuan).
    $akunTujuanList = DB::table('bag_akun')
        ->where('is_active', 1)
        ->where('kode_akun', '!=', '1000')
        ->orderBy('kode_akun')
        ->get(['kode_akun', 'nama_akun', 'tipe_akun']);

    return view('kasir.preview_closing', compact(
        'kas', 'pemasukan', 'pengeluaran_tunai', 'saldo_akhir_sistem',
        'rekapKategori', 'totalNotaOrder', 'piutangNotaOrder', 'totalPendapatan',
        'bayarPelunasan', 'bayarHariIni', 'manualMasuk', 'mulaiSesi', 'tutupPaksa',
        'akunTujuanList', 'antreanClosing'
    ));
}

public function simpanClosing(Request $request)
{
    $request->validate([
        'status_rolling' => 'required|in:Rolling,Tidak Rolling',
        // Uang laci yang disetor/diambil wajib punya penerima yang jelas.
        'disetor_kepada' => 'nullable|required_if:status_rolling,Tidak Rolling|max:100',
        // Setoran modal laci: jumlah yang disetor ke akun tujuan (bukan biaya)
        // dan sisa modal laci yang tertinggal untuk sesi berikutnya.
        'jumlah_disetor' => 'nullable|numeric|min:0',
        'sisa_modal_laci' => 'nullable|numeric|min:0',
        'akun_tujuan' => 'nullable|string|max:10',
    ]);

    // Closing SELALU boleh (termasuk hari Minggu libur): sesi kas tetap open
    // sampai di-closing, jadi sesi yang dibuka hari Sabtu harus bisa ditutup.

    $id_kas = $request->id_kas;
    $saldo_fisik = (float) str_replace('.', '', $request->saldo_fisik ?? 0);

    if ($saldo_fisik < 0) {
        return back()->with('error', 'Saldo fisik tidak boleh negatif.');
    }

    DB::beginTransaction();
    try {
        // Lock row supaya dua klik "Verifikasi & Kunci Kasir" yang hampir
        // bersamaan tidak sama-sama lolos menutup kas yang sama.
        $kas = DB::table('kas_harian')->where('id_kas', $id_kas)->lockForUpdate()->first();

        if (!$kas) {
            throw new \Exception('Sesi kas tidak ditemukan.');
        }
        if ($kas->status_lock === 'closed') {
            throw new \Exception('Sesi kas ini sudah ditutup sebelumnya.');
        }
        if (!self::bolehTutup($kas)) {
            throw new \Exception('Hanya pemilik sesi kas atau Administrator yang dapat melakukan closing.');
        }
        $tutupPaksa = (int) $kas->id_user !== (int) auth()->id();
        if ($tutupPaksa && trim((string) $request->keterangan) === '') {
            throw new \Exception('Tutup paksa sesi kas milik kasir lain wajib disertai alasan pada kolom keterangan.');
        }

        // Pagar utama (server-side): closing ditolak selama masih ada nota di
        // Antrean Baru. Halaman preview sudah menonaktifkan tombol, tapi
        // pengecekan ini tetap wajib - request POST bisa dikirim ulang dari
        // tab lama, dan status antrean bisa berubah setelah halaman dibuka.
        $antrean = $this->antreanMenungguKasir();
        if ($antrean->isNotEmpty()) {
            $contoh = $antrean->take(3)->pluck('nomor_nota')->implode(', ');
            throw new \Exception(
                'Kas belum bisa ditutup: masih ada ' . $antrean->count() . ' nota di Antrean Baru'
                . ($contoh !== '' ? ' (' . $contoh . ($antrean->count() > 3 ? ', ...' : '') . ')' : '')
                . '. Terima atau batalkan nota tersebut dulu, lalu ulangi closing.'
            );
        }

        $mulaiSesi = KasSesiService::mulai($kas);

        // Total pemasukan DIHITUNG ULANG dari pembayaran_riwayat di server
        // (bukan dipercaya dari hidden field), sama seperti previewClosing() -
        // supaya laporan yang tersimpan permanen tidak bisa diselipi angka
        // yang tidak sesuai riwayat pembayaran sesungguhnya.
        $pemasukan = DB::table('pembayaran_riwayat')
            ->where('tgl_bayar', '>=', $mulaiSesi)
            ->where('tgl_bayar', '<=', now())
            ->whereNull('voided_at')
            ->select(
                DB::raw("SUM(CASE WHEN metode = 'Tunai' THEN nominal ELSE 0 END) as tunai_masuk"),
                DB::raw("SUM(CASE WHEN metode IN ('Transfer', 'QRIS BRI') THEN nominal ELSE 0 END) as transfer_masuk"),
                DB::raw("SUM(CASE WHEN metode = 'Debit' THEN nominal ELSE 0 END) as debit_masuk")
            )->first();

        $tunaiMasuk = (float) ($pemasukan->tunai_masuk ?? 0);
        $transferMasuk = (float) ($pemasukan->transfer_masuk ?? 0);
        $debitMasuk = (float) ($pemasukan->debit_masuk ?? 0);

        // "Kas Tidak Terduga" - lihat catatan yang sama di previewClosing().
        $manual = DB::table('kas_manual')
            ->where('id_kas', $kas->id_kas)
            ->select(
                DB::raw("SUM(CASE WHEN status = 'Masuk' THEN nominal ELSE 0 END) as manual_masuk"),
                DB::raw("SUM(CASE WHEN status = 'Keluar' THEN nominal ELSE 0 END) as manual_keluar")
            )->first();
        $manualMasuk = (float) ($manual->manual_masuk ?? 0);
        $tunaiKeluar = (float) ($manual->manual_keluar ?? 0);

        $saldoAkhirSistem = $kas->saldo_awal + $tunaiMasuk + $manualMasuk - $tunaiKeluar;
        $selisih = $saldo_fisik - $saldoAkhirSistem;

        $keterangan = trim((string) $request->keterangan);
        if (abs($selisih) >= 0.005 && $keterangan === '') {
            throw new \Exception('Selisih kas tidak nol - wajib diisi keterangan penyebabnya.');
        }
        $disetorKepada = trim((string) $request->disetor_kepada);
        if ($disetorKepada !== '') {
            $keterangan = trim($keterangan . "\nDisetor kepada: " . $disetorKepada);
        }

        // Setoran modal laci (closing). Jumlah yang disetor diambil dari laci
        // dan dipindahkan ke akun tujuan (Bank/Dana Pemilik/dll.) sebagai
        // MUTASI KAS, bukan biaya. Sisa modal laci = total fisik - setoran,
        // yang tertinggal di laci untuk sesi berikutnya.
        $jumlahDisetor = (float) str_replace('.', '', $request->jumlah_disetor ?? 0);
        if ($jumlahDisetor < 0) {
            $jumlahDisetor = 0;
        }
        if ($jumlahDisetor > $saldo_fisik) {
            throw new \Exception('Jumlah yang disetor tidak boleh melebihi total isi laci (Rp ' . number_format($saldo_fisik, 0, ',', '.') . ').');
        }
        $sisaModalLaci = $saldo_fisik - $jumlahDisetor;
        // Rolling = semua uang tetap di laci (tidak ada setoran).
        if ($request->status_rolling === 'Rolling') {
            $jumlahDisetor = 0;
            $sisaModalLaci = $saldo_fisik;
        }
        $akunTujuan = trim((string) $request->akun_tujuan);
        if ($jumlahDisetor > 0 && $akunTujuan === '') {
            throw new \Exception('Akun tujuan setoran wajib dipilih bila ada uang yang disetor.');
        }
        if ($jumlahDisetor > 0 && $akunTujuan !== '') {
            $keterangan = trim($keterangan . "\nSetoran ke akun: " . $akunTujuan . " (Rp " . number_format($jumlahDisetor, 0, ',', '.') . ")");
        }

        DB::table('kas_harian')->where('id_kas', $id_kas)->update([
            'total_tunai_masuk' => $tunaiMasuk,
            'total_transfer_masuk' => $transferMasuk,
            'total_debit_masuk' => $debitMasuk,
            'total_tunai_keluar' => $tunaiKeluar,
            'saldo_akhir' => $saldoAkhirSistem,
            'saldo_fisik' => $saldo_fisik,
            'selisih' => $selisih,
            'status_lock' => 'closed',
            'waktu_tutup' => now(),
            'keterangan_closing' => $keterangan,
            'status_rolling' => $request->status_rolling,
            'jumlah_disetor' => $jumlahDisetor,
            'sisa_modal_laci' => $sisaModalLaci,
            'akun_tujuan' => $akunTujuan !== '' ? $akunTujuan : null,
            'updated_at' => now()
        ]);

        // JURNAL SELISIH (kas lebih/kurang) - lihat kebijakan di
        // AccountingService::postSelisihKas. Diposting SEBELUM jurnal setoran
        // supaya urutannya benar: dulu buku besar disamakan dengan isi laci,
        // baru uang laci dipindahkan ke akun tujuan. Tanpa ini, selisih cuma
        // jadi angka informasi di kas_harian dan buku besar kas menyimpang
        // selamanya dari uang yang benar-benar ada di laci.
        \App\Services\AccountingService::postSelisihKas(
            'KAS-SELISIH-' . $kas->id_kas,
            $selisih,
            'Closing sesi #' . $kas->id_kas
        );

        // Catat setoran modal laci sebagai MUTASI KAS (bukan biaya) ke akun
        // tujuan yang dipilih, supaya muncul di mutasi kas dan jurnal umum
        // sebagai transfer Kas -> akun tujuan (bukan biaya lain-lain).
        if ($jumlahDisetor > 0 && $akunTujuan !== '') {
            $idKasManual = DB::table('kas_manual')->insertGetId([
                'id_kas'      => $kas->id_kas,
                'waktu'       => now(),
                'keterangan'  => 'Setoran closing (modal laci) ke akun ' . $akunTujuan . ($disetorKepada !== '' ? ' - penerima: ' . $disetorKepada : ''),
                'status'      => 'Keluar',
                'nominal'     => $jumlahDisetor,
                'id_user'     => Auth::id(),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            \App\Services\AccountingService::postSetoranKasLaci(
                'KAS-SETORAN-' . $idKasManual,
                $jumlahDisetor,
                $akunTujuan,
                $disetorKepada
            );
        }

        if ($tutupPaksa) {
            \App\Services\AuditLogger::log('updated', 'kas_harian', (int) $id_kas, ['status_lock' => 'open'], ['status_lock' => 'closed'], 'Tutup paksa sesi kas milik user #' . $kas->id_user . ': ' . $request->keterangan);
        }

        DB::commit();

        // Flash id_kas-nya supaya halaman Kelola Kas bisa langsung
        // menampilkan pilihan cetak (A4 & thermal). Opsi print bukan
        // PELENGKAP yang harus dicari-cari setelah closing - rekap harian
        // diambil tepat setelah uang dihitung, jadi pintasan ke cetak harus
        // ada di halaman yang dituju setelah closing, bukan di halaman lain.
        return redirect()->route('kasir.kelola')
            ->with('success', 'Kas Berhasil Ditutup dan Dikunci. Selisih: Rp ' . number_format($selisih, 0, ',', '.'))
            ->with('kas_baru_ditutup', (int) $id_kas);

    } catch (\Exception $e) {
        DB::rollBack();
        return back()->with('error', \App\Support\PesanError::untuk($e));
    }
}

/**
 * Nota yang masih berada di Antrean Baru - menunggu diterima kasir.
 *
 * Definisi query PERSIS sama dengan waitingList() dan $waitingCount di
 * index(): status_order 'Menunggu Kasir' dan nota belum dibatalkan. Dipakai
 * sebagai pagar closing (previewClosing & simpanClosing), supaya kas tidak
 * pernah ditutup selagi masih ada nota yang belum diproses kasir.
 */
private function antreanMenungguKasir()
{
    return DB::table('transaksi')
        ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
        ->where('transaksi.status_order', 'Menunggu Kasir')
        ->where('transaksi.status_nota', '!=', 'Dibatalkan')
        ->select(
            'transaksi.id_transaksi',
            'transaksi.nomor_nota',
            'transaksi.tgl_order',
            'konsumen.nama_konsumen'
        )
        ->orderBy('transaksi.tgl_order', 'desc')
        ->get();
}

/**
 * Cetak nota transaksi. Format kertas (thermal/a4/continuous) diambil dari
 * Pengaturan Aplikasi GLOBAL (dulu dipilih manual per transaksi lewat
 * dropdown "Nota Thermal"/"Invoice A4" - kasir tidak perlu pilih format
 * tiap kali cetak lagi, satu view yang sama, cuma CSS lebar kertasnya
 * beda, supaya tidak perlu template terpisah per format).
 */
public function printOpsi(Request $request, $id)
{
    $transaksi = DB::table('transaksi')
        ->join('konsumen', 'transaksi.id_konsumen', '=', 'konsumen.id_konsumen')
        ->leftJoin('users', 'transaksi.id_user_kasir', '=', 'users.id_user')
        ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
        ->where('transaksi.id_transaksi', $id)
        ->select(
            'transaksi.*',
            'konsumen.nama_konsumen',
            'konsumen.alamat',
            'konsumen.telepon',
            'konsumen.id_golongan',
            DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_kasir')
        )
        ->first();

    if (!$transaksi) {
        abort(404, 'Transaksi tidak ditemukan.');
    }

    // Metode hitung produk ikut diambil karena nota TIDAK mencetak ukuran
    // untuk produk ber-metode 'ukuran' (ukuran di form mengikuti ukuran
    // bahan, bisa berbeda dari file asli - lihat kasir/print_nota.blade.php).
    // Produk yang sudah dihapus (id_protek tidak ketemu) tetap aman:
    // metode_hitung_produk null, jadi ukuran tidak ikut tercetak.
    $items = DB::table('transaksi_detail')
        ->leftJoin('produk', 'transaksi_detail.id_produk', '=', 'produk.id_produk')
        ->where('transaksi_detail.id_transaksi', $id)
        // Baris Batal tidak ikut tercetak - sama dengan total nota yang
        // dihitung prosesBayar()/bayarForm() yang mengecualikan Batal, supaya
        // rincian yang tercetak tidak berjumlah lebih besar dari Grand Total.
        ->where('transaksi_detail.status_spk', '!=', 'Batal')
        ->select(
            'transaksi_detail.nama_file',
            'transaksi_detail.qty',
            'transaksi_detail.subtotal',
            'transaksi_detail.biaya_cetak',
            'transaksi_detail.biaya_desain',
            'transaksi_detail.biaya_finishing',
            'transaksi_detail.p_ukuran',
            'transaksi_detail.l_ukuran',
            'transaksi_detail.id_bahan',
            'transaksi_detail.id_produk',
            'transaksi_detail.id_jasa',
            'transaksi_detail.file_siap_cetak',
            'transaksi_detail.is_minimum_order',
            DB::raw('produk.metode_hitung as metode_hitung_produk')
        )
        ->get();

    // Harga satuan produk (dari tier harga) untuk ditampilkan di nota cetak
    // (HANYA TAMPILAN - tidak mempengaruhi penghitungan). null bila produk
    // tidak punya tier atau bukan produk (jasa/bahan custom).
    $idGolongan = (int) ($transaksi->id_golongan ?? 0);
    foreach ($items as $it) {
        $it->harga_tier = null;
        if ($it->id_produk) {
            // Tier dikenai qty dalam SATUAN HITUNG harga (m² untuk produk
            // metode 'ukuran', pcs untuk sisanya) - PERSIS rumus bayarForm()
            // & validasiItems(): (p*l/10000)*qty. Sebelumnya qty mentah (pcs)
            // dipakai untuk produk ukuran, sehingga nota bisa menampilkan
            // tarif m² dari tier yang salah.
            $qtyHitung = ($it->metode_hitung_produk === 'ukuran')
                ? round(((float) $it->p_ukuran * (float) $it->l_ukuran / 10000) * (float) $it->qty, 4)
                : (float) $it->qty;
            $tier = \App\Services\HargaService::getHargaEfektif(
                (int) $it->id_produk,
                $idGolongan,
                max($qtyHitung, 1),
                (bool) $it->file_siap_cetak
            );
            $it->harga_tier = $tier['harga_jual'] ?? 0;
            if ($it->harga_tier <= 0) {
                $it->harga_tier = null;
            }
        }
    }

    $totalTerbayar = DB::table('pembayaran_riwayat')->where('id_transaksi', $id)->whereNull('voided_at')->sum('nominal') ?? 0;
    $totalUangDiterima = (float) (DB::table('pembayaran_riwayat')->where('id_transaksi', $id)->whereNull('voided_at')->sum('uang_diterima') ?? 0);
    if ($totalUangDiterima <= 0) $totalUangDiterima = $totalTerbayar;
    $totalCetak = (float) $items->sum('biaya_cetak');
    $totalDesain = (float) $items->sum('biaya_desain');
    $totalFinishing = (float) $items->sum('biaya_finishing');

    // Pembulatan MURNI tampilan nota (lihat AppSetting::bulatkan() &
    // migrasi 2026_09_18_120000) - transaksi.total_bayar, pembayaran_riwayat,
    // dan jurnal_umum TIDAK disentuh/diubah sama sekali di sini, tetap
    // presisi asli untuk keperluan akuntansi. Krg. Bayar/Kembali di nota
    // sengaja dihitung terhadap nominal yang SUDAH dibulatkan (kalau beda)
    // - supaya nota tidak menampilkan "kembalian" yang sebenarnya cuma
    // selisih pembulatan (tidak ada uang fisik yang sungguhan dikembalikan
    // untuk selisih sekecil itu).
    $totalTagihanAsli = (float) $transaksi->total_bayar;
    $totalTagihanBulat = \App\Models\AppSetting::bulatkan($totalTagihanAsli);
    $pembulatan = $totalTagihanBulat - $totalTagihanAsli;

    // "Kembali" hanya bermakna kalau total yang sudah dibayar MELEBIHI
    // tagihan (dibayar tunai lebih lalu dikembalikan kembaliannya) - aplikasi
    // ini tidak menyimpan "uang diterima" terpisah dari "nominal diterapkan
    // ke nota" per pembayaran, jadi ini pendekatan terbaik yang bisa dihitung
    // dari data yang benar-benar ada.
    // Kembalian yang sungguh diserahkan disimpan per pembayaran (kolom kembalian); rumus lama dipertahankan
    // untuk nota lama yang tercatat sebelum kolom itu ada.
    $kembali = max(
        (float) DB::table('pembayaran_riwayat')->where('id_transaksi', $id)->whereNull('voided_at')->sum('kembalian'),
        max(0, $totalTerbayar - $totalTagihanBulat)
    );
    $kurangBayar = max(0, $totalTagihanBulat - $totalTerbayar);

    // Rincian "Uang Diterima": satu baris per pembayaran yang benar-benar
    // tercatat, lengkap dengan nominal dan metodenya (Tunai/Transfer/Debit/
    // Deposit). Baris "Total Bayar" di ringkasan hanya menjumlahkan angka,
    // sehingga kasir dan pelanggan tidak pernah bisa mencocokkan nominal di
    // nota dengan uang yang benar-benar masuk ke laci. Keterangan status
    // (LUNAS / BELUM BAYAR / DP) ikut dicetak dari aturan yang sama dengan
    // halaman kasir, supaya nota dan layar tidak pernah berbeda pendapat
    // tentang status nota ini.
    $penerimaanNota = DB::table('pembayaran_riwayat')
        ->where('id_transaksi', $id)
        ->whereNull('voided_at')
        ->orderBy('tgl_bayar')
        ->orderBy('id_pembayaran')
        ->select('nominal', 'metode', 'tgl_bayar', 'kembalian')
        ->get();

    $statusPembayaranNota = StatusPembayaran::dari((float) $transaksi->total_bayar, (float) $totalTerbayar);
    $metodePembayaranNota = $penerimaanNota->pluck('metode')->unique()->implode(', ');

    // Info deposit - dipakai buat baris "Penggunaan deposit pada transaksi
    // ini" & "Saldo deposit anda saat ini" di nota (lihat referensi user).
    $depositTerpakaiTransaksiIni = (float) DB::table('konsumen_deposit')
        ->where('id_transaksi', $id)
        ->where('tipe', 'Pemakaian')
        ->sum('nominal');
    $saldoDepositSaatIni = KonsumenDepositController::saldoUntuk((int) $transaksi->id_konsumen);
    // Blok deposit di nota cuma relevan kalau konsumen ini memang PERNAH
    // pakai deposit (di transaksi ini atau transaksi lain) - konsumen yang
    // tidak pernah sama sekali menyetor/memakai deposit tidak perlu melihat
    // baris "Saldo deposit Rp 0" yang tidak bermakna apa pun buat mereka.
    $konsumenPernahPakaiDeposit = DB::table('konsumen_deposit')->where('id_konsumen', $transaksi->id_konsumen)->exists();

    // Nota Penjualan Barang (transaksi isinya bahan baku dan/atau barang
    // custom/lainnya - tidak ada produk/jasa dari Input Order sama sekali)
    // defaultnya A4/Continuous Form, TIDAK PERNAH Thermal - permintaan
    // eksplisit user, nota jual barang lebih pas sebagai invoice
    // (A4/Continuous) daripada struk kasir sempit. Nota biasa (ada
    // produk/jasa) tetap ikut format global apa adanya. Item custom (lihat
    // PenjualanBarangController::store()) juga tidak punya id_bahan, jadi
    // cek-nya sengaja TIDAK mensyaratkan id_bahan - cukup pastikan tidak ada
    // baris id_produk/id_jasa (ciri transaksi dari Input Order).
    $settingNota = \App\Models\AppSetting::current();
    $formatGlobal = $settingNota->format_nota ?? 'a4';
    $dariPenjualanBarang = $items->isNotEmpty()
        && $items->every(fn ($i) => !$i->id_produk && !$i->id_jasa);
    $format = ($dariPenjualanBarang && $formatGlobal === 'thermal') ? 'a4' : $formatGlobal;

    // Ukuran font dari Pengaturan Aplikasi dipakai untuk CETAK SUNGGUHAN,
    // bukan hanya preview. Sengaja dibatasi continuous: thermal/A4 tetap
    // memakai nilai bawaan print-style supaya tidak berubah dari baseline.
    $fontSizeNota = $format === 'continuous'
        ? (int) ($settingNota->font_size_nota ?? 13)
        : null;

    // no-store: nota selalu dicetak dari data dan tata letak terbaru, bukan salinan lama di cache peramban.
    return response()->view('kasir.print_nota', compact(
        'transaksi', 'items', 'totalTerbayar', 'totalUangDiterima', 'format', 'fontSizeNota',
        'totalCetak', 'totalDesain', 'totalFinishing', 'kembali', 'kurangBayar',
        'totalTagihanAsli', 'totalTagihanBulat', 'pembulatan',
        'depositTerpakaiTransaksiIni', 'saldoDepositSaatIni', 'konsumenPernahPakaiDeposit',
        'penerimaanNota', 'statusPembayaranNota', 'metodePembayaranNota'
    ))->header('Cache-Control', 'no-store, max-age=0');
}

/**
 * Cetak laporan closing kasir yang SUDAH ditutup (butuh saldo_fisik/selisih,
 * jadi hanya bisa dicetak untuk sesi yang status_lock-nya 'closed').
 */
public function printReport($id, $format)
{
    // Rekap closing adalah laporan closing juga - sama seperti Laporan Kas,
    // membukanya butuh password Administrator (kecuali Administrator sendiri).
    $gerbang = app(\App\Services\GerbangLaporanClosing::class);
    if (! $gerbang->terbuka()) {
        return redirect()->route('laporan.kas.gerbang', ['cetak' => $id, 'format' => $format]);
    }

    $kas = DB::table('kas_harian')
        ->leftJoin('users', 'kas_harian.id_user', '=', 'users.id_user')
        ->leftJoin('karyawan', 'users.id_karyawan', '=', 'karyawan.id_karyawan')
        ->where('kas_harian.id_kas', $id)
        ->select('kas_harian.*', DB::raw('COALESCE(karyawan.nama_karyawan, users.username) as nama_kasir'))
        ->first();

    if (!$kas) {
        abort(404, 'Sesi kas tidak ditemukan.');
    }

    $format = $format === 'thermal' ? 'thermal' : 'a4';

    // Sesi yang belum ditutup belum punya angka fisik/selisih - cetakan tanpa
    // itu hanya setengah jadi dan bisa dipakai sebagai bukti rekonsiliasi
    // walaupun angka yang belum final.
    if ($kas->status_lock !== 'closed') {
        return redirect()->route('kasir.kelola')
            ->with('error', 'Rekap closing belum bisa dicetak untuk sesi yang masih berjalan. Selesaikan closing dulu.');
    }

    // Angka yang SUDAH tersimpan di kas_harian dipakai apa adanya (tunai,
    // transfer, debit, pengeluaran, saldo akhir, saldo fisik, selisih).
    // Dihitung ulang dari pembayaran_riwayat berisiko Cetak berbeda dari
    // yang tersimpan bila ada pembayaran terlanjur masuk ke sesi.
    //
    // Yang BELUM tersimpan dan harus dihitung ulang:
    //   - Kas Masuk / Kas Keluar manual. Kas tidak punya kolom totalnya,
    //     hanya sisa pengeluarannya (total_tunai_keluar) - jadi hasil
    //     penjumlahan di sini wajib sama seperti yang dipakai previewClosing().
    //   - Deposit. Tidak pernah ikut closing (tidak menyentuh uang fisik),
    //     tapi tetap perlu dicatat di laporan.
    $manual = DB::table('kas_manual')
        ->where('id_kas', $kas->id_kas)
        ->select(
            DB::raw("SUM(CASE WHEN status = 'Masuk' THEN nominal ELSE 0 END) as manual_masuk"),
            DB::raw("SUM(CASE WHEN status = 'Keluar' THEN nominal ELSE 0 END) as manual_keluar")
        )->first();

    $deposit = DB::table('pembayaran_riwayat')
        ->where('tgl_bayar', '>=', KasSesiService::mulai($kas))
        ->where('tgl_bayar', '<=', $kas->waktu_tutup ?: now())
        ->where('metode', 'Deposit')
        ->whereNull('voided_at')
        ->sum('nominal');

    return view('kasir.print_closing', [
        'kas' => $kas,
        'format' => $format,
        'manualMasuk' => (float) ($manual->manual_masuk ?? 0),
        'manualKeluar' => (float) ($manual->manual_keluar ?? 0),
        'depositMasuk' => (float) ($deposit ?? 0),
    ]);
}

/**
 * Riwayat proses sebuah nota - dari data yang benar-benar ada (kapan order
 * dibuat, riwayat pembayaran, status SPK tiap item saat ini). transaksi_detail
 * tidak punya kolom timestamp sama sekali, jadi "kapan status SPK berubah"
 * tidak bisa direkonstruksi - yang ditampilkan adalah status TERKINI per item,
 * bukan linimasa perubahan status (jangan berpura-pura tahu yang tidak diketahui).
 */
public function getHistory($id)
{
    $transaksi = DB::table('transaksi')->where('id_transaksi', $id)->first();

    if (!$transaksi) {
        return response()->json(['status' => 'error', 'msg' => 'Transaksi tidak ditemukan.'], 404);
    }

    $items = DB::table('transaksi_detail')
        ->where('id_transaksi', $id)
        ->select('nama_file', 'status_spk', 'qty', 'qty_cetak')
        ->get();

    $pembayaran = DB::table('pembayaran_riwayat')
        ->where('id_transaksi', $id)
        ->whereNull('voided_at')
        ->orderBy('tgl_bayar')
        ->select('nominal', 'metode', 'tgl_bayar', 'keterangan')
        ->get();

    return response()->json([
        'status' => 'success',
        'nomor_nota' => $transaksi->nomor_nota,
        'tgl_order' => $transaksi->tgl_order,
        'status_pembayaran' => $transaksi->status_pembayaran,
        'items' => $items,
        'pembayaran' => $pembayaran,
    ]);
}
    public function checkNewTransaction()
    {
        // Angka ini yang muncul sebagai notifikasi "antrean baru" di
        // halaman kasir. Kalau nota batal ikut dihitung, bunyi notifikasi
        // tetap berbunyi padahal tidak ada yang bisa dilayani - kasir
        // lalu datang ke meja dan mendapati daftar kosong.
        // Definisinya sama persis dengan $waitingCount di index() dan
        // waitingList(): order yang menunggu diterima kasir. Nota yang sudah
        // Diterima Kasir tapi belum dibayar bukan "baru" lagi.
        $count = DB::table('transaksi')
            ->where('status_order', 'Menunggu Kasir')
            ->where('status_nota', '!=', 'Dibatalkan')
            ->count();

        return response()->json(['total' => $count]);
    }
}
