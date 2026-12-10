<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Mesin;
use App\Services\AuditLogger;
use App\Services\BiayaMesinHpp;
use App\Services\BiayaOverheadHpp;
use App\Services\ListrikHpp;
use App\Support\Angka;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tarif listrik per divisi (per mesin) - halaman terpisah dari Pengaturan
 * Aplikasi supaya tarif per kWh tidak menumpuk di tab "Umum".
 *
 * Divisi di aplikasi ini = mesin (DivisiService membangun tab divisi dari
 * tabel mesin), jadi tarif disimpan di baris mesin yang menghitung printing
 * + curring. app_settings.tarif_listrik_per_kwh tetap jadi tarif default
 * untuk divisi yang belum diisi (0 / kosong).
 */
class TarifListrikDivisiController extends Controller
{
    public function index()
    {
        $tarifTersimpan = self::tarifDefault();
        $tarifDefault = BiayaMesinHpp::tarifDefaultEfektif($tarifTersimpan);
        $siapSimpan = Schema::hasColumn('mesin', 'tarif_listrik_per_kwh');
        $titik = $this->daftarTitik();
        $overhead = $this->daftarOverhead();
        $overheadAktif = $overhead->filter(fn ($o) => (bool) $o->aktif)->count();

        $baris = Mesin::orderBy('nama_mesin')->get()->map(function (Mesin $mesin) use ($tarifDefault) {
            $adalahDtf = BiayaMesinHpp::adalahDtf($mesin);
            $printingWatt = BiayaMesinHpp::dayaPrintingEfektif($mesin);
            $curringWatt = BiayaMesinHpp::dayaCurringEfektif($mesin);
            $printingFaktor = BiayaMesinHpp::faktorPrintingEfektif($mesin);
            $curringFaktor = BiayaMesinHpp::faktorCurringEfektif($mesin);
            $tarifDivisi = (float) ($mesin->tarif_listrik_per_kwh ?? 0);
            $tarifEfektif = BiayaMesinHpp::tarifEfektif($mesin, $tarifDefault);

            return (object) [
                'id_mesin' => (int) $mesin->id_mesin,
                'nama_mesin' => (string) $mesin->nama_mesin,
                'tipe_mesin' => (string) ($mesin->tipe_mesin ?? ''),
                'tampil_divisi' => (bool) ($mesin->tampil_divisi ?? true),
                'adalah_dtf' => $adalahDtf,
                'daya_umum' => (float) ($mesin->daya_watt ?? 0),
                'printing_dari_daya_umum' => ((float) ($mesin->printing_daya_watt ?? 0) <= 0 && (float) ($mesin->daya_watt ?? 0) > 0),
                'printing_daya_watt' => $printingWatt,
                'curring_daya_watt' => $curringWatt,
                'printing_faktor_beban_persen' => $printingFaktor,
                'curring_faktor_beban_persen' => $curringFaktor,
                'tarif_divisi' => $tarifDivisi,
                'tarif_efektif' => $tarifEfektif,
                'tarif_dari_default' => $tarifDivisi <= 0,
                'titik_listrik_id' => (int) ($mesin->titik_listrik_id ?? 0),
                'printing_kwh_per_jam' => BiayaMesinHpp::kwhPerJam($printingWatt, $printingFaktor),
                'curring_kwh_per_jam' => BiayaMesinHpp::kwhPerJam($curringWatt, $curringFaktor),
                'printing_rp_per_jam' => BiayaMesinHpp::rpPerJam($printingWatt, $printingFaktor, $tarifEfektif),
                'curring_rp_per_jam' => BiayaMesinHpp::rpPerJam($curringWatt, $curringFaktor, $tarifEfektif),
                'punya_daya' => ($printingWatt + $curringWatt) > 0,
            ];
        });

        return view('pengaturan.tarif-listrik', [
            'baris' => $baris,
            'tarifDefault' => $tarifDefault,
            'tarifTersimpan' => $tarifTersimpan,
            'siapSimpan' => $siapSimpan,
            'produkBelumJam' => $this->produkBelumJam(),
            'titik' => $titik,
            'overhead' => $this->daftarOverhead(),
            'overheadAktif' => $overheadAktif,
            'ringkasanBiaya' => $this->ringkasanBiaya(),
        ]);
    }

