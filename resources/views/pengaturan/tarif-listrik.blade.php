@extends('layouts.app')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-5xl mx-auto">

    <x-page-header title="Tarif Listrik per Divisi"
        subtitle="Tarif Rp/kWh tiap divisi (mesin) untuk HPP printing + curring. Terpisah dari Pengaturan Aplikasi supaya tidak menumpuk di pengaturan umum." />

    @if (session('success'))
        <div class="bg-emerald-50 text-emerald-600 p-4 rounded-2xl mb-6 font-medium">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl mb-6 font-medium">{{ session('error') }}</div>
    @endif
    @if (session('peringatan'))
        <div class="bg-amber-50 text-amber-700 p-4 rounded-2xl mb-6 font-medium">{{ session('peringatan') }}</div>
    @endif
    @if ($errors->any())
        <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl mb-6 font-medium">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @unless ($siapSimpan)
        <div class="bg-amber-50 text-amber-700 p-4 rounded-2xl mb-6 font-medium">
            Kolom tarif listrik per divisi belum ada di database. Jalankan migrasi dulu; halaman ini tetap bisa dilihat, tetapi belum bisa menyimpan.
        </div>
    @endunless

    <div class="grid gap-3 sm:grid-cols-3 mb-6">
        <div class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Listrik ({{ $titik->count() }} titik)</div>
            <div class="mt-1 text-lg font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_listrik']) }}</div>
            <div class="text-[11px] text-slate-400">tagihan bulanan</div>
        </div>
        <div class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Overhead Tetap ({{ $overheadAktif }} aktif)</div>
            <div class="mt-1 text-lg font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_overhead']) }}</div>
            <div class="text-[11px] text-slate-400">{{ $overhead->isEmpty() ? 'belum ada biaya tetap' : 'air, gaji, biaya tetap lain' }}</div>
        </div>
        <div class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Total Biaya Bulanan</div>
            <div class="mt-1 text-lg font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_bulanan']) }}</div>
            <div class="text-[11px] text-slate-400">listrik + biaya tetap</div>
        </div>
    </div>

    {{-- Impor data dari pemilik: titik, pemetaan mesin, dan overhead sekaligus.
         Tidak membuat mesin baru; nama yang tidak dikenal dilaporkan. --}}
    <x-card class="mb-6" title="Impor Data Tarif Listrik"
        subtitle="Berkas JSON berisi titik listrik, pemetaan nama mesin ke titik, dan biaya overhead. Mesin baru tidak dibuat dari impor.">
        <form method="POST" action="{{ route('tarif-listrik.impor') }}" enctype="multipart/form-data"
            class="flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-0 flex-1">
                <label for="berkas-impor-tarif" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Berkas JSON</label>
                <input type="file" name="berkas" id="berkas-impor-tarif" accept=".json,application/json"
                    class="w-full text-sm text-slate-600" />
            </div>
            <x-button type="submit" class="!px-6"><i class="fas fa-file-import mr-1"></i> Impor</x-button>
        </form>
        <p class="text-[11px] text-slate-400 mt-3">
            Contoh isi: <code>{"periode":"2026-11","titik":[{"nama":"Titik 1","tagihan_per_bulan":2174000,"kwh_per_bulan":1500}],
            "mesin":{"Rhinotec DTF60":"Titik 1"},"overhead":[{"nama":"Air PAM","kategori":"air","nominal":335000,"aktif":true}],"terapkan_tarif":true}</code>
        </p>
    </x-card>

    <x-card class="mb-6" title="Titik Listrik (Tagihan Nyata)"
        subtitle="Tagihan rupiah tiap meteran, bukan tarif PLN umum. Tarif efektif = tagihan ÷ kWh. Tanpa kWh rekening, kWh diestimasi dari pemakaian mesin yang tercatat di transaksi bulan itu.">
        @if ($titik->isEmpty())
            <p class="text-sm text-slate-500 mb-4">
                Belum ada titik listrik. Tambahkan meteran/titik listrik di bawah (nama, tagihan, kWh, periode).
                Pemetaan mesin→titik juga diisi manual. <b>Tidak ada mesin baru yang dibuat.</b>
            </p>
        @else
            <div class="space-y-4">
                @foreach ($titik as $t)
                    <div class="rounded-2xl border border-slate-100 bg-slate-50/40 p-4">
                        <form method="POST" action="{{ route('tarif-listrik.titik.simpan') }}" class="space-y-3">
                            @csrf
                            <div class="grid gap-3 md:grid-cols-12">
                                <div class="md:col-span-5">
                                    <label for="titik-nama-{{ $t->id }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Nama titik</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][nama]" id="titik-nama-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.nama', $t->nama) }}" />
                                </div>
                                <div class="md:col-span-2">
                                    <label for="titik-tagihan-{{ $t->id }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Tagihan (Rp)</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][tagihan_per_bulan]" id="titik-tagihan-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.tagihan_per_bulan', angka_input($t->tagihan, 2)) }}"
                                        class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" />
                                </div>
                                <div class="md:col-span-2">
                                    <label for="titik-kwh-{{ $t->id }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">kWh rekening</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][kwh_per_bulan]" id="titik-kwh-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.kwh_per_bulan', $t->kwh_rekening > 0 ? angka_input($t->kwh_rekening, 2) : '') }}"
                                        class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" placeholder="0 = estimasi" />
                                </div>
                                <div class="md:col-span-2">
                                    <label for="titik-periode-{{ $t->id }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Periode</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][periode]" id="titik-periode-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.periode', $t->periode) }}" placeholder="2026-11" />
                                </div>
                                <div class="md:col-span-1 flex items-end">
                                    <x-button type="submit" class="w-full !px-3">Simpan</x-button>
                                </div>
                            </div>

                            <div class="grid gap-3 md:grid-cols-12 md:items-center">
                                <div class="md:col-span-5 text-[11px] text-slate-500">
                                    <div>
                                        Tarif efektif:
                                        @if ($t->tarif === null)
                                            <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-600">belum bisa dihitung</span>
                                        @else
                                            <b class="text-slate-800">{{ rupiah($t->tarif) }}/kWh</b>
                                            <span class="text-slate-400">&middot; {{ angka($t->kwh, 2) }} kWh ({{ $t->sumber === 'rekening' ? 'rekening' : 'estimasi transaksi' }})</span>
                                        @endif
                                    </div>
                                    <div class="mt-1 text-slate-400">
                                        {{ $t->mesin->count() }} mesin:
                                        {{ $t->mesin->pluck('nama_mesin')->implode(', ') ?: 'belum ada' }}
                                    </div>
                                </div>
                                <div class="md:col-span-5">
                                    <label for="titik-catatan-{{ $t->id }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Catatan</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][catatan]" id="titik-catatan-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.catatan', $t->catatan) }}" />
                                </div>
                                <div class="md:col-span-2 flex items-end">
                                    <button type="submit"
                                        formaction="{{ route('tarif-listrik.titik.terapkan') }}"
                                        name="id_titik" value="{{ $t->id }}"
                                        class="w-full h-10 px-3 rounded-xl bg-indigo-600 text-white text-[11px] font-semibold hover:bg-indigo-700 disabled:opacity-50"
                                        @disabled($t->tarif === null)>
                                        <i class="fas fa-check mr-1"></i> Terapkan
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
            <p class="text-[11px] text-slate-400 mt-3">
                "Terapkan" menulis tarif titik ke <b>Tarif divisi</b> semua mesin di titik itu. Order lama tidak
                dihitung ulang. Bila kWh rekening diisi, angka rekening selalu menang atas estimasi.
            </p>
        @endif

        {{-- Tambah titik listrik baru. Semua nilai dari pemilik; tidak ada data bawaan di kode. --}}
        <div class="mt-5 pt-5 border-t border-slate-100">
            <h3 class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">Tambah Titik Listrik</h3>
            <form method="POST" action="{{ route('tarif-listrik.titik.tambah') }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 md:grid-cols-12">
                    <div class="md:col-span-4">
                        <label for="titik-tambah-nama" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Nama titik</label>
                        <x-form.input type="text" name="nama" id="titik-tambah-nama" value="{{ old('nama') }}" placeholder="mis. Kos di depan gudang" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="titik-tambah-tagihan" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Tagihan (Rp)</label>
                        <x-form.input type="text" name="tagihan_per_bulan" id="titik-tambah-tagihan" value="{{ old('tagihan_per_bulan') }}"
                            class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="titik-tambah-kwh" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">kWh rekening</label>
                        <x-form.input type="text" name="kwh_per_bulan" id="titik-tambah-kwh" value="{{ old('kwh_per_bulan') }}"
                            class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" placeholder="0 = estimasi" />
                    </div>
                    <div class="md:col-span-1">
                        <label for="titik-tambah-periode" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Periode</label>
                        <x-form.input type="text" name="periode" id="titik-tambah-periode" value="{{ old('periode') }}" placeholder="2026-11" />
                    </div>
                    <div class="md:col-span-3">
                        <label for="titik-tambah-catatan" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Catatan</label>
                        <x-form.input type="text" name="catatan" id="titik-tambah-catatan" value="{{ old('catatan') }}" />
                    </div>
                </div>
                <x-button type="submit"><i class="fas fa-plus mr-1"></i> Tambah Titik</x-button>
            </form>
        </div>

        {{-- Hapus titik: mesin di titik itu dilepas, tidak dihapus. --}}
        @if ($titik->isNotEmpty())
            <div class="mt-4 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2">
                <form method="POST" action="{{ route('tarif-listrik.titik.hapus') }}"
                    onsubmit="return confirm('Hapus titik listrik ini? Mesin di titik ini akan dilepas, mesin itu sendiri tidak dihapus.')">
                    @csrf
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="titik-hapus-id" class="text-[11px] text-slate-500">Hapus titik:</label>
                        <select id="titik-hapus-id" name="id_titik" class="rounded-xl border-slate-200 text-xs">
                            @foreach ($titik as $t)
                                <option value="{{ $t->id }}">{{ $t->nama }}</option>
                            @endforeach
                        </select>
                        <x-button type="submit" variant="danger" class="!px-3 !py-1.5 !text-[11px]">Hapus</x-button>
                    </div>
                </form>
            </div>
        @endif
    </x-card>

    {{-- Pemetaan manual mesin → titik listrik. Tidak ada pencocokan nama di kode. --}}
    <x-card class="mb-6" title="Pemetaan Mesin ke Titik Listrik"
        subtitle="Pilih titik listrik untuk tiap mesin. Mesin tanpa titik tidak dihitung listrik sampai dipilih. Penyimpanan hanya mengubah pemetaan, tidak menambah mesin.">
        @if ($baris->isEmpty())
            <x-empty-state title="Belum ada mesin" description="Tambahkan mesin di Master Mesin untuk dipetakan ke titik listrik." />
        @elseif ($titik->isEmpty())
            <x-empty-state title="Belum ada titik listrik" description="Tambahkan titik listrik dulu di atas, lalu pilih untuk tiap mesin." />
        @else
            <form method="POST" action="{{ route('tarif-listrik.mesin.simpan') }}" class="space-y-3">
                @csrf
                <div class="divide-y divide-slate-100">
                    @foreach ($baris as $b)
                        <div class="py-3 grid gap-3 md:grid-cols-12 md:items-center">
                            <div class="md:col-span-5 min-w-0">
                                <div class="text-sm font-semibold text-slate-800 break-words">{{ $b->nama_mesin }}</div>
                                @if ($b->tipe_mesin !== '')
                                    <div class="mt-1 text-[11px] text-slate-400">{{ $b->tipe_mesin }}</div>
                                @endif
                            </div>
                            <div class="md:col-span-7">
                                <select name="mesin_titik[{{ $b->id_mesin }}]" class="w-full rounded-xl border-slate-200 text-sm">
                                    <option value="">— Belum ada titik listrik —</option>
                                    @foreach ($titik as $t)
                                        <option value="{{ $t->id }}" @selected(((int) old('mesin_titik.' . $b->id_mesin, $b->titik_listrik_id)) === $t->id)>
                                            {{ $t->nama }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="pt-3 flex justify-end">
                    <x-button type="submit" class="!px-6">Simpan Pemetaan</x-button>
                </div>
            </form>
        @endif
    </x-card>

    <x-card class="mb-6" title="Biaya Overhead Bulanan"
        subtitle="Biaya tetap di luar listrik (mis. air, gaji staf). Dialokasikan ke HPP per jam mesin: tarif = total biaya aktif ÷ jam mesin bulan lalu. Tarif 0 bila belum ada jam mesin tercatat.">
        @if ($overhead->isEmpty())
            <p class="text-sm text-slate-500 mb-4">
                Belum ada biaya overhead. Tambahkan biaya tetap bulanan di bawah (mis. air, gaji staf).
                Tidak ada angka bawaan; nominal diisi pemilik.
            </p>
        @else
            <form method="POST" action="{{ route('tarif-listrik.overhead.simpan') }}" class="space-y-3">
                @csrf
                <div class="hidden md:grid md:grid-cols-12 gap-3 pb-2 text-[10px] font-semibold uppercase tracking-widest text-slate-400">
                    <div class="md:col-span-5">Nama biaya tetap</div>
                    <div class="md:col-span-3">Nominal per bulan</div>
                    <div class="md:col-span-3">Status HPP</div>
                    <div class="md:col-span-1 text-right">Hapus</div>
                </div>
                @foreach ($overhead as $o)
                    <div class="grid gap-3 md:grid-cols-12 md:items-center py-2 border-b border-slate-100 last:border-0">
                        <div class="md:col-span-5">
                            <x-form.input type="text" name="overhead[{{ $o->id }}][nama]" value="{{ old('overhead.' . $o->id . '.nama', $o->nama) }}" />
                            <div class="text-[10px] text-slate-400 mt-1 ml-1 uppercase tracking-widest">{{ $o->kategori }}</div>
                        </div>
                        <div class="md:col-span-3">
                            <x-form.input type="text" name="overhead[{{ $o->id }}][nominal]" value="{{ old('overhead.' . $o->id . '.nominal', angka_input((float) $o->nominal, 2)) }}"
                                class="format-ribuan" inputmode="numeric" autocomplete="off" placeholder="Rp per bulan" />
                        </div>
                        <div class="md:col-span-3 flex items-center gap-4">
                            <input type="hidden" name="overhead[{{ $o->id }}][aktif]" value="0">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                                <input type="checkbox" name="overhead[{{ $o->id }}][aktif]" value="1" @checked((bool) $o->aktif)>
                                Dihitung ke HPP
                            </label>
                        </div>
                        <div class="md:col-span-1 flex items-center justify-end">
                            {{-- Tombol hapus memakai form simpan di atas (formaction),
                                 bukan <form> bersarang: HTML tidak mengizinkan form di
                                 dalam form sehingga tombol hapus tidak pernah mengirim. --}}
                            <button type="submit"
                                formaction="{{ route('tarif-listrik.overhead.hapus') }}"
                                name="id" value="{{ $o->id }}"
                                formnovalidate
                                onclick="return confirm('Hapus baris biaya overhead ini?')"
                                class="h-9 w-9 rounded-lg text-rose-500 hover:bg-rose-50" title="Hapus">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                @endforeach

                <div class="pt-3 flex flex-wrap items-center justify-between gap-3">
                    <div class="text-[11px] text-slate-500">
                        Total aktif <b class="text-slate-800">{{ rupiah($ringkasanBiaya['total_overhead']) }}</b>/bulan &middot;
                        jam mesin {{ $ringkasanBiaya['periode_acuan'] }}: <b class="text-slate-800">{{ angka($ringkasanBiaya['jam_acuan'], 2) }} jam</b> &middot;
                        tarif <b class="text-slate-800">{{ rupiah($ringkasanBiaya['tarif_overhead_acuan']) }}/jam</b>
                        @if ($ringkasanBiaya['tarif_overhead_berjalan'] > 0)
                            &middot; dipakai order baru: <b class="text-slate-800">{{ rupiah($ringkasanBiaya['tarif_overhead_berjalan']) }}/jam</b>
                        @endif
                    </div>
                    <x-button type="submit" class="!px-6">Simpan Overhead</x-button>
                </div>
            </form>
            @if ($ringkasanBiaya['tarif_overhead_acuan'] <= 0)
                <p class="text-[11px] text-amber-600 mt-2">
                    Belum ada jam mesin tercatat pada {{ $ringkasanBiaya['periode_acuan'] }}. Isi jam printing/curring
                    per unit di Master Produk dan pastikan ada transaksi bulan itu, atau overhead tidak dibebankan.
                </p>
            @endif
        @endif

        <div class="mt-5 pt-5 border-t border-slate-100">
            <h3 class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">Tambah Biaya Overhead Bulanan</h3>
            <form method="POST" action="{{ route('tarif-listrik.overhead.tambah') }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 md:grid-cols-12 md:items-end">
                    <div class="md:col-span-4">
                        <label for="overhead-tambah-nama" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Nama</label>
                        <x-form.input type="text" name="nama" id="overhead-tambah-nama" value="{{ old('nama') }}" placeholder="mis. Air PAM / Gaji Staf" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="overhead-tambah-kategori" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Kategori</label>
                        <x-form.input type="text" name="kategori" id="overhead-tambah-kategori" value="{{ old('kategori', 'lain') }}" />
                    </div>
                    <div class="md:col-span-3">
                        <label for="overhead-tambah-nominal" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-1.5">Nominal per bulan (Rp)</label>
                        <x-form.input type="text" name="nominal" id="overhead-tambah-nominal" value="{{ old('nominal') }}"
                            class="format-ribuan" inputmode="numeric" autocomplete="off" />
                    </div>
                    <div class="md:col-span-1">
                        <x-button type="submit" class="w-full"><i class="fas fa-plus"></i></x-button>
                    </div>
                </div>
                <input type="hidden" name="aktif" value="0">
                <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="aktif" value="1" checked>
                    Dihitung ke HPP
                </label>
            </form>
        </div>
    </x-card>


    <form method="POST" action="{{ route('tarif-listrik.update') }}" class="space-y-5">
        @csrf

        <x-card title="Tarif Default"
            subtitle="Dipakai untuk divisi yang tarifnya masih kosong atau 0. Isi sesuai tarif kWh pada rekening / meteran yang benar-benar berlaku.">
            <div class="max-w-sm">
                <label for="tarif_default" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Tarif default (Rp/kWh)</label>
                <x-form.input type="text" name="tarif_default" id="tarif_default"
                    value="{{ old('tarif_default', $tarifTersimpan > 0 ? angka_input($tarifTersimpan, 2) : '') }}"
                    class="format-ribuan-desimal" inputmode="decimal" autocomplete="off"
                    placeholder="Isi tarif kWh" :disabled="! $siapSimpan" />
                <p class="text-xs text-slate-400 mt-2 ml-1">
                    Kosong/0 = mesin tanpa tarif khusus belum dihitung listrik sampai tarif diisi. Order yang sudah
                    tersimpan tidak dihitung ulang; tarif ini dipakai untuk order baru.
                </p>
            </div>
        </x-card>

        <x-card title="Tarif per Divisi (Mesin)"
            subtitle="Divisi di aplikasi ini = mesin. Daya dan faktor beban diatur di Master Mesin; halaman ini hanya mengatur tarif Rp/kWh tiap divisi.">
            @if ($baris->isEmpty())
                <x-empty-state title="Belum ada mesin" description="Tambahkan mesin di Master Mesin untuk mengatur tarif listrik per divisi." />
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($baris as $b)
                        <div class="py-4 grid gap-3 md:grid-cols-12 md:items-center">
                            <div class="md:col-span-4 min-w-0">
                                <div class="text-sm font-semibold text-slate-800 break-words">{{ $b->nama_mesin }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-400">
                                    @if ($b->tipe_mesin !== '')
                                        <span>{{ $b->tipe_mesin }}</span>
                                    @endif
                                    <span class="px-2 py-0.5 rounded-full {{ $b->tampil_divisi ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $b->tampil_divisi ? 'Divisi' : 'Pendukung' }}
                                    </span>
                                    @if (! $b->punya_daya)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-600">Daya belum diisi</span>
                                    @endif
                                </div>
                            </div>

                            <div class="md:col-span-3 text-xs text-slate-500 space-y-0.5">
                                @if ($b->adalah_dtf)
                                    <div>Printing: <span class="font-medium text-slate-700">{{ angka($b->printing_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->printing_faktor_beban_persen, 0) }}%</span></div>
                                    <div>Curring: <span class="font-medium text-slate-700">{{ angka($b->curring_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->curring_faktor_beban_persen, 0) }}%</span></div>
                                    <div class="text-[11px] text-slate-400">
                                        {{ angka($b->printing_kwh_per_jam, 4) }} kWh/jam &middot; {{ angka($b->curring_kwh_per_jam, 4) }} kWh/jam
                                    </div>
                                @else
                                    <div>{{ $b->printing_dari_daya_umum ? 'Daya mesin' : 'Printing' }}: <span class="font-medium text-slate-700">{{ angka($b->printing_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->printing_faktor_beban_persen, 0) }}%</span></div>
                                    <div class="text-[11px] text-slate-400">
                                        {{ angka($b->printing_kwh_per_jam, 4) }} kWh/jam &middot; tanpa curring (bukan DTF)
                                    </div>
                                @endif
                            </div>

                            <div class="md:col-span-2 text-xs text-slate-500 space-y-0.5">
                                <div>{{ rupiah($b->printing_rp_per_jam) }}<span class="text-slate-400">/jam</span></div>
                                @if ($b->adalah_dtf)
                                    <div>{{ rupiah($b->curring_rp_per_jam) }}<span class="text-slate-400">/jam curring</span></div>
                                @endif
                            </div>

                            <div class="md:col-span-3">
                                <label for="tarif-{{ $b->id_mesin }}" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Tarif divisi (Rp/kWh)</label>
                                <x-form.input type="text" name="tarif[{{ $b->id_mesin }}]" id="tarif-{{ $b->id_mesin }}"
                                    value="{{ old('tarif.' . $b->id_mesin, angka_input($b->tarif_divisi, 2)) }}"
                                    class="format-ribuan-desimal" inputmode="decimal" autocomplete="off"
                                    placeholder="Ikut default" :disabled="! $siapSimpan" />
                                <p class="text-[11px] mt-1 ml-1 {{ $b->tarif_dari_default ? 'text-slate-400' : 'text-emerald-600' }}">
                                    @if ($b->tarif_dari_default)
                                        Kosong/0 = ikut tarif default ({{ rupiah($b->tarif_efektif) }}/kWh)
                                    @else
                                        Tarif khusus divisi: {{ rupiah($b->tarif_efektif) }}/kWh
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="pt-5 mt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100">
                <a href="{{ url('/mesin') }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                    <i class="fas fa-cog mr-1"></i> Atur daya &amp; faktor beban di Master Mesin
                </a>
                <x-button type="submit" class="!px-10" :disabled="! $siapSimpan">Simpan Tarif</x-button>
            </div>
        </x-card>
    </form>

    @if ($produkBelumJam->isNotEmpty())
        <x-card class="mt-6" title="Jam Printing per Unit Masih 0"
            subtitle="Daya dan tarif sudah diisi pun, HPP listrik tetap Rp 0 untuk produk ini sampai jam printing per unit diisi di Master Produk.">
            <div class="divide-y divide-slate-100">
                @foreach ($produkBelumJam as $p)
                    <div class="py-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-slate-700 break-words">{{ $p->nama_produk }}</div>
                            <div class="text-[11px] text-slate-400">
                                {{ $p->nama_mesin ?: 'Belum ada mesin' }}
                            </div>
                        </div>
                        <a href="{{ url('/produk?search=' . urlencode($p->nama_produk)) }}"
                            class="text-[11px] font-medium text-indigo-600 hover:text-indigo-700">
                            Isi jam printing <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                @endforeach
            </div>
            <p class="text-[11px] text-slate-400 mt-3">
                Maksimal 20 produk ditampilkan. Produk jasa/finishing yang memang tidak memakai mesin cetak boleh dibiarkan 0.
            </p>
        </x-card>
    @endif
</div>
@endsection
