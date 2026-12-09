<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Mesin;
use App\Services\AuditLogger;
use App\Services\BiayaMesinHpp;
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
        $tarifDefault = self::tarifDefault();
        $siapSimpan = Schema::hasColumn('mesin', 'tarif_listrik_per_kwh');

        $baris = Mesin::orderBy('nama_mesin')->get()->map(function (Mesin $mesin) use ($tarifDefault) {
            $printingWatt = (float) ($mesin->printing_daya_watt ?? 0);
            $curringWatt = (float) ($mesin->curring_daya_watt ?? 0);
            $printingFaktor = (float) ($mesin->printing_faktor_beban_persen ?? 100);
            $curringFaktor = (float) ($mesin->curring_faktor_beban_persen ?? 100);
            $tarifDivisi = (float) ($mesin->tarif_listrik_per_kwh ?? 0);
            $tarifEfektif = BiayaMesinHpp::tarifEfektif($mesin, $tarifDefault);

            return (object) [
                'id_mesin' => (int) $mesin->id_mesin,
                'nama_mesin' => (string) $mesin->nama_mesin,
                'tipe_mesin' => (string) ($mesin->tipe_mesin ?? ''),
                'tampil_divisi' => (bool) ($mesin->tampil_divisi ?? true),
                'printing_daya_watt' => $printingWatt,
                'curring_daya_watt' => $curringWatt,
                'printing_faktor_beban_persen' => $printingFaktor,
                'curring_faktor_beban_persen' => $curringFaktor,
                'tarif_divisi' => $tarifDivisi,
                'tarif_efektif' => $tarifEfektif,
                'tarif_dari_default' => $tarifDivisi <= 0,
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
            'siapSimpan' => $siapSimpan,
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

    /** Tarif default (app_settings), 0 bila kolom/migrasi belum ada. */
    public static function tarifDefault(): float
    {
        if (! Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
            return 0.0;
        }

        return (float) (AppSetting::current()->tarif_listrik_per_kwh ?? 0);
    }
}