    /**
     * Titik listrik (meteran) beserta tarif efektif hasil tagihan nyata.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function daftarTitik()
    {
        if (! Schema::hasTable('listrik_titik')) {
            return collect();
        }

        $punyaKolomTitik = Schema::hasColumn('mesin', 'titik_listrik_id');

        return DB::table('listrik_titik')->orderBy('id')->get()->map(function ($t) use ($punyaKolomTitik) {
            $info = ListrikHpp::tarifTitik($t);
            $mesin = $punyaKolomTitik
                ? DB::table('mesin')->where('titik_listrik_id', (int) $t->id)->orderBy('nama_mesin')
                    ->get(['id_mesin', 'nama_mesin', 'tarif_listrik_per_kwh'])
                : collect();

            return (object) [
                'id' => (int) $t->id,
                'nama' => (string) $t->nama,
                'tagihan' => (float) $t->tagihan_per_bulan,
                'kwh_rekening' => (float) $t->kwh_per_bulan,
                'periode' => (string) $t->periode,
                'catatan' => (string) ($t->catatan ?? ''),
                'tarif' => $info['tarif'],
                'kwh' => $info['kwh'],
                'sumber' => $info['sumber'],
                'mesin' => $mesin,
            ];
        });
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function daftarOverhead()
    {
        if (! Schema::hasTable('biaya_overhead_bulanan')) {
            return collect();
        }

        return DB::table('biaya_overhead_bulanan')->orderBy('kategori')->orderBy('nama')->get();
    }

    /**
     * @return array{total_listrik: float, total_overhead: float, total_bulanan: float, periode_acuan: string, jam_acuan: float, tarif_overhead_acuan: float, tarif_overhead_berjalan: float}
     */
    private function ringkasanBiaya(): array
    {
        $titik = $this->daftarTitik();
        $overhead = $this->daftarOverhead();

        $totalListrik = round((float) $titik->sum('tagihan'), 2);
        $totalOverhead = round((float) $overhead->filter(fn ($o) => (bool) $o->aktif)->sum('nominal'), 2);

        $periodeAcuan = (string) ($titik->first()?->periode ?? now()->format('Y-m'));
        $jamAcuan = ListrikHpp::jamSemuaMesinPeriode($periodeAcuan);

        return [
            'total_listrik' => $totalListrik,
            'total_overhead' => $totalOverhead,
            'total_bulanan' => round($totalListrik + $totalOverhead, 2),
            'periode_acuan' => $periodeAcuan,
            'jam_acuan' => $jamAcuan,
            'tarif_overhead_acuan' => $jamAcuan > 0 ? round($totalOverhead / $jamAcuan, 2) : 0.0,
            'tarif_overhead_berjalan' => BiayaOverheadHpp::tarifUntukTanggal(now()->toDateString()),
        ];
    }

    /** Simpan tagihan/kWh tiap titik listrik. */
    public function simpanTitik(Request $request)
    {
        if (! Schema::hasTable('listrik_titik')) {
            return back()->with('error', 'Tabel titik listrik belum ada. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'titik' => 'required|array',
            'titik.*.nama' => 'required|string|max:150',
            'titik.*.tagihan_per_bulan' => 'nullable|string|max:30',
            'titik.*.kwh_per_bulan' => 'nullable|string|max:30',
            'titik.*.periode' => ['nullable', 'string', 'regex:/^(\d{4}-\d{2})?$/'],
            'titik.*.catatan' => 'nullable|string|max:255',
        ], [
            'titik.*.periode.regex' => 'Format periode harus YYYY-MM, misalnya 2026-11.',
        ]);

        $idValid = DB::table('listrik_titik')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $diubah = 0;

        DB::transaction(function () use ($data, $idValid, &$diubah) {
            foreach ($data['titik'] as $id => $row) {
                $id = (int) $id;
                if (! in_array($id, $idValid, true)) {
                    continue;
                }

                $lama = DB::table('listrik_titik')->where('id', $id)->first();

                $baru = [
                    'nama' => trim((string) $row['nama']),
                    'tagihan_per_bulan' => round(max(0, Angka::parse((string) ($row['tagihan_per_bulan'] ?? ''))), 2),
                    'kwh_per_bulan' => round(max(0, Angka::parse((string) ($row['kwh_per_bulan'] ?? ''))), 2),
                    'periode' => (string) ($row['periode'] ?? ''),
                    'catatan' => trim((string) ($row['catatan'] ?? '')),
                    'updated_at' => now(),
                ];

                DB::table('listrik_titik')->where('id', $id)->update($baru);

                // Audit trail: perubahan tagihan/kWh titik mengubah tarif HPP
                // semua mesin di titik itu, jadi harus terlacak siapa-kapan-nilai.
                $sebelum = $lama ? [
                    'nama' => (string) $lama->nama,
                    'tagihan_per_bulan' => (float) $lama->tagihan_per_bulan,
                    'kwh_per_bulan' => (float) $lama->kwh_per_bulan,
                    'periode' => (string) $lama->periode,
                ] : null;

                if ($sebelum === null || $sebelum != [
                    'nama' => $baru['nama'],
                    'tagihan_per_bulan' => $baru['tagihan_per_bulan'],
                    'kwh_per_bulan' => $baru['kwh_per_bulan'],
                    'periode' => $baru['periode'],
                ]) {
                    AuditLogger::log(
                        'updated',
                        'listrik_titik',
                        $id,
                        $sebelum,
                        [
                            'nama' => $baru['nama'],
                            'tagihan_per_bulan' => $baru['tagihan_per_bulan'],
                            'kwh_per_bulan' => $baru['kwh_per_bulan'],
                            'periode' => $baru['periode'],
                        ],
                        'Tagihan/kWh titik listrik diperbarui'
                    );
                }

                $diubah++;
            }
        });

        return back()->with('success', "Data {$diubah} titik listrik disimpan.");
    }

