@extends('layouts.app')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-6xl mx-auto space-y-6">

    <x-page-header title="Tarif Listrik per Divisi"
        subtitle="Tagihan listrik nyata per titik (meteran) dan biaya tetap bulanan yang masuk ke HPP mesin. Halaman ini hanya mengatur tarif; order yang sudah tersimpan tidak dihitung ulang." />

    @if (session('success'))
        <div class="bg-emerald-50 text-emerald-600 p-4 rounded-2xl font-medium">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl font-medium">{{ session('error') }}</div>
    @endif
    @if (session('peringatan'))
        <div class="bg-amber-50 text-amber-700 p-4 rounded-2xl font-medium">{{ session('peringatan') }}</div>
    @endif
    @if ($errors->any())
        <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl font-medium">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @unless ($siapSimpan)
        <div class="bg-amber-50 text-amber-700 p-4 rounded-2xl font-medium">
            Kolom tarif listrik per divisi belum ada di database. Jalankan migrasi dulu; halaman ini tetap bisa dilihat, tetapi belum bisa menyimpan tarif.
        </div>
    @endunless

    {{-- RINGKASAN BIAYA BULANAN --}}
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Listrik ({{ $titik->count() }} titik)</div>
            <div class="mt-1 text-xl font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_listrik']) }}</div>
            <div class="text-[11px] text-slate-400">jumlah tagihan per bulan</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Biaya Tetap ({{ $overheadAktif }} aktif)</div>
            <div class="mt-1 text-xl font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_overhead']) }}</div>
            <div class="text-[11px] text-slate-400">{{ $overhead->isEmpty() ? 'belum ada biaya tetap' : 'air, gaji, biaya tetap lain' }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Total Biaya Bulanan</div>
            <div class="mt-1 text-xl font-bold text-slate-800">{{ rupiah($ringkasanBiaya['total_bulanan']) }}</div>
            <div class="text-[11px] text-slate-400">listrik + biaya tetap</div>
        </div>
    </div>

    {{-- IMPOR DATA --}}
    <x-card title="Impor Data Tarif Listrik"
        subtitle="Memasukkan titik listrik, pemetaan nama mesin ke titik, dan biaya tetap sekaligus dari satu berkas JSON. Impor tidak membuat atau menghapus mesin.">
        <form method="POST" action="{{ route('tarif-listrik.impor') }}" enctype="multipart/form-data"
            class="flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <div class="min-w-0 flex-1">
                <label for="berkas-impor-tarif" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">
                    Berkas JSON
                </label>
                <input type="file" name="berkas" id="berkas-impor-tarif" accept=".json,application/json"
                    class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200" />
                <p class="text-[11px] text-slate-400 mt-1.5">
                    Nama mesin di berkas harus sama dengan Master Mesin. Nama yang tidak cocok dilewati dan dilaporkan, bukan dibuat otomatis.
                </p>
            </div>
            <x-button type="submit" class="!px-6 shrink-0"><i class="fas fa-file-import mr-1"></i> Impor</x-button>
        </form>

        <details class="mt-3">
            <summary class="text-[11px] font-medium text-indigo-600 cursor-pointer select-none">Lihat contoh isi berkas</summary>
            <pre class="mt-2 overflow-x-auto rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600">{
  "periode": "2026-11",
  "titik": [
    { "nama": "Titik 1", "tagihan_per_bulan": 2174000, "kwh_per_bulan": 1500, "catatan": "Pengda, Rhino DTF, Epson F7270" }
  ],
  "mesin": { "Rhino DTF": "Titik 1" },
  "overhead": [
    { "nama": "Air PAM", "kategori": "air", "nominal": 335000, "aktif": true }
  ],
  "terapkan_tarif": true
}</pre>
        </details>
    </x-card>

    {{-- TITIK LISTRIK --}}
    <x-card title="Titik Listrik (Tagihan Nyata)"
        subtitle="Satu titik = satu meteran/rekening. Tarif efektif dihitung otomatis: tagihan bulanan ÷ pemakaian kWh. Isi kWh dari rekening bila ada; bila kosong (0), kWh diestimasi dari jam mesin yang tercatat pada periode itu.">
        @if ($titik->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-6 text-center">
                <p class="text-sm font-medium text-slate-600">Belum ada titik listrik.</p>
                <p class="text-xs text-slate-400 mt-1">Tambahkan meteran di bagian bawah: nama, tagihan bulanan, dan kWh. Tidak ada angka bawaan di aplikasi.</p>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($titik as $t)
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
                        <form method="POST" action="{{ route('tarif-listrik.titik.simpan') }}" class="space-y-4">
                            @csrf

                            {{-- Ringkasan titik --}}
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-slate-800 break-words">{{ $t->nama }}</div>
                                    <div class="mt-1 text-[11px] text-slate-500">
                                        Periode {{ $t->periode ?: '—' }}
                                        &middot; {{ $t->mesin->count() }} mesin terhubung
                                    </div>
                                    <div class="mt-1 text-[11px] text-slate-500 break-words">
                                        {{ $t->mesin->pluck('nama_mesin')->implode(', ') ?: 'Belum ada mesin dipetakan' }}
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    @if ($t->tarif === null)
                                        <span class="inline-block px-2.5 py-1 rounded-full bg-rose-50 text-rose-600 text-[11px] font-semibold">Tarif belum bisa dihitung</span>
                                        <div class="mt-1 text-[11px] text-slate-400">isi kWh atau pastikan ada transaksi</div>
                                    @else
                                        <div class="text-xl font-bold text-slate-900">{{ rupiah($t->tarif) }}<span class="text-xs font-medium text-slate-400">/kWh</span></div>
                                        <div class="text-[11px] text-slate-500">
                                            dari {{ angka($t->kwh, 2) }} kWh
                                            <span class="text-slate-400">({{ $t->sumber === 'rekening' ? 'rekening' : 'estimasi transaksi' }})</span>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Isian titik --}}
                            <div class="flex flex-wrap gap-3">
                                <div class="grow basis-64 min-w-0">
                                    <label for="titik-nama-{{ $t->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nama titik / meteran</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][nama]" id="titik-nama-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.nama', $t->nama) }}" />
                                    <p class="text-[11px] text-slate-400 mt-1">Nama bebas, mis. &ldquo;Titik 1 &ndash; ruang produksi&rdquo;.</p>
                                </div>
                                <div class="w-40">
                                    <label for="titik-tagihan-{{ $t->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Tagihan / bulan (Rp)</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][tagihan_per_bulan]" id="titik-tagihan-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.tagihan_per_bulan', angka_input($t->tagihan, 2)) }}"
                                        class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" />
                                    <p class="text-[11px] text-slate-400 mt-1">Angka dari rekening/token.</p>
                                </div>
                                <div class="w-40">
                                    <label for="titik-kwh-{{ $t->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Pemakaian (kWh)</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][kwh_per_bulan]" id="titik-kwh-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.kwh_per_bulan', $t->kwh_rekening > 0 ? angka_input($t->kwh_rekening, 2) : '') }}"
                                        class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" placeholder="0 = estimasi" />
                                    <p class="text-[11px] text-slate-400 mt-1">Dari rekening. 0 = estimasi.</p>
                                </div>
                                <div class="w-28">
                                    <label for="titik-periode-{{ $t->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Periode</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][periode]" id="titik-periode-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.periode', $t->periode) }}" placeholder="2026-11" />
                                    <p class="text-[11px] text-slate-400 mt-1">YYYY-MM</p>
                                </div>
                                <div class="grow basis-56 min-w-0">
                                    <label for="titik-catatan-{{ $t->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Catatan (opsional)</label>
                                    <x-form.input type="text" name="titik[{{ $t->id }}][catatan]" id="titik-catatan-{{ $t->id }}"
                                        value="{{ old('titik.' . $t->id . '.catatan', $t->catatan) }}" placeholder="mis. mesin yang dilayani" />
                                    <p class="text-[11px] text-slate-400 mt-1">Hanya keterangan, tidak memengaruhi hitungan.</p>
                                </div>
                            </div>

                            {{-- Aksi titik --}}
                            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 pt-3">
                                <x-button type="submit" variant="secondary" class="!px-4">Simpan perubahan</x-button>
                                <button type="submit"
                                    formaction="{{ route('tarif-listrik.titik.terapkan') }}"
                                    name="id_titik" value="{{ $t->id }}"
                                    class="h-10 px-4 rounded-lg bg-indigo-600 text-white text-[12px] font-semibold hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed"
                                    @disabled($t->tarif === null)>
                                    <i class="fas fa-check mr-1"></i> Terapkan tarif ke mesin titik ini
                                </button>
                            </div>
                            <p class="text-[11px] text-slate-400 text-right">
                                &ldquo;Terapkan&rdquo; menulis tarif titik ke semua mesin di titik ini. Order lama tidak dihitung ulang; angka rekening selalu menang atas estimasi.
                            </p>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Tambah titik --}}
        <div class="mt-5 pt-5 border-t border-slate-200">
            <h3 class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">Tambah Titik Listrik</h3>
            <form method="POST" action="{{ route('tarif-listrik.titik.tambah') }}" class="space-y-3">
                @csrf
                <div class="flex flex-wrap gap-3">
                    <div class="grow basis-64 min-w-0">
                        <label for="titik-tambah-nama" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nama titik / meteran</label>
                        <x-form.input type="text" name="nama" id="titik-tambah-nama" value="{{ old('nama') }}" placeholder="mis. Titik 1 - ruang produksi" />
                    </div>
                    <div class="w-40">
                        <label for="titik-tambah-tagihan" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Tagihan / bulan (Rp)</label>
                        <x-form.input type="text" name="tagihan_per_bulan" id="titik-tambah-tagihan" value="{{ old('tagihan_per_bulan') }}"
                            class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" />
                    </div>
                    <div class="w-40">
                        <label for="titik-tambah-kwh" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Pemakaian (kWh)</label>
                        <x-form.input type="text" name="kwh_per_bulan" id="titik-tambah-kwh" value="{{ old('kwh_per_bulan') }}"
                            class="format-ribuan-desimal" inputmode="decimal" autocomplete="off" placeholder="0 = estimasi" />
                    </div>
                    <div class="w-28">
                        <label for="titik-tambah-periode" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Periode</label>
                        <x-form.input type="text" name="periode" id="titik-tambah-periode" value="{{ old('periode') }}" placeholder="2026-11" />
                    </div>
                    <div class="grow basis-56 min-w-0">
                        <label for="titik-tambah-catatan" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Catatan (opsional)</label>
                        <x-form.input type="text" name="catatan" id="titik-tambah-catatan" value="{{ old('catatan') }}" />
                    </div>
                </div>
                <x-button type="submit"><i class="fas fa-plus mr-1"></i> Tambah Titik</x-button>
            </form>
        </div>

        {{-- Hapus titik --}}
        @if ($titik->isNotEmpty())
            <div class="mt-4 pt-4 border-t border-slate-200">
                <form method="POST" action="{{ route('tarif-listrik.titik.hapus') }}"
                    onsubmit="return confirm('Hapus titik listrik ini? Mesin di titik ini akan dilepas, mesin itu sendiri tidak dihapus.')"
                    class="flex flex-wrap items-end justify-end gap-2">
                    @csrf
                    <div>
                        <label for="titik-hapus-id" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Hapus titik</label>
                        <select id="titik-hapus-id" name="id_titik" class="rounded-lg border-slate-200 text-sm min-w-[12rem]">
                            @foreach ($titik as $t)
                                <option value="{{ $t->id }}">{{ $t->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-button type="submit" variant="danger" class="!px-4">Hapus</x-button>
                </form>
            </div>
        @endif
    </x-card>

    {{-- PEMETAAN MESIN -> TITIK --}}
    <x-card title="Pemetaan Mesin ke Titik Listrik"
        subtitle="Pilih meteran tempat tiap mesin terpasang. Mesin tanpa titik tidak dihitung listrik. Satu titik bisa dipakai banyak mesin.">
        @if ($baris->isEmpty())
            <x-empty-state title="Belum ada mesin" description="Tambahkan mesin di Master Mesin untuk dipetakan ke titik listrik." />
        @elseif ($titik->isEmpty())
            <x-empty-state title="Belum ada titik listrik" description="Tambahkan titik listrik dulu di atas, lalu pilih untuk tiap mesin." />
        @else
            @php
                $totalMesin = $baris->count();
                $totalTerhubung = $baris->filter(function ($b) use ($titik) {
                    $idTitik = (int) $b->titik_listrik_id;

                    return $idTitik > 0 && $titik->firstWhere('id', $idTitik);
                })->count();
            @endphp

            <div id="kartu-pemetaan-mesin">
                <form method="POST" action="{{ route('tarif-listrik.mesin.simpan') }}" class="space-y-4">
                    @csrf

                    {{-- Toolbar: cari + filter status --}}
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="relative w-full sm:max-w-xs min-w-0">
                            <i class="fas fa-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-500"></i>
                            <input type="search" id="pemetaan-mesin-cari"
                                placeholder="Cari nama mesin, tipe..."
                                autocomplete="off"
                                aria-label="Cari mesin"
                                class="w-full rounded-lg border border-slate-400 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 !min-h-[44px] focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30" />
                        </div>

                        <div class="inline-flex flex-wrap rounded-lg border border-slate-200 bg-slate-50 p-1" role="group" aria-label="Filter status pemetaan">
                            <button type="button" data-pemetaan-filter="semua"
                                class="rounded-md px-3 py-1.5 !min-h-[44px] text-xs font-medium bg-indigo-600 text-white shadow-sm">Semua <span>({{ $totalMesin }})</span></button>
                            <button type="button" data-pemetaan-filter="belum"
                                class="rounded-md px-3 py-1.5 !min-h-[44px] text-xs font-medium text-slate-800 hover:bg-white">Belum dipetakan <span>({{ $totalMesin - $totalTerhubung }})</span></button>
                            <button type="button" data-pemetaan-filter="sudah"
                                class="rounded-md px-3 py-1.5 !min-h-[44px] text-xs font-medium text-slate-800 hover:bg-white">Sudah dipetakan <span>({{ $totalTerhubung }})</span></button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[12px] text-slate-500">
                        <p id="pemetaan-jumlah" aria-live="polite">
                            {{ $totalMesin }} dari {{ $totalMesin }} mesin ditampilkan · {{ $totalMesin - $totalTerhubung }} belum dipetakan
                        </p>
                        <p class="text-[11px] text-slate-500">Kosongkan = tidak dihitung listrik. Satu mesin hanya dipetakan ke satu titik; satu titik bisa dipakai banyak mesin.</p>
                    </div>

                    <div class="overflow-hidden rounded-2xl border border-slate-200 divide-y divide-slate-100 bg-white">
                        @foreach ($baris as $b)
                            @php
                                $idTerpilih = (int) old('mesin_titik.' . $b->id_mesin, $b->titik_listrik_id);
                                $titikTerpilih = $idTerpilih > 0 ? $titik->firstWhere('id', $idTerpilih) : null;
                                $terhubung = $idTerpilih > 0 && $titikTerpilih;
                                $kataCari = strtolower(trim($b->nama_mesin . ' ' . $b->tipe_mesin));
                            @endphp

                            <div class="pemetaan-row p-3.5 sm:p-4 transition-colors hover:bg-slate-50/70"
                                data-search="{{ $kataCari }}">

                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    {{-- Identitas mesin --}}
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-semibold text-slate-900 break-words">{{ $b->nama_mesin }}</span>

                                            <span class="pemetaan-status inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold
                                                {{ $terhubung ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                                <span class="pemetaan-status-text">{{ $terhubung ? 'Terhubung' : 'Belum dipetakan' }}</span>
                                            </span>

                                            @if ($b->adalah_dtf)
                                                <span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-600">DTF</span>
                                            @endif

                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-medium
                                                {{ $b->tampil_divisi ? 'bg-slate-100 text-slate-600' : 'bg-slate-100 text-slate-500' }}">
                                                {{ $b->tampil_divisi ? 'Divisi' : 'Pendukung' }}
                                            </span>

                                            @if (! $b->punya_daya)
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700">Daya belum diisi</span>
                                            @endif
                                        </div>

                                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 break-words">
                                            <span>
                                                <span>Tipe:</span>
                                                {{ $b->tipe_mesin !== '' ? $b->tipe_mesin : 'tanpa tipe' }}
                                            </span>
                                            <span>
                                                <span>Printing:</span>
                                                {{ angka($b->printing_daya_watt, 0) }} W
                                            </span>
                                            @if ($b->adalah_dtf)
                                                <span>
                                                    <span>Curring:</span>
                                                    {{ angka($b->curring_daya_watt, 0) }} W
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Pilih titik listrik --}}
                                    <div class="w-full sm:w-72 shrink-0">
                                        <label for="mesin-titik-{{ $b->id_mesin }}"
                                            class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">
                                            Titik listrik (meteran)
                                        </label>
                                        <select name="mesin_titik[{{ $b->id_mesin }}]" id="mesin-titik-{{ $b->id_mesin }}"
                                            class="w-full rounded-lg border border-slate-400 bg-white py-2 px-3 pr-8 text-sm text-slate-900 shadow-sm !min-h-[44px] cursor-pointer
                                                focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
                                            <option value="">Belum dipetakan</option>
                                            @foreach ($titik as $t)
                                                <option value="{{ $t->id }}" @selected($idTerpilih === $t->id)>
                                                    {{ $t->nama }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <p class="pemetaan-titik-nama mt-1.5 text-[11px] break-words
                                            {{ $terhubung ? 'text-slate-500' : 'text-amber-700' }}">
                                            {{ $terhubung ? '→ ' . ($titikTerpilih->nama ?? '') : 'Tidak dihitung listrik' }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Empty filtered state --}}
                    <div id="pemetaan-kosong-filter" class="hidden rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-5 text-center">
                        <p class="text-sm font-medium text-slate-600">Tidak ada mesin yang cocok.</p>
                        <p class="mt-1 text-xs text-slate-500">Ubah kata kunci atau filter status.</p>
                    </div>

                    {{-- Aksi simpan --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4">
                        <p class="text-[12px] text-slate-500">
                            Kosongkan titik bila mesin tidak dihitung listrik. Perubahan semua mesin disimpan sekaligus.
                        </p>
                        <button type="submit"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2.5 !min-h-[44px] text-[13px] font-semibold text-white shadow-sm
                                hover:bg-indigo-700 active:scale-[0.97] transition-colors transition-transform focus-visible:ring-2 focus-visible:ring-indigo-500/30">
                            <i class="fas fa-save" aria-hidden="true"></i>
                            Simpan Pemetaan
                        </button>
                    </div>
                </form>
            </div>

            @push('scripts')
            <script>
                (function () {
                    var kartu = document.getElementById('kartu-pemetaan-mesin');
                    if (!kartu) return;

                    var cari = document.getElementById('pemetaan-mesin-cari');
                    var kosong = document.getElementById('pemetaan-kosong-filter');
                    var hitung = document.getElementById('pemetaan-jumlah');
                    var chips = kartu.querySelectorAll('[data-pemetaan-filter]');
                    var rows = kartu.querySelectorAll('.pemetaan-row');
                    var filterMode = 'semua';
                    var total = rows.length;

                    function namaTitik(select) {
                        var opsi = select.options[select.selectedIndex];
                        return opsi && opsi.value ? opsi.textContent.trim() : '';
                    }

                    function perbaruiBaris(row) {
                        var select = row.querySelector('select[name^="mesin_titik"]');
                        if (!select) return;
                        var terhubung = select.value !== '';
                        var pill = row.querySelector('.pemetaan-status');
                        var pillText = row.querySelector('.pemetaan-status-text');
                        var titikNama = row.querySelector('.pemetaan-titik-nama');

                        if (pill) {
                            pill.classList.toggle('bg-emerald-50', terhubung);
                            pill.classList.toggle('text-emerald-700', terhubung);
                            pill.classList.toggle('bg-amber-50', !terhubung);
                            pill.classList.toggle('text-amber-700', !terhubung);
                        }
                        if (pillText) pillText.textContent = terhubung ? 'Terhubung' : 'Belum dipetakan';
                        if (titikNama) {
                            titikNama.textContent = terhubung ? '→ ' + namaTitik(select) : 'Tidak dihitung listrik';
                            titikNama.classList.toggle('text-slate-500', terhubung);
                            titikNama.classList.toggle('text-amber-700', !terhubung);
                        }
                    }

                    function saring() {
                        var kata = (cari && cari.value ? cari.value : '').toLowerCase().trim();
                        var tampil = 0;
                        var totalBelum = 0;

                        rows.forEach(function (row) {
                            var select = row.querySelector('select[name^="mesin_titik"]');
                            var terhubung = select ? select.value !== '' : false;
                            if (!terhubung) totalBelum++;

                            var cocokKata = kata === '' || (row.getAttribute('data-search') || '').indexOf(kata) !== -1;
                            var cocokStatus = filterMode === 'semua'
                                || (filterMode === 'sudah' && terhubung)
                                || (filterMode === 'belum' && !terhubung);
                            var tampilkan = cocokKata && cocokStatus;

                            row.classList.toggle('hidden', !tampilkan);
                            if (tampilkan) tampil++;
                        });

                        if (hitung) {
                            hitung.textContent = tampil + ' dari ' + total + ' mesin ditampilkan · ' + totalBelum + ' belum dipetakan';
                        }
                        if (kosong) kosong.classList.toggle('hidden', tampil !== 0);
                    }

                    rows.forEach(perbaruiBaris);

                    if (cari) cari.addEventListener('input', saring);

                    rows.forEach(function (row) {
                        var select = row.querySelector('select[name^="mesin_titik"]');
                        if (!select) return;
                        select.addEventListener('change', function () {
                            perbaruiBaris(row);
                            saring();
                        });
                    });

                    chips.forEach(function (chip) {
                        chip.addEventListener('click', function () {
                            filterMode = chip.getAttribute('data-pemetaan-filter') || 'semua';
                            chips.forEach(function (c) {
                                var aktif = c === chip;
                                c.classList.toggle('bg-indigo-600', aktif);
                                c.classList.toggle('text-white', aktif);
                                c.classList.toggle('shadow-sm', aktif);
                                c.classList.toggle('text-slate-800', !aktif);
                                c.classList.toggle('hover:bg-white', !aktif);
                            });
                            saring();
                        });
                    });

                    saring();
                })();
            </script>
            @endpush
        @endif
    </x-card>

    {{-- GABUNG MESIN DUPLIKAT --}}
    @if ($baris->count() > 1)
        <x-card title="Gabungkan Mesin Duplikat"
            subtitle="Dua baris mesin bisa saja sebenarnya satu mesin fisik: satu memakai nama merek, satu memakai nama model. Gabungkan agar tarif listrik hanya muncul satu kali.">
            <form method="POST" action="{{ route('tarif-listrik.mesin.gabung') }}"
                class="space-y-4"
                onsubmit="return confirm('Gabungkan mesin duplikat ini? Semua produk, tinta, biaya, dan pemetaan dipindahkan ke mesin utama, lalu baris duplikat dihapus. Tindakan ini tidak bisa dibatalkan.');">
                @csrf
                <div class="flex flex-wrap gap-3">
                    <div class="grow basis-64 min-w-0">
                        <label for="gabung-utama" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Mesin yang dipertahankan (utama)</label>
                        <select id="gabung-utama" name="id_mesin_utama" class="w-full rounded-lg border-slate-200 text-sm">
                            <option value="">— Pilih mesin utama —</option>
                            @foreach ($baris as $b)
                                <option value="{{ $b->id_mesin }}">{{ $b->nama_mesin }} ({{ angka($b->printing_daya_watt, 0) }} W)</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1">Nama dan setelan mesin ini yang dipakai setelah penggabungan.</p>
                    </div>
                    <div class="grow basis-64 min-w-0">
                        <label for="gabung-duplikat" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Mesin duplikat (akan dihapus)</label>
                        <select id="gabung-duplikat" name="id_mesin_duplikat" class="w-full rounded-lg border-slate-200 text-sm">
                            <option value="">— Pilih baris duplikat —</option>
                            @foreach ($baris as $b)
                                <option value="{{ $b->id_mesin }}">{{ $b->nama_mesin }} ({{ angka($b->printing_daya_watt, 0) }} W)</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1">Produk, pemakaian tinta, biaya, karyawan, dan pemetaan titiknya dipindahkan ke mesin utama.</p>
                    </div>
                </div>

                <div id="gabung-preview" class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 text-[12px] text-slate-600">
                    Pilih kedua mesin untuk melihat ringkasan penggabungan.
                </div>

                <label class="inline-flex items-start gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="pakai_daya_duplikat" value="1" class="mt-0.5">
                    <span>Ambil <b>daya &amp; faktor beban</b> dari mesin duplikat (dipakai bila angka watt yang benar ada di baris model).</span>
                </label>

                <div class="flex justify-end">
                    <x-button type="submit" variant="danger" class="!px-6"><i class="fas fa-compress-alt mr-1"></i> Gabungkan Mesin</x-button>
                </div>
            </form>
        </x-card>

        @push('scripts')
        <script>
            (function () {
                var utama = document.getElementById('gabung-utama');
                var duplikat = document.getElementById('gabung-duplikat');
                var preview = document.getElementById('gabung-preview');
                if (!utama || !duplikat || !preview) return;

                function label(select) {
                    var opsi = select.options[select.selectedIndex];
                    return opsi && opsi.value ? opsi.textContent.trim() : '';
                }

                function perbarui() {
                    var a = label(utama);
                    var b = label(duplikat);

                    if (!a || !b) {
                        preview.textContent = 'Pilih kedua mesin untuk melihat ringkasan penggabungan.';
                        return;
                    }

                    if (utama.value === duplikat.value) {
                        preview.textContent = 'Mesin utama dan mesin duplikat tidak boleh sama.';
                        return;
                    }

                    preview.textContent = 'Mesin "' + b + '" akan dihapus dan seluruh referensinya dipindahkan ke "' + a + '".';
                }

                utama.addEventListener('change', perbarui);
                duplikat.addEventListener('change', perbarui);
            })();
        </script>
        @endpush
    @endif

    {{-- OVERHEAD TETAP --}}
    <x-card title="Biaya Tetap Bulanan (Overhead)"
        subtitle="Biaya tetap di luar listrik, mis. air PAM dan gaji staf. Dialokasikan ke HPP per jam mesin: tarif per jam = total biaya aktif ÷ jam mesin bulan sebelumnya. Tarif 0 bila belum ada jam mesin tercatat.">
        @if ($overhead->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-6 text-center">
                <p class="text-sm font-medium text-slate-600">Belum ada biaya tetap.</p>
                <p class="text-xs text-slate-400 mt-1">Tambahkan di bawah (mis. air PAM, gaji staf). Nominal diisi pemilik, tidak ada angka bawaan.</p>
            </div>
        @else
            <form method="POST" action="{{ route('tarif-listrik.overhead.simpan') }}" class="space-y-3">
                @csrf
                @foreach ($overhead as $o)
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/50 p-3 sm:flex-row sm:items-end">
                        <div class="flex-1 min-w-0">
                            <label for="overhead-nama-{{ $o->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nama biaya</label>
                            <x-form.input type="text" name="overhead[{{ $o->id }}][nama]" id="overhead-nama-{{ $o->id }}"
                                value="{{ old('overhead.' . $o->id . '.nama', $o->nama) }}" />
                            <div class="text-[11px] text-slate-400 mt-1 ml-1">Kategori: {{ $o->kategori ?: 'lain' }}</div>
                        </div>
                        <div class="w-full sm:w-44">
                            <label for="overhead-nominal-{{ $o->id }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nominal / bulan (Rp)</label>
                            <x-form.input type="text" name="overhead[{{ $o->id }}][nominal]" id="overhead-nominal-{{ $o->id }}"
                                value="{{ old('overhead.' . $o->id . '.nominal', angka_input((float) $o->nominal, 2)) }}"
                                class="format-ribuan" inputmode="numeric" autocomplete="off" placeholder="Rp per bulan" />
                        </div>
                        <div class="w-full sm:w-40">
                            <span class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Status HPP</span>
                            <input type="hidden" name="overhead[{{ $o->id }}][aktif]" value="0">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-600 h-10">
                                <input type="checkbox" name="overhead[{{ $o->id }}][aktif]" value="1" @checked((bool) $o->aktif)>
                                Dihitung ke HPP
                            </label>
                        </div>
                        <div class="shrink-0">
                            {{-- Tombol hapus memakai form simpan di atas (formaction), bukan <form> bersarang. --}}
                            <button type="submit"
                                formaction="{{ route('tarif-listrik.overhead.hapus') }}"
                                name="id" value="{{ $o->id }}"
                                formnovalidate
                                onclick="return confirm('Hapus baris biaya tetap ini?')"
                                class="h-10 w-10 rounded-lg text-rose-500 hover:bg-rose-50" title="Hapus baris ini">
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
                    <x-button type="submit" class="!px-6">Simpan Biaya Tetap</x-button>
                </div>
            </form>
            @if ($ringkasanBiaya['tarif_overhead_acuan'] <= 0)
                <p class="text-[11px] text-amber-600 mt-2">
                    Belum ada jam mesin tercatat pada {{ $ringkasanBiaya['periode_acuan'] }}. Isi jam printing/curring per unit di Master Produk dan pastikan ada transaksi bulan itu, atau biaya tetap tidak dibebankan.
                </p>
            @endif
        @endif

        <div class="mt-5 pt-5 border-t border-slate-200">
            <h3 class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">Tambah Biaya Tetap</h3>
            <form method="POST" action="{{ route('tarif-listrik.overhead.tambah') }}" class="space-y-3">
                @csrf
                <div class="flex flex-wrap gap-3">
                    <div class="grow basis-56 min-w-0">
                        <label for="overhead-tambah-nama" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nama biaya</label>
                        <x-form.input type="text" name="nama" id="overhead-tambah-nama" value="{{ old('nama') }}" placeholder="mis. Air PAM / Gaji Staf" />
                    </div>
                    <div class="w-32">
                        <label for="overhead-tambah-kategori" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Kategori</label>
                        <x-form.input type="text" name="kategori" id="overhead-tambah-kategori" value="{{ old('kategori', 'lain') }}" />
                    </div>
                    <div class="w-44">
                        <label for="overhead-tambah-nominal" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Nominal / bulan (Rp)</label>
                        <x-form.input type="text" name="nominal" id="overhead-tambah-nominal" value="{{ old('nominal') }}"
                            class="format-ribuan" inputmode="numeric" autocomplete="off" />
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <input type="hidden" name="aktif" value="0">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                        <input type="checkbox" name="aktif" value="1" checked>
                        Dihitung ke HPP
                    </label>
                    <x-button type="submit" class="!px-5"><i class="fas fa-plus mr-1"></i> Tambah Biaya Tetap</x-button>
                </div>
            </form>
        </div>
    </x-card>

    {{-- TARIF DEFAULT + PER DIVISI --}}
    <form method="POST" action="{{ route('tarif-listrik.update') }}" class="space-y-5">
        @csrf

        <x-card title="Tarif Listrik Default"
            subtitle="Dipakai mesin yang tarifnya masih kosong. Isi sesuai tarif per kWh yang benar-benar berlaku; 0 berarti belum diisi, bukan listrik gratis.">
            <div class="max-w-sm">
                <label for="tarif_default" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Tarif default (Rp per kWh)</label>
                <x-form.input type="text" name="tarif_default" id="tarif_default"
                    value="{{ old('tarif_default', $tarifTersimpan > 0 ? angka_input($tarifTersimpan, 2) : '') }}"
                    class="format-ribuan-desimal" inputmode="decimal" autocomplete="off"
                    placeholder="mis. 1.450" :disabled="! $siapSimpan" />
                <p class="text-[11px] text-slate-400 mt-1.5">
                    Order yang sudah tersimpan tidak dihitung ulang; tarif ini dipakai untuk order baru.
                </p>
            </div>
        </x-card>

        <x-card title="Tarif per Divisi (Mesin)"
            subtitle="Divisi di aplikasi ini = mesin. Daya printing/curring dan faktor beban diatur di Master Mesin; di sini hanya tarif Rp/kWh dan ringkasan biaya per jam.">
            @if ($baris->isEmpty())
                <x-empty-state title="Belum ada mesin" description="Tambahkan mesin di Master Mesin untuk mengatur tarif listrik per divisi." />
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($baris as $b)
                        <div class="py-4 flex flex-col gap-3 lg:flex-row lg:items-center">
                            <div class="flex-1 min-w-0">
                                <div class="text-sm font-semibold text-slate-800 break-words">{{ $b->nama_mesin }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-400">
                                    @if ($b->tipe_mesin !== '')
                                        <span>{{ $b->tipe_mesin }}</span>
                                    @endif
                                    @if ($b->tampil_divisi)
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-600">Divisi</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">Pendukung</span>
                                    @endif
                                    @if (! $b->punya_daya)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-600">Daya belum diisi</span>
                                    @endif
                                </div>
                            </div>

                            <div class="lg:w-56 text-xs text-slate-500 space-y-0.5">
                                @if ($b->adalah_dtf)
                                    <div>Printing: <span class="font-medium text-slate-700">{{ angka($b->printing_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->printing_faktor_beban_persen, 0) }}%</span></div>
                                    <div>Curring: <span class="font-medium text-slate-700">{{ angka($b->curring_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->curring_faktor_beban_persen, 0) }}%</span></div>
                                @else
                                    <div>{{ $b->printing_dari_daya_umum ? 'Daya mesin' : 'Printing' }}: <span class="font-medium text-slate-700">{{ angka($b->printing_daya_watt, 0) }} W</span>
                                        <span class="text-slate-400">&middot; {{ angka($b->printing_faktor_beban_persen, 0) }}%</span></div>
                                    <div class="text-[11px] text-slate-400">{{ angka($b->printing_kwh_per_jam, 4) }} kWh/jam &middot; tanpa curring (bukan DTF)</div>
                                @endif
                            </div>

                            <div class="lg:w-40 text-xs text-slate-500 space-y-0.5">
                                <div>Biaya listrik printing: <span class="font-medium text-slate-700">{{ rupiah($b->printing_rp_per_jam) }}</span><span class="text-slate-400">/jam</span></div>
                                @if ($b->adalah_dtf)
                                    <div>Curring: <span class="font-medium text-slate-700">{{ rupiah($b->curring_rp_per_jam) }}</span><span class="text-slate-400">/jam</span></div>
                                @endif
                            </div>

                            <div class="w-full lg:w-56 shrink-0">
                                <label for="tarif-{{ $b->id_mesin }}" class="block text-[11px] font-medium text-slate-500 uppercase tracking-widest mb-1.5">Tarif mesin (Rp/kWh)</label>
                                <x-form.input type="text" name="tarif[{{ $b->id_mesin }}]" id="tarif-{{ $b->id_mesin }}"
                                    value="{{ old('tarif.' . $b->id_mesin, angka_input($b->tarif_divisi, 2)) }}"
                                    class="format-ribuan-desimal" inputmode="decimal" autocomplete="off"
                                    placeholder="Ikut default" :disabled="! $siapSimpan" />
                                <p class="text-[11px] mt-1 {{ $b->tarif_dari_default ? 'text-slate-400' : 'text-emerald-600' }}">
                                    @if ($b->tarif_dari_default)
                                        Kosong/0 = ikut tarif default ({{ rupiah($b->tarif_efektif) }}/kWh)
                                    @else
                                        Tarif khusus mesin: {{ rupiah($b->tarif_efektif) }}/kWh
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="pt-5 mt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200">
                <a href="{{ url('/mesin') }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                    <i class="fas fa-cog mr-1"></i> Atur daya &amp; faktor beban di Master Mesin
                </a>
                <x-button type="submit" class="!px-10" :disabled="! $siapSimpan">Simpan Tarif</x-button>
            </div>
        </x-card>
    </form>

    @if ($produkBelumJam->isNotEmpty())
        <x-card title="Jam Printing per Unit Masih 0"
            subtitle="Walau daya dan tarif sudah diisi, HPP listrik tetap Rp 0 untuk produk ini sampai jam printing per unit diisi di Master Produk.">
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
