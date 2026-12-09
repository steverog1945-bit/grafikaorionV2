<?php

namespace App\Http\Controllers;

use App\Models\Mesin;
use App\Services\BiayaMesinHpp;
use App\Services\ReferensiDayaMesin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MesinController extends Controller
{
    public function index(Request $request)
    {
        $query = Mesin::query();

        if ($request->filled('search')) {
            $query->where('nama_mesin', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('tipe_mesin')) {
            $query->where('tipe_mesin', $request->tipe_mesin);
        }

        $mesin = $query->orderBy('nama_mesin')->paginate(20)->withQueryString();
        $daftarTipe = Mesin::select('tipe_mesin')->distinct()->orderBy('tipe_mesin')->pluck('tipe_mesin');

        $tarifTersimpan = 0.0;
        if (Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
            $tarifTersimpan = (float) (\App\Models\AppSetting::current()->tarif_listrik_per_kwh ?? 0);
        }

        $siapDaya = Schema::hasColumn('mesin', 'daya_watt')
            && Schema::hasColumn('mesin', 'faktor_beban_persen');
        $tanpaDaya = $mesin->getCollection()
            ->filter(fn (Mesin $m) => BiayaMesinHpp::dayaPrintingEfektif($m) + BiayaMesinHpp::dayaCurringEfektif($m) <= 0)
            ->count();

        return view('master.mesin.index', [
            'mesin' => $mesin,
            'daftarTipe' => $daftarTipe,
            'tarifDefault' => BiayaMesinHpp::tarifDefaultEfektif($tarifTersimpan),
            'tarifTersimpan' => $tarifTersimpan,
            'siapDaya' => $siapDaya,
            'tanpaDaya' => $tanpaDaya,
        ]);
    }

    /**
     * Lengkapi daya mesin yang SUDAH ADA dari referensi riset. Tidak pernah
     * menambah aset mesin: nama pabrikan (CSPMINI1200, Flora 512i) sudah
     * diwakili nama internal pemilik (Century Star, Flora Outdoor), jadi
     * penambahan hanya akan menghasilkan duplikat.
     */
    public function lengkapiDaya()
    {
        if (! Schema::hasColumn('mesin', 'daya_watt')) {
            return back()->with('error', 'Kolom daya mesin belum ada di database. Jalankan "php artisan migrate --force" lebih dulu, lalu ulangi.');
        }

        $hasil = ReferensiDayaMesin::pasang();

        $pesan = sprintf(
            'Referensi daya: %d mesin dilengkapi, %d dilewati (sudah terisi), %d referensi tidak menemukan mesin yang cocok. Tidak ada mesin baru yang ditambahkan.',
            count($hasil['dilengkapi']),
            count($hasil['dilewati']),
            count($hasil['tidak_cocok'])
        );

        if ($hasil['catatan'] !== []) {
            $pesan .= ' Catatan: ' . implode(' ', $hasil['catatan']);
        }

        return back()->with('success', $pesan);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nama_mesin' => 'required|string|max:100',
            'tipe_mesin' => 'required|string|max:50',
            'daya_watt' => 'nullable|integer|min:0|max:1000000',
            'faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
            'printing_daya_watt' => 'nullable|integer|min:0|max:1000000',
            'curring_daya_watt' => 'nullable|integer|min:0|max:1000000',
            'printing_faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
            'curring_faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
        ]);
        $data['tampil_divisi'] = $request->boolean('tampil_divisi');
        $data['daya_watt'] = (int) ($request->input('daya_watt', 0) ?? 0);
        $data['faktor_beban_persen'] = (float) ($request->input('faktor_beban_persen', 100) ?? 100);
        $data['printing_daya_watt'] = (int) ($request->input('printing_daya_watt', 0) ?? 0);
        $data['curring_daya_watt'] = (int) ($request->input('curring_daya_watt', 0) ?? 0);
        $data['printing_faktor_beban_persen'] = (float) ($request->input('printing_faktor_beban_persen', 100) ?? 100);
        $data['curring_faktor_beban_persen'] = (float) ($request->input('curring_faktor_beban_persen', 100) ?? 100);

        // Curring hanya untuk Rhinotec/Rhino DTF. Mesin lain disimpan 0
        // supaya data lama tidak diam-diam ikut terhitung HPP.
        if (! BiayaMesinHpp::adalahDtf((object) $data)) {
            $data['curring_daya_watt'] = 0;
            $data['curring_faktor_beban_persen'] = 0;
        }

        $peringatanDaya = null;
        if (! \Illuminate\Support\Facades\Schema::hasColumn('mesin', 'daya_watt')) {
            unset($data['daya_watt'], $data['faktor_beban_persen']);
            $peringatanDaya = 'Mesin tersimpan, tetapi daya mesin TIDAK tersimpan: kolom daya belum ada di database. Jalankan "php artisan migrate --force" lalu isi ulang daya.';
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('mesin', 'printing_daya_watt')) {
            foreach (['printing_daya_watt', 'curring_daya_watt', 'printing_faktor_beban_persen', 'curring_faktor_beban_persen'] as $kolomPower) {
                unset($data[$kolomPower]);
            }
            $peringatanDaya ??= 'Mesin tersimpan, tetapi daya printing/curring TIDAK tersimpan: kolomnya belum ada. Jalankan "php artisan migrate --force".';
        }
        Mesin::create($data);

        return back()->with($peringatanDaya ? 'error' : 'success', $peringatanDaya ?: 'Mesin berhasil ditambah!');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'nama_mesin' => 'required|string|max:100',
            'tipe_mesin' => 'required|string|max:50',
            'daya_watt' => 'nullable|integer|min:0|max:1000000',
            'faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
            'printing_daya_watt' => 'nullable|integer|min:0|max:1000000',
            'curring_daya_watt' => 'nullable|integer|min:0|max:1000000',
            'printing_faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
            'curring_faktor_beban_persen' => 'nullable|numeric|min:0|max:100',
        ]);
        $data['tampil_divisi'] = $request->boolean('tampil_divisi');
        if ($request->has('daya_watt')) {
            $data['daya_watt'] = (int) ($request->input('daya_watt', 0) ?? 0);
        }
        if ($request->has('faktor_beban_persen')) {
            $data['faktor_beban_persen'] = (float) ($request->input('faktor_beban_persen', 100) ?? 100);
        }
        if ($request->has('printing_daya_watt')) {
            $data['printing_daya_watt'] = (int) ($request->input('printing_daya_watt', 0) ?? 0);
        }
        if ($request->has('curring_daya_watt')) {
            $data['curring_daya_watt'] = (int) ($request->input('curring_daya_watt', 0) ?? 0);
        }
        if ($request->has('printing_faktor_beban_persen')) {
            $data['printing_faktor_beban_persen'] = (float) ($request->input('printing_faktor_beban_persen', 100) ?? 100);
        }
        if ($request->has('curring_faktor_beban_persen')) {
            $data['curring_faktor_beban_persen'] = (float) ($request->input('curring_faktor_beban_persen', 100) ?? 100);
        }

        // Mesin yang bukan Rhinotec/Rhino DTF selalu disimpan tanpa curring,
        // termasuk bila sebelumnya pernah diisi saat mesin masih terbaca DTF.
        if (! BiayaMesinHpp::adalahDtf((object) $data)) {
            $data['curring_daya_watt'] = 0;
            $data['curring_faktor_beban_persen'] = 0;
        }

        $peringatanDaya = null;
        if (! \Illuminate\Support\Facades\Schema::hasColumn('mesin', 'daya_watt')) {
            unset($data['daya_watt'], $data['faktor_beban_persen']);
            $peringatanDaya = 'Perubahan tersimpan, tetapi daya mesin TIDAK tersimpan: kolom daya belum ada di database. Jalankan "php artisan migrate --force" lalu isi ulang daya.';
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('mesin', 'printing_daya_watt')) {
            foreach (['printing_daya_watt', 'curring_daya_watt', 'printing_faktor_beban_persen', 'curring_faktor_beban_persen'] as $kolomPower) {
                unset($data[$kolomPower]);
            }
            $peringatanDaya ??= 'Perubahan tersimpan, tetapi daya printing/curring TIDAK tersimpan: kolomnya belum ada. Jalankan "php artisan migrate --force".';
        }
        $mesin = Mesin::findOrFail($id);
        $mesin->update($data);

        return back()->with($peringatanDaya ? 'error' : 'success', $peringatanDaya ?: 'Mesin berhasil diubah!');
    }

    public function destroy($id)
    {
        $mesin = Mesin::findOrFail($id);

        // Dulu method ini hanya berisi try/catch dengan komentar "mencegah
        // error constraint". Tapi tabel-tabel ini TIDAK punya foreign key
        // constraint sama sekali (lihat blok FK di repo ini), jadi tidak
        // ada error yang bisa ditangkap - penghapusan mesin yang masih
        // dipakai akan BERHASIL dan meninggalkan produk, bahan baku, dan
        // pemakaian tinta menunjuk mesin yang sudah tidak ada.
        // Karena itu pemakaiannya dicek lebih dulu, satu per satu.
        $pemakaian = [
            'Produk'        => DB::table('produk')->where('id_mesin', $id)->exists(),
            'Bahan Baku'    => DB::table('bahan_baku')->where('id_mesin', $id)->exists(),
            'Finishing'     => DB::table('finishing')->where('id_mesin', $id)->exists(),
            'Pemakaian Tinta' => DB::table('pemakaian_tinta')->where('id_mesin', $id)->exists(),
            'Karyawan'      => DB::table('karyawan_mesin')->where('id_mesin', $id)->exists(),
        ];

        $dipakai = array_keys(array_filter($pemakaian));
        if ($dipakai) {
            return back()->with('error',
                'Gagal hapus! Mesin ini masih dipakai pada: ' . implode(', ', $dipakai) . '.'
            );
        }

        DB::transaction(function () use ($id) {
            DB::table('karyawan_mesin')->where('id_mesin', $id)->delete();
            Mesin::where('id_mesin', $id)->delete();
        });

        return back()->with('success', 'Mesin berhasil dihapus!');
    }
}