    /** Terapkan tarif efektif satu titik ke semua mesin di titik itu. */
    public function terapkanTitik(Request $request)
    {
        $data = $request->validate(['id_titik' => 'required|integer']);

        $titik = DB::table('listrik_titik')->where('id', (int) $data['id_titik'])->first();
        if ($titik === null) {
            return back()->with('error', 'Titik listrik tidak ditemukan.');
        }

        $info = ListrikHpp::tarifTitik($titik);
        if ($info['tarif'] === null) {
            return back()->with('error', 'Tarif titik belum bisa dihitung. Isi kWh dari rekening, atau pastikan ada transaksi pada periode ' . ($titik->periode ?: 'tersebut') . '.');
        }

        $jumlahMesin = ListrikHpp::terapkanKeMesin($titik);

        return back()->with('success', 'Tarif ' . rupiah($info['tarif']) . '/kWh diterapkan ke ' . $jumlahMesin . ' mesin di titik tersebut.');
    }

    /** Tambah satu titik listrik (meteran). Semua nilai dari input operator. */
    public function tambahTitik(Request $request)
    {
        if (! Schema::hasTable('listrik_titik')) {
            return back()->with('error', 'Tabel titik listrik belum ada. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'nama' => 'required|string|max:150',
            'tagihan_per_bulan' => 'nullable|string|max:30',
            'kwh_per_bulan' => 'nullable|string|max:30',
            'periode' => ['nullable', 'string', 'regex:/^(\d{4}-\d{2})?$/'],
            'catatan' => 'nullable|string|max:255',
        ], [
            'periode.regex' => 'Format periode harus YYYY-MM, misalnya 2026-11.',
        ]);

        $id = DB::table('listrik_titik')->insertGetId([
            'nama' => trim((string) $data['nama']),
            'tagihan_per_bulan' => round(max(0, Angka::parse((string) ($data['tagihan_per_bulan'] ?? ''))), 2),
            'kwh_per_bulan' => round(max(0, Angka::parse((string) ($data['kwh_per_bulan'] ?? ''))), 2),
            'periode' => (string) ($data['periode'] ?? ''),
            'catatan' => trim((string) ($data['catatan'] ?? '')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        AuditLogger::log(
            'created',
            'listrik_titik',
            $id,
            null,
            ['nama' => $data['nama']],
            'Titik listrik ditambahkan'
        );

        return back()->with('success', 'Titik listrik ditambahkan.');
    }

    /** Hapus satu titik listrik; mesin di titik itu dilepas (titik kosong). */
    public function hapusTitik(Request $request)
    {
        $data = $request->validate(['id_titik' => 'required|integer']);

        $idTitik = (int) $data['id_titik'];
        $lama = DB::table('listrik_titik')->where('id', $idTitik)->first();
        if ($lama === null) {
            return back()->with('error', 'Titik listrik tidak ditemukan.');
        }

        DB::transaction(function () use ($idTitik, $lama) {
            if (Schema::hasColumn('mesin', 'titik_listrik_id')) {
                DB::table('mesin')->where('titik_listrik_id', $idTitik)->update(['titik_listrik_id' => null]);
            }
            DB::table('listrik_titik')->where('id', $idTitik)->delete();
            AuditLogger::log(
                'deleted',
                'listrik_titik',
                $idTitik,
                ['nama' => $lama->nama],
                null,
                'Titik listrik dihapus'
            );
        });

        return back()->with('success', 'Titik listrik dihapus.');
    }

    /** Simpan pemetaan manual mesin → titik listrik. */
    public function simpanMesinTitik(Request $request)
    {
        if (! Schema::hasTable('listrik_titik') || ! Schema::hasColumn('mesin', 'titik_listrik_id')) {
            return back()->with('error', 'Migrasi titik listrik belum dijalankan.');
        }

        $data = $request->validate([
            'mesin_titik' => 'required|array',
            'mesin_titik.*' => 'nullable|integer',
        ]);

        $idMesinValid = Mesin::query()->pluck('id_mesin')->map(fn ($id) => (int) $id)->all();
        $idTitikValid = DB::table('listrik_titik')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $diubah = 0;

        DB::transaction(function () use ($data, $idMesinValid, $idTitikValid, &$diubah) {
            foreach ($data['mesin_titik'] as $idMesin => $idTitik) {
                $idMesin = (int) $idMesin;
                if (! in_array($idMesin, $idMesinValid, true)) {
                    continue;
                }

                $baru = $idTitik ? (int) $idTitik : null;
                if ($baru !== null && ! in_array($baru, $idTitikValid, true)) {
                    continue;
                }

                $lama = DB::table('mesin')->where('id_mesin', $idMesin)->value('titik_listrik_id');
                $lamaInt = $lama ? (int) $lama : null;
                if ($lamaInt === $baru) {
                    continue;
                }

                DB::table('mesin')->where('id_mesin', $idMesin)->update(['titik_listrik_id' => $baru]);
                AuditLogger::log(
                    'updated',
                    Mesin::class,
                    $idMesin,
                    ['titik_listrik_id' => $lamaInt],
                    ['titik_listrik_id' => $baru],
                    'Pemetaan titik listrik diperbarui'
                );
                $diubah++;
            }
        });

        return back()->with('success', "Pemetaan {$diubah} mesin ke titik listrik disimpan.");
    }

    /** Simpan nominal biaya overhead bulanan (air, gaji, lain-lain). */
    public function simpanOverhead(Request $request)
    {
        if (! Schema::hasTable('biaya_overhead_bulanan')) {
            return back()->with('error', 'Tabel biaya overhead belum ada. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'overhead' => 'required|array',
            'overhead.*.nama' => 'required|string|max:100',
            'overhead.*.nominal' => 'nullable|string|max:30',
            'overhead.*.aktif' => 'nullable',
        ]);

        $idValid = DB::table('biaya_overhead_bulanan')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $diubah = 0;

        DB::transaction(function () use ($data, $idValid, &$diubah) {
            foreach ($data['overhead'] as $id => $row) {
                $id = (int) $id;
                if (! in_array($id, $idValid, true)) {
                    continue;
                }

                $lama = DB::table('biaya_overhead_bulanan')->where('id', $id)->first();
                $nominal = round(max(0, Angka::parse((string) ($row['nominal'] ?? ''))), 2);
                $aktif = filter_var($row['aktif'] ?? false, FILTER_VALIDATE_BOOLEAN);

                DB::table('biaya_overhead_bulanan')->where('id', $id)->update([
                    'nama' => trim((string) $row['nama']),
                    'nominal' => $nominal,
                    'aktif' => $aktif,
                    'updated_at' => now(),
                ]);

                // Audit mencakup nama & status aktif, bukan hanya nominal:
                // menonaktifkan/mengganti nama biaya juga mengubah tarif HPP.
                $namaLama = trim((string) ($lama->nama ?? ''));
                $namaBaru = trim((string) $row['nama']);
                $aktifLama = (bool) ($lama->aktif ?? false);
                if ($lama && (abs((float) $lama->nominal - $nominal) >= 0.005 || $namaLama !== $namaBaru || $aktifLama !== $aktif)) {
                    AuditLogger::log(
                        'updated',
                        'biaya_overhead_bulanan',
                        $id,
                        ['nama' => $namaLama, 'nominal' => (float) $lama->nominal, 'aktif' => $aktifLama],
                        ['nama' => $namaBaru, 'nominal' => $nominal, 'aktif' => $aktif],
                        'Biaya overhead bulanan diperbarui: ' . $namaLama
                    );
                }

                $diubah++;
            }
        });

        return back()->with('success', "Data {$diubah} biaya overhead bulanan disimpan.");
    }

    /** Tambah baris biaya overhead bulanan baru. */
    public function tambahOverhead(Request $request)
    {
        if (! Schema::hasTable('biaya_overhead_bulanan')) {
            return back()->with('error', 'Tabel biaya overhead belum ada. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'kategori' => 'nullable|string|max:30',
            'nominal' => 'nullable|string|max:30',
            'aktif' => 'nullable',
        ]);

        $nominal = round(max(0, Angka::parse((string) ($data['nominal'] ?? ''))), 2);

        $id = DB::table('biaya_overhead_bulanan')->insertGetId([
            'nama' => trim((string) $data['nama']),
            'kategori' => trim((string) ($data['kategori'] ?? 'lain')),
            'nominal' => $nominal,
            'aktif' => filter_var($data['aktif'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'catatan' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        AuditLogger::log(
            'created',
            'biaya_overhead_bulanan',
            $id,
            null,
            ['nama' => $data['nama'], 'nominal' => $nominal],
            'Biaya overhead bulanan ditambahkan'
        );

        return back()->with('success', 'Biaya overhead bulanan ditambahkan.');
    }

    /** Hapus satu baris biaya overhead bulanan. */
    public function hapusOverhead(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer']);

        $id = (int) $data['id'];
        $lama = DB::table('biaya_overhead_bulanan')->where('id', $id)->first();
        if ($lama === null) {
            return back()->with('error', 'Biaya overhead tidak ditemukan.');
        }

        DB::table('biaya_overhead_bulanan')->where('id', $id)->delete();
        AuditLogger::log(
            'deleted',
            'biaya_overhead_bulanan',
            $id,
            ['nama' => $lama->nama, 'nominal' => (float) $lama->nominal],
            null,
            'Biaya overhead bulanan dihapus'
        );

        return back()->with('success', 'Biaya overhead bulanan dihapus.');
    }

    /**
     * Impor data tarif listrik dari berkas JSON milik pemilik: titik listrik,
     * pemetaan nama mesin → titik, dan biaya overhead bulanan.
     *
     * Aturan aman:
     * - TIDAK membuat/menghapus mesin. Nama mesin yang tidak dikenal hanya
     *   dilaporkan sebagai peringatan supaya operator memetakannya manual.
     * - Titik dicocokkan berdasarkan NAMA persis (bukan tebakan).
     * - Angka yang masuk tetap data operator, bukan konstanta di kode.
     */
    public function impor(Request $request)
    {
        if (! Schema::hasTable('listrik_titik') || ! Schema::hasTable('biaya_overhead_bulanan')) {
            return back()->with('error', 'Tabel titik listrik/overhead belum ada. Jalankan migrasi terlebih dahulu.');
        }

        $request->validate([
            'berkas' => 'required|file|max:1024',
        ], [
            'berkas.required' => 'Pilih berkas JSON yang akan diimpor.',
            'berkas.max' => 'Ukuran berkas maksimal 1 MB.',
        ]);

        $mentah = (string) file_get_contents($request->file('berkas')->getRealPath());
        $isi = json_decode($mentah, true);

        if (! is_array($isi)) {
            return back()->with('error', 'Berkas bukan JSON yang valid.');
        }

        $periode = (string) ($isi['periode'] ?? '');
        if ($periode !== '' && ! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            return back()->with('error', 'Format periode harus YYYY-MM, misalnya 2026-11.');
        }

        $daftarTitik = is_array($isi['titik'] ?? null) ? $isi['titik'] : [];
        $petaMesin = is_array($isi['mesin'] ?? null) ? $isi['mesin'] : [];
        $daftarOverhead = is_array($isi['overhead'] ?? null) ? $isi['overhead'] : [];
        $terapkanTarif = filter_var($isi['terapkan_tarif'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($daftarTitik === [] && $petaMesin === [] && $daftarOverhead === []) {
            return back()->with('error', 'Berkas tidak berisi data "titik", "mesin", atau "overhead".');
        }

        $idTitikPerNama = [];
        $jumlahTitik = 0;
        $jumlahOverhead = 0;
        $mesinTidakDitemukan = [];
        $titikTidakDitemukan = [];
        $mesinDipetakan = 0;

        DB::transaction(function () use (
            $daftarTitik,
            $petaMesin,
            $daftarOverhead,
            $periode,
            $terapkanTarif,
            &$idTitikPerNama,
            &$jumlahTitik,
            &$jumlahOverhead,
            &$mesinTidakDitemukan,
            &$titikTidakDitemukan,
            &$mesinDipetakan
        ) {
            foreach ($daftarTitik as $t) {
                $nama = trim((string) ($t['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }

                $nilai = [
                    'tagihan_per_bulan' => round(max(0, (float) ($t['tagihan_per_bulan'] ?? 0)), 2),
                    'kwh_per_bulan' => round(max(0, (float) ($t['kwh_per_bulan'] ?? 0)), 2),
                    'periode' => $periode !== '' ? $periode : (string) ($t['periode'] ?? ''),
                    'catatan' => trim((string) ($t['catatan'] ?? '')),
                    'updated_at' => now(),
                ];

                $lama = DB::table('listrik_titik')->where('nama', $nama)->first();
                if ($lama) {
                    DB::table('listrik_titik')->where('id', (int) $lama->id)->update($nilai);
                    $id = (int) $lama->id;
                } else {
                    $id = (int) DB::table('listrik_titik')->insertGetId($nilai + [
                        'nama' => $nama,
                        'created_at' => now(),
                    ]);
                }

                $idTitikPerNama[$nama] = $id;
                $jumlahTitik++;
            }

            // Nama titik yang sudah ada di database tetap bisa dipakai sebagai
            // tujuan pemetaan walau tidak ikut di daftar "titik".
            foreach (array_unique(array_map('strval', array_values($petaMesin))) as $namaTitik) {
                if (isset($idTitikPerNama[$namaTitik])) {
                    continue;
                }
                $ada = DB::table('listrik_titik')->where('nama', $namaTitik)->value('id');
                if ($ada) {
                    $idTitikPerNama[$namaTitik] = (int) $ada;
                }
            }

            foreach ($petaMesin as $namaMesin => $namaTitik) {
                $namaMesin = (string) $namaMesin;
                $namaTitik = (string) $namaTitik;

                $mesin = DB::table('mesin')->where('nama_mesin', $namaMesin)->first();
                if (! $mesin) {
                    $mesinTidakDitemukan[] = $namaMesin;
                    continue;
                }

                if (! isset($idTitikPerNama[$namaTitik])) {
                    $titikTidakDitemukan[] = $namaTitik;
                    continue;
                }

                $idTitik = $idTitikPerNama[$namaTitik];
                $lamaTitik = $mesin->titik_listrik_id ? (int) $mesin->titik_listrik_id : null;
                if ($lamaTitik !== $idTitik) {
                    DB::table('mesin')->where('id_mesin', (int) $mesin->id_mesin)->update(['titik_listrik_id' => $idTitik]);
                    AuditLogger::log(
                        'updated',
                        Mesin::class,
                        (int) $mesin->id_mesin,
                        ['titik_listrik_id' => $lamaTitik],
                        ['titik_listrik_id' => $idTitik],
                        'Pemetaan titik listrik dari impor'
                    );
                }
                $mesinDipetakan++;
            }

            foreach ($daftarOverhead as $o) {
                $nama = trim((string) ($o['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }

                $nilai = [
                    'kategori' => trim((string) ($o['kategori'] ?? 'lain')),
                    'nominal' => round(max(0, (float) ($o['nominal'] ?? 0)), 2),
                    'aktif' => filter_var($o['aktif'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'updated_at' => now(),
                ];

                $lama = DB::table('biaya_overhead_bulanan')->where('nama', $nama)->first();
                if ($lama) {
                    DB::table('biaya_overhead_bulanan')->where('id', (int) $lama->id)->update($nilai);
                } else {
                    DB::table('biaya_overhead_bulanan')->insert($nilai + [
                        'nama' => $nama,
                        'catatan' => null,
                        'created_at' => now(),
                    ]);
                }
                $jumlahOverhead++;
            }

            // Tarif titik hanya ditulis ulang bila operator memintanya.
            if ($terapkanTarif) {
                foreach ($idTitikPerNama as $idTitik) {
                    $titik = DB::table('listrik_titik')->where('id', $idTitik)->first();
                    if ($titik) {
                        ListrikHpp::terapkanKeMesin($titik);
                    }
                }
            }

            AuditLogger::log(
                'created',
                'listrik_titik',
                null,
                null,
                [
                    'titik' => $jumlahTitik,
                    'overhead' => $jumlahOverhead,
                    'mesin_dipetakan' => $mesinDipetakan,
                ],
                'Impor data tarif listrik'
            );
        });

        $pesan = "Impor selesai: {$jumlahTitik} titik, {$jumlahOverhead} biaya overhead, {$mesinDipetakan} mesin dipetakan"
            . ($terapkanTarif ? ', tarif titik diterapkan ke mesin.' : '.');

        $peringatan = [];
        if ($mesinTidakDitemukan !== []) {
            $peringatan[] = 'Mesin tidak ditemukan (tidak dibuat otomatis): ' . implode(', ', array_unique($mesinTidakDitemukan));
        }
        if ($titikTidakDitemukan !== []) {
            $peringatan[] = 'Titik tujuan tidak dikenal: ' . implode(', ', array_unique($titikTidakDitemukan));
        }

        $respon = back()->with('success', $pesan);

        return $peringatan === [] ? $respon : $respon->with('peringatan', implode(' | ', $peringatan));
    }

    /**
     * Gabungkan dua baris mesin yang sebenarnya satu mesin fisik (mis. satu
     * baris memakai nama merek, satu baris memakai nama model).
     *
     * Semua referensi dipindahkan ke mesin utama, lalu baris duplikat dihapus.
     * Ini operasi data yang diminta operator, bukan aturan bisnis: tidak ada
     * nama mesin/merk yang dicocokkan otomatis di kode.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function gabungMesin(Request $request)
    {
        $data = $request->validate([
            'id_mesin_utama' => 'required|integer',
            'id_mesin_duplikat' => 'required|integer|different:id_mesin_utama',
            'pakai_daya_duplikat' => 'nullable',
        ], [
            'id_mesin_duplikat.different' => 'Mesin utama dan mesin duplikat tidak boleh sama.',
        ]);

        $idUtama = (int) $data['id_mesin_utama'];
        $idDuplikat = (int) $data['id_mesin_duplikat'];
        $pakaiDayaDuplikat = filter_var($data['pakai_daya_duplikat'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $utama = DB::table('mesin')->where('id_mesin', $idUtama)->first();
        $duplikat = DB::table('mesin')->where('id_mesin', $idDuplikat)->first();

        if ($utama === null || $duplikat === null) {
            return back()->with('error', 'Mesin yang dipilih tidak ditemukan.');
        }

        $dipindah = [];
        $dilewati = [];
        $catatan = [];

        DB::transaction(function () use (
            $idUtama,
            $idDuplikat,
            $utama,
            $duplikat,
            $pakaiDayaDuplikat,
            &$dipindah,
            &$dilewati,
            &$catatan
        ) {
            // Referensi biasa: satu kolom id_mesin, tanpa unique constraint
            // yang bisa bentrok. Setiap tabel dicek dulu supaya halaman ini
            // tetap jalan pada database yang belum dimigrasi.
            foreach (['produk', 'jasa', 'bahan_baku', 'finishing'] as $tabel) {
                if (! Schema::hasTable($tabel) || ! Schema::hasColumn($tabel, 'id_mesin')) {
                    continue;
                }

                $jumlah = DB::table($tabel)->where('id_mesin', $idDuplikat)->update(['id_mesin' => $idUtama]);
                if ($jumlah > 0) {
                    $dipindah[$tabel] = $jumlah;
                }
            }

            // Pivot karyawan_mesin unik per (karyawan, mesin): baris yang sudah
            // ada di mesin utama dibuang dulu supaya tidak duplikat.
            if (Schema::hasTable('karyawan_mesin')) {
                $karyawanUtama = DB::table('karyawan_mesin')
                    ->where('id_mesin', $idUtama)
                    ->pluck('id_karyawan')
                    ->all();

                if ($karyawanUtama !== []) {
                    DB::table('karyawan_mesin')
                        ->where('id_mesin', $idDuplikat)
                        ->whereIn('id_karyawan', $karyawanUtama)
                        ->delete();
                }

                $jumlah = DB::table('karyawan_mesin')->where('id_mesin', $idDuplikat)->update(['id_mesin' => $idUtama]);
                if ($jumlah > 0) {
                    $dipindah['karyawan_mesin'] = $jumlah;
                }
            }

            // Pemakaian tinta unik per (mesin, bahan, dasar). Bila mesin utama
            // sudah punya angka untuk bahan+dasar yang sama, angka mesin utama
            // dipertahankan dan baris duplikat dibuang (tidak dijumlahkan).
            if (Schema::hasTable('pemakaian_tinta')) {
                $barisTinta = DB::table('pemakaian_tinta')->where('id_mesin', $idDuplikat)->get();
                foreach ($barisTinta as $tinta) {
                    $sudahAda = DB::table('pemakaian_tinta')
                        ->where('id_mesin', $idUtama)
                        ->where('id_bahan', $tinta->id_bahan)
                        ->where('dasar', $tinta->dasar)
                        ->exists();

                    if ($sudahAda) {
                        DB::table('pemakaian_tinta')->where('id', $tinta->id)->delete();
                        $dilewati['pemakaian_tinta'] = ($dilewati['pemakaian_tinta'] ?? 0) + 1;
                        continue;
                    }

                    DB::table('pemakaian_tinta')->where('id', $tinta->id)->update(['id_mesin' => $idUtama]);
                    $dipindah['pemakaian_tinta'] = ($dipindah['pemakaian_tinta'] ?? 0) + 1;
                }
            }

            // Monitoring cetak: kolom id_mesin unik. Bila mesin utama sudah
            // punya baris monitoring, baris duplikat dilepas (id_mesin NULL)
            // supaya konfigurasi agent tidak hilang tanpa jejak.
            if (Schema::hasTable('monitoring_mesins')) {
                $monitoringDuplikat = DB::table('monitoring_mesins')->where('id_mesin', $idDuplikat)->first();
                if ($monitoringDuplikat !== null) {
                    $utamaSudahPunya = DB::table('monitoring_mesins')->where('id_mesin', $idUtama)->exists();
                    if ($utamaSudahPunya) {
                        DB::table('monitoring_mesins')->where('id', $monitoringDuplikat->id)->update([
                            'id_mesin' => null,
                            'nama_mesin' => (string) $utama->nama_mesin,
                        ]);
                        $catatan[] = 'Baris monitoring cetak mesin duplikat dilepas (id mesin dikosongkan) karena mesin utama sudah punya konfigurasi.';
                    } else {
                        DB::table('monitoring_mesins')->where('id', $monitoringDuplikat->id)->update([
                            'id_mesin' => $idUtama,
                            'nama_mesin' => (string) $utama->nama_mesin,
                        ]);
                        $catatan[] = 'Konfigurasi monitoring cetak dipindahkan ke mesin utama.';
                    }
                }
            }

            // Setelan mesin utama: nilai yang masih kosong diisi dari duplikat.
            // Daya/faktor bisa diambil penuh dari duplikat bila operator memilih
            // (mis. nama merek yang benar, tetapi angka watt ada di baris model).
            $perbarui = [];

            foreach (['daya_watt', 'printing_daya_watt', 'curring_daya_watt'] as $kolom) {
                if (! Schema::hasColumn('mesin', $kolom)) {
                    continue;
                }

                $nilaiUtama = (float) ($utama->{$kolom} ?? 0);
                $nilaiDuplikat = (float) ($duplikat->{$kolom} ?? 0);

                if ($pakaiDayaDuplikat) {
                    $perbarui[$kolom] = $nilaiDuplikat;
                } elseif ($nilaiUtama <= 0 && $nilaiDuplikat > 0) {
                    $perbarui[$kolom] = $nilaiDuplikat;
                }
            }

            foreach (['faktor_beban_persen', 'printing_faktor_beban_persen', 'curring_faktor_beban_persen'] as $kolom) {
                if (! Schema::hasColumn('mesin', $kolom)) {
                    continue;
                }

                $nilaiUtama = (float) ($utama->{$kolom} ?? 0);
                $nilaiDuplikat = (float) ($duplikat->{$kolom} ?? 0);

                if ($pakaiDayaDuplikat) {
                    // Faktor beban 0 bukan pilihan yang valid; pakai 100
                    // sebagai netral bila baris sumber memang kosong.
                    $perbarui[$kolom] = $nilaiDuplikat > 0 ? $nilaiDuplikat : 100;
                } elseif ($nilaiUtama <= 0 && $nilaiDuplikat > 0) {
                    $perbarui[$kolom] = $nilaiDuplikat;
                }
            }

            if (Schema::hasColumn('mesin', 'titik_listrik_id') && (int) ($utama->titik_listrik_id ?? 0) === 0 && (int) ($duplikat->titik_listrik_id ?? 0) > 0) {
                $perbarui['titik_listrik_id'] = (int) $duplikat->titik_listrik_id;
            }

            if (Schema::hasColumn('mesin', 'tarif_listrik_per_kwh') && (float) ($utama->tarif_listrik_per_kwh ?? 0) <= 0 && (float) ($duplikat->tarif_listrik_per_kwh ?? 0) > 0) {
                $perbarui['tarif_listrik_per_kwh'] = (float) $duplikat->tarif_listrik_per_kwh;
            }

            if (trim((string) ($utama->tipe_mesin ?? '')) === '' && trim((string) ($duplikat->tipe_mesin ?? '')) !== '') {
                $perbarui['tipe_mesin'] = trim((string) $duplikat->tipe_mesin);
            }

            if (Schema::hasColumn('mesin', 'tampil_divisi') && (bool) ($duplikat->tampil_divisi ?? false)) {
                $perbarui['tampil_divisi'] = 1;
            }

            if ($perbarui !== []) {
                DB::table('mesin')->where('id_mesin', $idUtama)->update($perbarui);
            }

            DB::table('mesin')->where('id_mesin', $idDuplikat)->delete();

            AuditLogger::log(
                'merged',
                Mesin::class,
                $idUtama,
                ['nama_mesin' => (string) $duplikat->nama_mesin, 'id_mesin_dihapus' => $idDuplikat],
                ['nama_mesin' => (string) $utama->nama_mesin, 'referensi_dipindah' => $dipindah],
                'Mesin duplikat digabungkan: ' . $duplikat->nama_mesin . ' → ' . $utama->nama_mesin
            );
        });

        $rincian = [];
        foreach ($dipindah as $tabel => $jumlah) {
            $rincian[] = $tabel . ': ' . $jumlah;
        }

        $pesan = 'Mesin "' . $duplikat->nama_mesin . '" digabungkan ke "' . $utama->nama_mesin . '".'
            . ($rincian !== [] ? ' Referensi dipindah — ' . implode(', ', $rincian) . '.' : '');

        if ($dilewati !== []) {
            $catatan[] = 'Pemakaian tinta yang sudah ada di mesin utama dipertahankan; '
                . array_sum($dilewati) . ' baris duplikat dibuang.';
        }

        $respon = back()->with('success', $pesan);

        return $catatan === [] ? $respon : $respon->with('peringatan', implode(' ', $catatan));
    }

    /**
     * Produk aktif yang jam printing per unit-nya masih 0. Tanpa jam,
     * daya mesin tidak akan pernah menambah HPP walau watt sudah diisi.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function produkBelumJam()
    {
        if (! Schema::hasColumn('produk', 'printing_jam_per_unit')) {
            return collect();
        }

        return DB::table('produk')
            ->leftJoin('mesin', 'produk.id_mesin', '=', 'mesin.id_mesin')
            ->where('produk.status', 'Aktif')
            ->whereRaw('COALESCE(produk.printing_jam_per_unit, 0) <= 0')
            ->orderBy('produk.nama_produk')
            ->limit(20)
            ->get([
                'produk.id_produk',
                'produk.nama_produk',
                'produk.id_mesin',
                'mesin.nama_mesin',
            ]);
    }

    public function update(Request $request)
    {
        if (! Schema::hasColumn('mesin', 'tarif_listrik_per_kwh')) {
            return back()->with('error', 'Kolom tarif listrik per divisi belum ada di database. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'tarif' => 'nullable|array',
            'tarif.*' => 'nullable|numeric|min:0|max:100000',
            'tarif_default' => 'nullable|numeric|min:0|max:100000',
        ]);

        $idMesinValid = Mesin::query()->pluck('id_mesin')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($data, $idMesinValid) {
            foreach ((array) ($data['tarif'] ?? []) as $id => $nilai) {
                $id = (int) $id;
                if (! in_array($id, $idMesinValid, true)) {
                    continue;
                }
                $baru = round(max(0, (float) ($nilai ?? 0)), 2);
                $lama = (float) DB::table('mesin')->where('id_mesin', $id)->value('tarif_listrik_per_kwh');
                if (abs($lama - $baru) < 0.005) {
                    continue;
                }
                DB::table('mesin')->where('id_mesin', $id)->update(['tarif_listrik_per_kwh' => $baru]);
                AuditLogger::log(
                    'updated',
                    Mesin::class,
                    $id,
                    ['tarif_listrik_per_kwh' => $lama],
                    ['tarif_listrik_per_kwh' => $baru],
                    'Tarif listrik per divisi diperbarui'
                );
            }

            if (Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
                $default = round(max(0, (float) ($data['tarif_default'] ?? 0)), 2);
                $setting = AppSetting::current();
                if (abs((float) ($setting->tarif_listrik_per_kwh ?? 0) - $default) >= 0.005) {
                    $setting->update(['tarif_listrik_per_kwh' => $default]);
                }
            }
        });

        return redirect()->route('tarif-listrik.index')
            ->with('success', 'Tarif listrik per divisi disimpan.');
    }

    /** Tarif default tersimpan (app_settings), 0 bila kolom/migrasi belum ada. */
    public static function tarifDefault(): float
    {
        if (! Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
            return 0.0;
        }

        return (float) (AppSetting::current()->tarif_listrik_per_kwh ?? 0);
    }
}
