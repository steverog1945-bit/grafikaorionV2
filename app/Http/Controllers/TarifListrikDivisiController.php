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
            'titik' => $this->daftarTitik(),
            'overhead' => $this->daftarOverhead(),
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

                $baru = [
                    'nama' => trim((string) $row['nama']),
                    'tagihan_per_bulan' => round(max(0, Angka::parse((string) ($row['tagihan_per_bulan'] ?? ''))), 2),
                    'kwh_per_bulan' => round(max(0, Angka::parse((string) ($row['kwh_per_bulan'] ?? ''))), 2),
                    'periode' => (string) ($row['periode'] ?? ''),
                    'catatan' => trim((string) ($row['catatan'] ?? '')),
                    'updated_at' => now(),
                ];

                DB::table('listrik_titik')->where('id', $id)->update($baru);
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

                if ($lama && abs((float) $lama->nominal - $nominal) >= 0.005) {
                    AuditLogger::log(
                        'updated',
                        'biaya_overhead_bulanan',
                        $id,
                        ['nominal' => (float) $lama->nominal],
                        ['nominal' => $nominal],
                        'Biaya overhead bulanan diperbarui: ' . $lama->nama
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
