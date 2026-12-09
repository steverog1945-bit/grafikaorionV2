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

    <form method="POST" action="{{ route('tarif-listrik.update') }}" class="space-y-5">
        @csrf

        <x-card title="Tarif Default"
            subtitle="Dipakai untuk divisi yang tarifnya masih kosong atau 0. Isi sesuai tarif PLN yang benar-benar berlaku.">
            <div class="grid gap-5 md:grid-cols-2 md:items-start">
                <div class="max-w-sm">
                    <label for="tarif_default" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Tarif default (Rp/kWh)</label>
                    <x-form.input type="text" name="tarif_default" id="tarif_default"
                        value="{{ old('tarif_default', $tarifTersimpan > 0 ? angka_input($tarifTersimpan, 2) : '') }}"
                        class="format-ribuan-desimal" inputmode="decimal" autocomplete="off"
                        placeholder="{{ angka_input($tarifDefault, 2) }} (riset B-2/TR)" :disabled="! $siapSimpan" />
                    <p class="text-xs text-slate-400 mt-2 ml-1">
                        Kosong/0 = memakai tarif riset <b>{{ rupiah($tarifDefault) }}/kWh</b>. Order yang sudah
                        tersimpan tidak dihitung ulang; tarif ini dipakai untuk order baru.
                    </p>
                </div>

                <div class="rounded-2xl border border-amber-100 bg-amber-50/60 p-4">
                    <div class="text-[11px] font-semibold uppercase tracking-widest text-amber-700 mb-1">
                        <i class="fas fa-bolt mr-1"></i> Referensi Tarif PLN (riset 8 Des 2026)
                    </div>
                    <p class="text-[11px] text-amber-700/80 mb-3">{{ $sumberTarif }}</p>
                    <div class="space-y-2">
                        @foreach ($tarifRiset as $r)
                            <button type="button"
                                onclick="pakaiTarifRiset('{{ angka_input($r['tarif'], 2) }}')"
                                class="w-full flex items-center justify-between gap-3 rounded-xl bg-white px-3 py-2 text-left border border-amber-100 hover:border-amber-300 transition">
                                <span class="min-w-0">
                                    <span class="block text-[12px] font-medium text-slate-700">{{ $r['golongan'] }}</span>
                                    <span class="block text-[10px] text-slate-400">{{ $r['catatan'] }}</span>
                                </span>
                                <span class="text-[12px] font-semibold text-amber-600 whitespace-nowrap">
                                    Rp {{ angka($r['tarif'], 2) }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <p class="text-[10px] text-amber-700/70 mt-3">
                        Angka dari Permen ESDM 7/2024, bukan hasil pembacaan rekening PLN Anda. Verifikasi golongan
                        tarif sebelum menyimpan.
                    </p>
                </div>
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

@push('scripts')
<script>
    // Isi kolom tarif default dari referensi riset PLN. Tidak menyimpan
    // otomatis; operator tetap menekan "Simpan Tarif" setelah memeriksa.
    function pakaiTarifRiset(nilai) {
        const input = document.getElementById('tarif_default');
        if (!input) return;
        input.value = nilai;
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
</script>
@endpush
