@extends('layouts.app')

@section('content')
@include('partials.rupiah-format-script')
@include('partials.image-compress-script')
<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-6xl mx-auto">

    <x-page-header :title="$order->order_number" subtitle="Detail order jersey">
        <x-slot:actions>
            <div class="relative">
                <x-button type="button" variant="secondary" onclick="togglePrintMenuRingkasan(event)">
                    <i class="fas fa-print"></i> Cetak Ringkasan
                </x-button>
                <div id="print-menu-ringkasan" class="hidden absolute right-0 mt-2 w-52 bg-white border border-slate-100 shadow-xl rounded-xl z-50 overflow-hidden">
                    <a href="{{ route('jersey.orders.print', [$order->id, 'thermal']) }}" target="_blank" class="flex items-center gap-2 px-4 py-2.5 text-[10px] font-medium text-slate-600 hover:bg-slate-50 border-b border-slate-50">
                        <i class="fas fa-receipt text-slate-500"></i> THERMAL (58MM)
                    </a>
                    <a href="{{ route('jersey.orders.print', [$order->id, 'normal']) }}" target="_blank" class="flex items-center gap-2 px-4 py-2.5 text-[10px] font-medium text-slate-600 hover:bg-slate-50">
                        <i class="fas fa-file-invoice text-slate-500"></i> A4 / F4
                    </a>
                </div>
            </div>
            <x-button type="button" variant="success" onclick="openModal('tambah-susulan')">
                <i class="fas fa-plus"></i> Tambah Barang Susulan
            </x-button>
            @if($order->lines->count() > 1)
                <x-button href="{{ route('jersey.orders.spk-semua', $order->id) }}" variant="secondary" target="_blank">
                    <i class="fas fa-list-check"></i> Daftar SPK ({{ $order->lines->count() }})
                </x-button>
            @endif
            <x-button href="{{ route('jersey.orders.edit-lines', $order->id) }}" variant="secondary">
                <i class="fas fa-boxes-stacked"></i> Kelola Barang
            </x-button>
            <x-button href="{{ route('jersey.orders.index') }}" variant="outline">
                <i class="fas fa-arrow-left"></i> Kembali
            </x-button>
            <form id="delete-form-jersey-order" action="{{ route('jersey.orders.destroy', $order->id) }}" method="POST">
                @csrf @method('DELETE')
                <x-button type="button" variant="danger" onclick="confirmHapusOrderJersey()"><i class="far fa-trash-alt"></i> Hapus</x-button>
            </form>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="bg-emerald-50 text-emerald-600 p-4 rounded-2xl mb-6 font-medium">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
        <x-card class="md:col-span-2">
            <h3 class="text-sm font-medium text-slate-700 mb-4">Informasi Order</h3>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">Pelanggan</p><p class="font-medium">{{ mb_strtoupper((string) ($order->konsumen->nama_konsumen ?? $order->customer_name)) }}</p></div>
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">No. HP</p><p class="font-medium">{{ $order->customer_phone ?? '-' }}</p></div>
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">Tim</p><p class="font-medium">{{ $order->team_name ?? '-' }}</p></div>
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">Tanggal Order</p><p class="font-medium">{{ \Carbon\Carbon::parse($order->order_date)->format('d/m/Y') }}</p></div>
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">Deadline</p><p class="font-medium">{{ $order->deadline ? \Carbon\Carbon::parse($order->deadline)->format('d/m/Y') : '-' }}</p></div>
                <div><p class="text-[10px] text-slate-400 uppercase font-medium">Desainer</p><p class="font-medium">{{ $order->desainerNama ?? '-' }}@if($order->file_siap_cetak) <span class="text-[10px] text-emerald-600">(file siap cetak)</span>@endif</p></div>
            </div>
            @if($order->notes)
                <div class="mt-4 p-3 bg-slate-50 rounded-xl text-xs text-slate-500">{{ $order->notes }}</div>
            @endif
        </x-card>

        <x-card>
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-sm font-medium text-slate-700">Ringkasan Biaya</h3>
                <x-badge :status="$order->status_pembayaran" />
            </div>
            @bolehHarga
            <div class="space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-400">Subtotal Barang</span><span>Rp {{ number_format($order->lines->sum('subtotal'), 0, ',', '.') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Diskon per Tier (Rp/pcs)</span><span>- Rp {{ number_format($order->discount_per_tier, 0, ',', '.') }} /pcs</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Diskon</span><span>Rp {{ number_format($order->discount, 0, ',', '.') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Biaya Tambahan</span><span>Rp {{ number_format($order->additional_charge, 0, ',', '.') }}</span></div>
                @if((float) $order->biaya_desain > 0)
                <div class="flex justify-between"><span class="text-slate-400">Biaya Desain @if($order->desainerNama)<span class="text-[10px]">({{ $order->desainerNama }})</span>@endif</span><span>Rp {{ number_format($order->biaya_desain, 0, ',', '.') }}</span></div>
                @endif
                <div class="flex justify-between border-t border-slate-100 pt-2 font-medium text-base"><span>Total</span><span>Rp {{ number_format($order->total, 0, ',', '.') }}</span></div>
                <div class="flex justify-between text-emerald-600"><span class="text-slate-400">Sudah Dibayar</span><span class="font-medium">Rp {{ number_format($order->deposit, 0, ',', '.') }}</span></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 font-medium text-base text-rose-600"><span>Sisa Tagihan</span><span>Rp {{ number_format($order->sisa_tagihan, 0, ',', '.') }}</span></div>
            </div>
            @endbolehHarga
            @if($order->sisa_tagihan > 0)
                <x-button type="button" variant="success" class="w-full mt-4" onclick="openModal('tambah-pembayaran')">
                    <i class="fas fa-hand-holding-usd"></i> Catat Pembayaran
                </x-button>
            @endif
        </x-card>
    </div>

    <div class="space-y-6 mb-6">
        @foreach($order->lines as $line)
        <x-card>
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between mb-4 gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center overflow-hidden shrink-0">
                        @if($line->thumbnail)
                            @if(\App\Support\BerkasDesain::bisaDitampilkan($line->thumbnail))
                                <img loading="lazy" decoding="async" src="{{ asset('storage/' . $line->thumbnail) }}" class="w-full h-full object-cover">
                            @else
                                {{-- Berkas desain non-gambar (CDR, AI, EPS, PSD) tidak
                                     bisa ditampilkan peramban - pakai tile berkas
                                     default + lencana ekstensi supaya kotaknya
                                     tidak kosong & informasinya jelas. Tile-nya
                                     dirender komponen x-thumb-berkas (ikon dokumen +
                                     ekstensi), bukan banner gambar. --}}
                                <x-thumb-berkas :path="$line->thumbnail" size="w-full h-full" iconSize="text-xl" class="rounded-none border-0 bg-white" />
                            @endif
                        @else
                            <i class="fas fa-image text-slate-500"></i>
                        @endif
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-slate-700 flex items-center gap-2">
                            {{ $line->nama_barang }}
                            @if($line->is_susulan)
                                <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-600 text-[9px] font-medium uppercase tracking-widest">Susulan</span>
                            @endif
                        </h3>
                        <p class="text-[11px] text-slate-400">{{ $line->productType->name ?? '-' }} &middot; {{ $line->category->name ?? '-' }} &middot; {{ $line->bahan ?? '-' }} @if($line->sleeveType) &middot; {{ $line->sleeveType->name }} @endif @if($line->collarType) &middot; {{ $line->collarType->name }} @endif</p>
                        @bolehHarga
                        <p class="text-[11px] text-slate-400">
                            {{ angka($line->qty, 4) }} pcs &times; Rp {{ number_format($line->harga_satuan, 0, ',', '.') }}
                            @if($line->size_surcharge_total > 0)
                                + Rp {{ number_format($line->size_surcharge_total, 0, ',', '.') }} <span class="text-amber-500 font-medium">(tambahan ukuran)</span>
                            @endif
                            @if($line->sleeve_collar_surcharge_total > 0)
                                + Rp {{ number_format($line->sleeve_collar_surcharge_total, 0, ',', '.') }} <span class="text-amber-500 font-medium">(tambahan lengan/kerah)</span>
                            @endif
                            = <span class="font-medium text-slate-600">Rp {{ number_format($line->subtotal, 0, ',', '.') }}</span>
                        </p>
                        @endbolehHarga
                    </div>
                </div>
                <x-button href="{{ route('jersey.orders.lines.spk', [$order->id, $line->id]) }}" size="sm" variant="secondary" target="_blank">
                    <i class="fas fa-print"></i> SPK
                </x-button>
            </div>

            @if($line->keterangan)
                <div class="mb-4 p-3 bg-slate-50 rounded-xl text-xs text-slate-500">{{ $line->keterangan }}</div>
            @endif

            @if($line->items->isNotEmpty())
            <div class="mb-4 overflow-x-auto">
                @php
                    // Urutkan pemain sesuai sort_order master ukuran (S, M, L,
                    // XL, ... diikuti ukuran dewasa/anak sesuai master) - bukan
                    // urutan input - supaya mudah difilter/diperiksa per ukuran.
                    // Snapshot teks size dipakai sebagai fallback urutan AB bila
                    // relasi master tidak ada (data lama sebelum backfill).
                    $itemsSorted = $line->items->sortBy([
                        ['sort_size_order', 'asc'],
                        ['player_name', 'asc'],
                    ], SORT_NATURAL | SORT_FLAG_CASE)->values();
                @endphp
                <table class="w-full text-xs">
                    <thead><tr class="text-[10px] text-slate-400 uppercase"><th class="p-2 text-left">Nama</th><th class="p-2 text-left">No.</th><th class="p-2 text-left">Ukuran</th><th class="p-2 text-left">Gender</th><th class="p-2 text-left">Lengan</th><th class="p-2 text-left">Kerah</th></tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach($itemsSorted as $item)
                        <tr>
                            <td class="p-2 font-medium">{{ $item->player_name }}</td>
                            <td class="p-2">{{ $item->player_number ?? '-' }}</td>
                            <td class="p-2">{{ $item->size }}</td>
                            <td class="p-2">{{ $item->gender }}</td>
                            <td class="p-2">{{ $item->sleeve }}</td>
                            <td class="p-2">{{ $item->collar ?? '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            @if($line->sizeQuantities->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                @foreach($line->sizeQuantities as $sq)
                    <div class="px-3 py-1.5 bg-slate-50 rounded-lg text-[11px] font-medium text-slate-600">{{ $sq->size->name ?? '-' }}: {{ $sq->quantity }} pcs</div>
                @endforeach
            </div>
            @endif
        </x-card>
        @endforeach
    </div>

    <x-card class="mb-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-medium text-slate-700">Riwayat Pembayaran</h3>
            @if($order->sisa_tagihan > 0)
                <x-button type="button" size="sm" variant="success" onclick="openModal('tambah-pembayaran')">
                    <i class="fas fa-plus"></i> Tambah Pembayaran
                </x-button>
            @endif
        </div>
        @if($order->payments->isEmpty())
            <x-empty-state title="Belum ada pembayaran" description="Catat DP atau pelunasan lewat tombol Tambah Pembayaran / Catat Pembayaran." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead><tr class="text-[10px] text-slate-400 uppercase"><th class="p-2 text-left">Tanggal</th><th class="p-2 text-left">Metode</th><th class="p-2 text-right">Jumlah</th><th class="p-2 text-left">Keterangan</th><th class="p-2 text-center">Bukti</th><th class="p-2 text-center w-12">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach($order->payments->sortByDesc('tanggal_bayar') as $p)
                        <tr>
                            <td class="p-2 font-medium text-slate-600">{{ $p->tanggal_bayar->format('d/m/Y') }}</td>
                            <td class="p-2">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-50 text-slate-500 text-[10px] font-medium uppercase">{{ $p->metode_bayar }}</span>
                            </td>
                            @bolehHarga<td class="p-2 text-right font-medium text-emerald-600">Rp {{ number_format($p->jumlah, 0, ',', '.') }}</td>@endbolehHarga
                            <td class="p-2 text-slate-400">{{ $p->keterangan ?? '-' }}</td>
                            <td class="p-2 text-center">
                                @if($p->bukti_path)
                                    <a href="{{ asset('storage/' . $p->bukti_path) }}" target="_blank" class="text-indigo-500 hover:text-indigo-700"><i class="fas fa-image"></i></a>
                                @else
                                    <span class="text-slate-500">-</span>
                                @endif
                            </td>
                            <td class="p-2 text-center">
                                <form id="delete-payment-form-{{ $p->id }}" action="{{ route('jersey.keuangan.bayar.destroy', $p->id) }}" method="POST" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="button" onclick="confirmHapusPembayaran({{ $p->id }})" class="text-slate-500 hover:text-rose-500" title="Hapus"><i class="far fa-trash-alt"></i></button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-card>
        <h3 class="text-sm font-medium text-slate-700 mb-4">Perbarui Data Order</h3>
        <form action="{{ route('jersey.orders.update', $order->id) }}" method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @csrf @method('PUT') @versi($order)
            <x-form.group label="Status Order">
                <x-form.select name="status">
                    @foreach(['baru' => 'Baru', 'proses' => 'Proses', 'selesai' => 'Selesai', 'diambil' => 'Diambil'] as $val => $label)
                        <option value="{{ $val }}" @selected($order->status === $val)>{{ $label }}</option>
                    @endforeach
                </x-form.select>
            </x-form.group>
            <x-form.group label="Deadline">
                <x-form.input type="date" name="deadline" value="{{ $order->deadline?->format('Y-m-d') }}" />
            </x-form.group>
            <x-form.group label="Nama Tim (opsional)">
                <x-form.input type="text" name="team_name" value="{{ $order->team_name }}" />
            </x-form.group>
            <x-form.group label="Desainer (Operator Desain)">
                @if($desainerTerkunci)
                    <input type="hidden" name="id_desainer" id="input_desainer_edit" value="{{ $desainerTerkunci }}">
                    <div class="w-full bg-slate-100 border border-slate-200 rounded-xl py-3 px-4 text-sm font-medium text-slate-700 flex items-center gap-2.5">
                        <i class="fas fa-user-check text-slate-400 text-xs shrink-0"></i>
                        <span class="truncate">{{ $desainerTerkunciNama }}</span>
                        <span class="ml-auto text-[11px] font-normal text-slate-400 shrink-0">otomatis (Anda)</span>
                    </div>
                @else
                    <select name="id_desainer" id="input_desainer_edit" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                        <option value="">-- Tanpa Desainer --</option>
                        @foreach($desainerList as $ds)
                            <option value="{{ $ds->id_user }}" @selected((int) $order->id_desainer === (int) $ds->id_user)>{{ $ds->nama }}</option>
                        @endforeach
                    </select>
                @endif
            </x-form.group>
            <x-form.group label="Status Desain">
                <input type="hidden" name="file_siap_cetak" id="file_siap_cetak_edit" value="{{ $order->file_siap_cetak ? '1' : '0' }}">
                <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
                    <button type="button" id="btn_desain_perlu_edit" onclick="setSiapCetakEdit(0)" class="py-2.5 rounded-lg text-xs font-medium uppercase tracking-widest transition-all">Perlu desain</button>
                    <button type="button" id="btn_desain_siap_edit" onclick="setSiapCetakEdit(1)" class="py-2.5 rounded-lg text-xs font-medium uppercase tracking-widest transition-all">Siap cetak</button>
                </div>
            </x-form.group>
            <script>
                function setSiapCetakEdit(val) {
                    const input = document.getElementById('file_siap_cetak_edit');
                    if (input) input.value = val ? '1' : '0';
                    const perlu = document.getElementById('btn_desain_perlu_edit');
                    const siap = document.getElementById('btn_desain_siap_edit');
                    if (perlu) perlu.className = 'py-2.5 rounded-lg text-xs font-medium uppercase tracking-widest transition-all ' + (val ? 'text-slate-500' : 'bg-white text-indigo-600 shadow-sm');
                    if (siap) siap.className = 'py-2.5 rounded-lg text-xs font-medium uppercase tracking-widest transition-all ' + (val ? 'bg-white text-emerald-600 shadow-sm' : 'text-slate-500');
                    updateBiayaDesainEdit();
                }
                // Guard tampilan biaya desain (server tetap memvalidasi).
                function updateBiayaDesainEdit() {
                    const status = document.getElementById('file_siap_cetak_edit');
                    const ds = document.getElementById('input_desainer_edit');
                    const wrap = document.getElementById('wrapper-biaya-desain-edit');
                    const input = document.getElementById('input_biaya_desain_edit');
                    const boleh = !!status && status.value === '0' && !!ds && ds.value !== '';
                    if (wrap) wrap.style.display = boleh ? '' : 'none';
                    if (input) {
                        // JANGAN disabled (tidak terkirim oleh browser):
                        // kirim 0 secara eksplisit agar biaya lama terhapus
                        // secara sadar, bukan bertahan diam-diam.
                        if (!boleh) input.value = '0';
                    }
                }
                document.addEventListener('DOMContentLoaded', function () {
                    setSiapCetakEdit({{ $order->file_siap_cetak ? '1' : '0' }});
                    const ds = document.getElementById('input_desainer_edit');
                    if (ds) ds.addEventListener('change', updateBiayaDesainEdit);
                });
            </script>
            @bolehHarga
            {{-- Tampilan saja. Untuk mengubah diskon per tier, gunakan Kelola Barang -
                 harga satuan per baris dihitung ulang dari nol di sana
                 (updateLines), sedangkan total biasa tidak ikut menyentuh baris. --}}
            <div class="md:col-span-3 flex justify-between rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-xs text-slate-500">
                <span>Diskon per Tier (Rp/pcs)</span>
                <span class="font-medium text-slate-700">- {{ number_format($order->discount_per_tier, 0, ',', '.') }} /pcs</span>
            </div>
            <x-form.group label="Diskon (Rp)">
                <input type="text" inputmode="numeric" name="discount" value="{{ number_format($order->discount, 0, ',', '.') }}" class="format-ribuan w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
            </x-form.group>
            <x-form.group label="Biaya Tambahan (Rp)">
                <input type="text" inputmode="numeric" name="additional_charge" value="{{ number_format($order->additional_charge, 0, ',', '.') }}" class="format-ribuan w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
            </x-form.group>
            @endbolehHarga
            {{-- Biaya desain terpisah dengan izin khususnya (@bolehDesain);
                 hanya aktif saat Perlu desain + desainer terpilih.
                 Penjaga server: JerseyOrderController::validasiBiayaDesain(). --}}
            @bolehDesain
            @php $bolehBiayaAwal = ! $order->file_siap_cetak && ! empty($order->id_desainer); @endphp
            <div id="wrapper-biaya-desain-edit" class="md:col-span-1" style="display: {{ $bolehBiayaAwal ? '' : 'none' }}">
                <x-form.group label="Biaya Desain (Rp)">
                    <input type="text" inputmode="numeric" name="biaya_desain" id="input_biaya_desain_edit" value="{{ number_format($order->biaya_desain, 0, ',', '.') }}" class="format-ribuan w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                    <p class="text-[11px] text-slate-400 mt-1">Hanya untuk order berstatus Perlu desain dan sudah ada desainer yang dipilih.</p>
                </x-form.group>
            </div>
            @endbolehDesain
            <div class="md:col-span-3">
                <x-form.group label="Catatan">
                    <textarea name="notes" rows="2" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">{{ $order->notes }}</textarea>
                </x-form.group>
            </div>
            <div class="md:col-span-3 flex justify-end">
                <x-button type="submit">Simpan Perubahan</x-button>
            </div>
        </form>
    </x-card>

    @if($sublimeSiap ?? false)
    <x-card class="mt-6" title="Pemakaian Sublime Paper & Tinta Sublime"
            subtitle="Catat pemakaian aktual produksi. Stok dipotong sekali saat status order diproses/selesai.">
        @if($sublimeMonitoring && ($sublimeMonitoring['tersedia'] ?? false))
            {{-- Sumber angka: event "completed" mesin Sublime di Monitoring
                 Cetak. Nilai di sini USULAN - operator konfirmasi lewat form
                 di bawah supaya stok tidak terpotong dua kali untuk order lain
                 yang dicetak pada periode yang sama. --}}
            <div id="sublime-monitoring" class="mb-5 rounded-2xl border border-indigo-100 bg-indigo-50/50 p-4"
                 data-url="{{ request()->getBaseUrl() }}/jersey/{{ $order->id }}/sublime-monitoring }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs font-medium text-slate-700">
                        <i class="fas fa-satellite-dish text-indigo-500 mr-1"></i>
                        Monitoring Cetak &mdash; <span data-sm="mesin">{{ $sublimeMonitoring['mesin']['nama'] ?? '-' }}</span>
                    </p>
                    <span class="text-[10px] font-medium text-indigo-600 uppercase tracking-widest" data-sm="label">
                        {{ ($sublimeMonitoring['job'] ?? 0) > 0 ? (($sublimeMonitoring['cocok_nama'] ?? false) ? 'Job atas nama order ini' : 'Seluruh mesin (nama tidak cocok)') : 'Belum ada cetak' }}
                    </span>
                </div>
                <div class="grid grid-cols-3 gap-3 mt-3 text-center">
                    <div class="rounded-xl bg-white/70 px-2 py-2">
                        <p class="text-[10px] uppercase tracking-widest text-slate-400">Job Selesai</p>
                        <p class="text-sm font-medium text-slate-800" data-sm="job">{{ $sublimeMonitoring['job'] }}</p>
                    </div>
                    <div class="rounded-xl bg-white/70 px-2 py-2">
                        <p class="text-[10px] uppercase tracking-widest text-slate-400">Luas Tercetak</p>
                        <p class="text-sm font-medium text-slate-800" data-sm="luas">{{ number_format((float) $sublimeMonitoring['luas_m2'], 2, ',', '.') }} m&sup2;</p>
                    </div>
                    <div class="rounded-xl bg-white/70 px-2 py-2">
                        <p class="text-[10px] uppercase tracking-widest text-slate-400">Tanpa Ukuran</p>
                        <p class="text-sm font-medium text-slate-800" data-sm="tanpa">{{ $sublimeMonitoring['tanpa_dimensi'] }}</p>
                    </div>
                </div>
                <div class="mt-3 space-y-1 text-[11px] text-slate-600" data-sm="rincian">
                    @foreach(($sublimeMonitoring['kertas'] ?? []) as $k)
                        <p><strong>{{ $k['nama_bahan'] }}</strong>: {{ number_format((float) $k['qty'], 4, ',', '.') }} {{ $k['satuan_stok'] }} ({{ number_format((float) $sublimeMonitoring['luas_m2'], 2, ',', '.') }} m&sup2; &divide; {{ number_format((float) $k['konversi'], 0, ',', '.') }}) <span class="text-slate-400">(setara roll bila semua luas pada bahan ini)</span></p>
                    @endforeach
                    @foreach(($sublimeMonitoring['tinta'] ?? []) as $t)
                        <p><strong>{{ $t['nama_bahan'] }}</strong>: {{ number_format((float) $t['qty'], 4, ',', '.') }} {{ $t['satuan_stok'] }} (&asymp; {{ number_format((float) $t['ml'], 2, ',', '.') }} ml)</p>
                    @endforeach
                    @if((float) ($sublimeMonitoring['luas_m2'] ?? 0) > 0 && empty($sublimeMonitoring['tinta']) && empty($sublimeMonitoring['kertas']))
                        <p class="text-slate-400">Luas terbaca, tetapi master bahan/tinta mesin ini belum terikat — konsumsi belum bisa dihitung.</p>
                    @endif
                    @foreach(array_slice($sublimeMonitoring['dokumen'] ?? [], 0, 5) as $dok)
                        <p class="text-slate-400">Berkas: {{ $dok['doc_name'] }} ({{ number_format((float) $dok['luas_m2'], 2, ',', '.') }} m&sup2;)</p>
                    @endforeach
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" id="btn-isi-monitoring-sublime" onclick="isiDariMonitoringSublime()" {{ ($sublimeMonitoring['cocok_nama'] ?? false) ? '' : 'disabled' }} title="{{ ($sublimeMonitoring['cocok_nama'] ?? false) ? '' : 'Nonaktif: tidak ada job atas nama order ini di Monitoring Cetak' }}" class="px-3 py-2 rounded-lg bg-indigo-600 text-white text-[11px] font-medium disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="fas fa-download mr-1"></i> Isi dari Monitoring
                    </button>
                    <button type="button" onclick="segarkanMonitoringSublime()" class="px-3 py-2 rounded-lg bg-white border border-slate-200 text-slate-600 text-[11px] font-medium">
                        <i class="fas fa-rotate mr-1"></i> Segarkan
                    </button>
                    <span class="text-[10px] text-slate-500" data-sm="banding">
                        @if(!($sublimeMonitoring['cocok_nama'] ?? false) && ($sublimeMonitoring['semua']['job'] ?? 0) > 0)
                            Nama konsumen/tim tidak ditemukan di nama berkas cetak. Total seluruh mesin periode ini: {{ number_format((float) $sublimeMonitoring['semua']['luas_m2'], 2, ',', '.') }} m&sup2; / {{ $sublimeMonitoring['semua']['job'] }} job &mdash; hanya pembanding, tombol isi nonaktif.
                        @elseif(($sublimeMonitoring['job'] ?? 0) === 0)
                            Belum ada job selesai sejak order diproses.
                            @if(($sublimeMonitoring['pembanding_7hari']['job'] ?? 0) > 0)
                                Mesin 7 hari terakhir: {{ number_format((float) $sublimeMonitoring['pembanding_7hari']['luas_m2'], 2, ',', '.') }} m&sup2; / {{ $sublimeMonitoring['pembanding_7hari']['job'] }} job &mdash; panel ini menyegarkan sendiri tiap 15 detik.
                            @else
                                Belum ada aktivitas mesin yang terekam pekan ini.
                            @endif
                        @elseif(($sublimeMonitoring['cocok_nama'] ?? false) && ($sublimeMonitoring['semua']['job'] ?? 0) > 0)
                            Seluruh mesin periode ini: {{ number_format((float) $sublimeMonitoring['semua']['luas_m2'], 2, ',', '.') }} m&sup2; / {{ $sublimeMonitoring['semua']['job'] }} job
                        @else
                            Nama konsumen/tim tidak ditemukan di nama berkas cetak &mdash; angka mesin hanya pembanding, isi manual bila perlu.
                        @endif
                    </span>
                </div>
            </div>
            <script type="application/json" id="sublime-monitoring-data">@json($sublimeMonitoring)</script>
            <script type="application/json" id="sublime-bahan-data">@json($bahanSublime->map(fn ($b) => ['id_bahan' => (int) $b->id_bahan, 'satuan' => (string) $b->satuan_stok])->values())</script>
        @endif
        @if($sublimeUsage->isNotEmpty())
            <div class="overflow-x-auto mb-5">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-left text-slate-400 border-b border-slate-100">
                            <th class="py-2 pr-3 font-medium">Bahan</th>
                            <th class="py-2 pr-3 font-medium">Input</th>
                            <th class="py-2 pr-3 font-medium text-right">Qty</th>
                            <th class="py-2 pr-3 font-medium text-right">Estimasi</th>
                            <th class="py-2 pr-3 font-medium">Sumber</th>
                            <th class="py-2 pr-3 font-medium">Catatan</th>
                            <th class="py-2 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sublimeUsage as $u)
                            <tr class="border-b border-slate-50 text-slate-600">
                                <td class="py-2 pr-3 font-medium text-slate-700">{{ $u->nama_bahan ?: ('Bahan #' . $u->id_bahan) }}</td>
                                <td class="py-2 pr-3">
                                    @if(($u->panjang_m ?? null) !== null && ($u->lebar_m ?? null) !== null)
                                        {{ number_format((float) $u->panjang_m, 2, ',', '.') }} &times; {{ number_format((float) $u->lebar_m, 2, ',', '.') }} m
                                    @elseif(($u->luas_m2 ?? null) !== null)
                                        {{ number_format((float) $u->luas_m2, 2, ',', '.') }} m&sup2;
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="py-2 pr-3 text-right">{{ number_format((float) $u->qty, 4, ',', '.') }} {{ $u->satuan_stok }}
                                    @if($u->satuan_stok === 'roll' && (float) $u->nilai_konversi > 0)
                                        <span class="text-slate-400">(&asymp; {{ number_format((float) $u->qty * (float) $u->nilai_konversi, 2, ',', '.') }} m&sup2;)</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-3 text-right">
                                    @if($u->qty_estimasi !== null)
                                        {{ number_format((float) $u->qty_estimasi, 4, ',', '.') }} {{ $u->satuan_stok }}
                                        @if($u->satuan_stok === 'roll' && (float) $u->nilai_konversi > 0)
                                            <span class="text-slate-400">(&asymp; {{ number_format((float) $u->qty_estimasi * (float) $u->nilai_konversi, 2, ',', '.') }} m&sup2;)</span>
                                        @endif
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="py-2 pr-3">{{ $u->sumber ?: '-' }}</td>
                                <td class="py-2 pr-3">{{ $u->catatan ?: '-' }}</td>
                                <td class="py-2"><a href="#edit-sublime-{{ $u->id }}" class="text-indigo-600 underline font-medium">Edit</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Koreksi salah input. Bahan dikunci; qty stok dihitung ulang
                 dari dimensi/luas dan selisihnya langsung menyesuaikan stok
                 bila order sudah diproses. Hanya field yang benar-benar
                 menjadi sumber angka yang diisi: kalau luas ikut terisi
                 padahal operator mengubah qty, server akan memakai luas dan
                 koreksi qty diabaikan diam-diam. --}}
            @foreach($sublimeUsage as $u)
                @php
                    $isRoll = strtolower(trim((string) $u->satuan_stok)) === 'roll';
                    $punyaDimensi = ($u->panjang_m ?? null) !== null && ($u->lebar_m ?? null) !== null;
                    $punyaLuas = ($u->luas_m2 ?? null) !== null;
                @endphp
                <details id="edit-sublime-{{ $u->id }}" class="mb-3 rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3">
                    <summary class="cursor-pointer text-xs font-medium text-slate-600">Edit pemakaian: {{ $u->nama_bahan ?: ('Bahan #' . $u->id_bahan) }}</summary>
                    <form action="{{ route('jersey.orders.sublime-usage.update', [$order->id, $u->id]) }}" method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-3 mt-3">
                        @csrf
                        @method('PUT')
                        @if($isRoll)
                            <x-form.group label="Panjang (m)">
                                <input type="number" name="panjang_m" min="0" step="0.001" value="{{ $punyaDimensi ? $u->panjang_m : '' }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                            <x-form.group label="Lebar (m)">
                                <input type="number" name="lebar_m" min="0" step="0.001" value="{{ $punyaDimensi ? $u->lebar_m : '' }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                            <x-form.group label="Atau luas (m²)">
                                <input type="number" name="luas_m2" min="0" step="0.0001" value="{{ (! $punyaDimensi && $punyaLuas) ? $u->luas_m2 : '' }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                            <x-form.group label="Estimasi luas (m²)">
                                <input type="number" name="luas_estimasi_m2" min="0" step="0.0001" value="{{ $u->luas_estimasi_m2 ?? '' }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                        @else
                            <x-form.group label="Qty ({{ $u->satuan_stok }})">
                                <input type="number" name="qty" min="0" step="0.0001" value="{{ $u->qty }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                            <x-form.group label="Estimasi ({{ $u->satuan_stok }})">
                                <input type="number" name="qty_estimasi" min="0" step="0.0001" value="{{ $u->qty_estimasi ?? '' }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                            </x-form.group>
                        @endif
                        <x-form.group label="Catatan">
                            <input type="text" name="catatan" maxlength="500" value="{{ $u->catatan }}" class="w-full bg-white border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                        </x-form.group>
                        <div class="flex items-end">
                            <x-button type="submit" class="w-full">Simpan Koreksi</x-button>
                        </div>
                        <p class="md:col-span-4 text-[11px] text-slate-400">
                            @if($isRoll)
                                Isi panjang &times; lebar, atau luas m&sup2; saja. Qty dihitung otomatis:
                                {{ number_format((float) $u->qty, 4, ',', '.') }} {{ $u->satuan_stok }} &divide; konversi
                                {{ number_format((float) $u->nilai_konversi, 0, ',', '.') }} m&sup2;/roll.
                            @else
                                Isi qty dalam {{ $u->satuan_stok }}. Bahan ini tidak memakai dimensi.
                            @endif
                        </p>
                    </form>
                </details>
            @endforeach
        @else
            <p class="text-xs text-slate-400 mb-5">Belum ada pemakaian sublime dicatat untuk order ini.</p>
        @endif

        @if($bahanSublime->isEmpty())
            <p class="text-xs text-amber-600">Belum ada bahan aktif berkode/nama SUBLIME di Master Bahan.</p>
        @else
            <p class="text-xs text-slate-500 mb-3">
                <strong>SUBLIME PAPER</strong> (roll): isi <strong>panjang &times; lebar</strong> atau <strong>luas m&sup2;</strong>
                &mdash; sistem menghitung roll otomatis (1 roll = 160 m&sup2;). <strong>TINTA SUBLIME</strong> (liter): isi
                <strong>Qty</strong> dalam liter. Cocokkan pemakaian dengan <strong>Monitoring Cetak ESPON F7270</strong>.
            </p>
            <form action="{{ route('jersey.orders.sublime-usage', $order->id) }}" method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                @csrf
                <input type="hidden" name="sumber" id="input_sublime_sumber" value="produksi">
                <x-form.group label="Bahan">
                    <select name="id_bahan" id="id_sublime_bahan" required class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                        <option value="">Pilih bahan sublime...</option>
                        @foreach($bahanSublime as $b)
                            <option value="{{ $b->id_bahan }}">{{ $b->nama_bahan }} ({{ $b->satuan_stok }}@if($b->satuan_stok === 'roll' && (float) $b->nilai_konversi > 0), 1 roll = {{ number_format((float) $b->nilai_konversi, 0, ',', '.') }} m&sup2;@endif, stok {{ number_format((float) $b->stok, 2, ',', '.') }})</option>
                        @endforeach
                    </select>
                </x-form.group>
                <x-form.group label="Panjang (m)">
                    <input type="number" name="panjang_m" id="input_sublime_panjang" min="0" step="0.001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <x-form.group label="Lebar (m)">
                    <input type="number" name="lebar_m" id="input_sublime_lebar" min="0" step="0.001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <x-form.group label="Luas (m²)">
                    <input type="number" name="luas_m2" id="input_sublime_luas" min="0" step="0.0001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <x-form.group label="Qty stok (roll/liter)">
                    <input type="number" name="qty" id="input_sublime_qty" min="0" step="0.0001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <x-form.group label="Estimasi luas (m²)">
                    <input type="number" name="luas_estimasi_m2" min="0" step="0.0001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <x-form.group label="Estimasi qty stok (opsional)">
                    <input type="number" name="qty_estimasi" min="0" step="0.0001" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                </x-form.group>
                <div class="flex items-end">
                    <x-button type="submit" class="w-full">Catat Pemakaian</x-button>
                </div>
                <div class="md:col-span-4">
                    <x-form.group label="Catatan (opsional)">
                        <input type="text" name="catatan" id="input_sublime_catatan" maxlength="500" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
                    </x-form.group>
                </div>
            </form>
        @endif

        @if($sublimeMonitoring && ($sublimeMonitoring['tersedia'] ?? false))
            <script>
                // Panel "Pemakaian Sublime" mengambil data Monitoring Cetak
                // mesin Sublime: job selesai + luas dari nama berkas + tinta
                // dari pemakaian_tinta. Angka hanya usulan; tombol "Isi dari
                // Monitoring" menyalin ke form setelah operator setuju.
                window.__sublimeMonitoring = JSON.parse(document.getElementById('sublime-monitoring-data').textContent);
                window.__sublimeBahan = JSON.parse(document.getElementById('sublime-bahan-data').textContent);

                function angkaM2(n) {
                    return (Number(n) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' m²';
                }

                function renderSublimeMonitoring(d) {
                    window.__sublimeMonitoring = d;
                    const el = document.getElementById('sublime-monitoring');
                    if (!el) return;
                    const set = (k, v) => { const n = el.querySelector('[data-sm="' + k + '"]'); if (n) n.textContent = v; };
                    set('mesin', (d.mesin && d.mesin.nama) ? d.mesin.nama : '-');
                    set('job', d.job);
                    set('luas', angkaM2(d.luas_m2));
                    set('tanpa', d.tanpa_dimensi);
                    set('label', (Number(d.job) || 0) > 0
                        ? (d.cocok_nama ? 'Job atas nama order ini' : 'Seluruh mesin (nama tidak cocok)')
                        : 'Belum ada cetak');

                    const rincian = el.querySelector('[data-sm="rincian"]');
                    if (rincian) {
                        // Dibangun murni via textContent/createElement: nama
                        // bahan/satuan/doc_name dari master & agent tidak
                        // pernah masuk innerHTML (stored-XSS via nama master).
                        rincian.innerHTML = '';
                        const baris = function (teks, cls) {
                            const p = document.createElement('p');
                            if (cls) p.className = cls;
                            p.textContent = teks;
                            rincian.appendChild(p);
                        };
                        (d.kertas || []).forEach(function (k) {
                            baris(k.nama_bahan + ': ' + (Number(k.qty) || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ' ' + k.satuan_stok + ' (' + angkaM2(d.luas_m2) + ' ÷ ' + (Number(k.konversi) || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ') (setara roll bila semua luas pada bahan ini)');
                        });
                        (d.tinta || []).forEach(function (t) {
                            baris(t.nama_bahan + ': ' + (Number(t.qty) || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ' ' + t.satuan_stok + ' (≈ ' + (Number(t.ml) || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' ml)');
                        });
                        if ((Number(d.luas_m2) || 0) > 0 && !(d.tinta || []).length && !(d.kertas || []).length) {
                            baris('Luas terbaca, tetapi master bahan/tinta mesin ini belum terikat — konsumsi belum bisa dihitung.', 'text-slate-400');
                        }
                        (d.dokumen || []).slice(0, 5).forEach(function (dok) {
                            baris('Berkas: ' + dok.doc_name + ' (' + angkaM2(dok.luas_m2) + ')', 'text-slate-400');
                        });
                    }

                    const btnIsi = el.querySelector('#btn-isi-monitoring-sublime');
                    if (btnIsi) btnIsi.disabled = !d.cocok_nama;

                    const banding = el.querySelector('[data-sm="banding"]');
                    if (banding) {
                        const pembanding = d.pembanding_7hari || null;
                        if (!d.cocok_nama && d.semua && d.semua.job > 0) {
                            banding.textContent = 'Nama konsumen/tim tidak ditemukan di nama berkas cetak. Total seluruh mesin periode ini: ' + angkaM2(d.semua.luas_m2) + ' / ' + d.semua.job + ' job — hanya pembanding, tombol isi nonaktif.';
                        } else if ((Number(d.job) || 0) === 0) {
                            banding.textContent = 'Belum ada job selesai sejak order diproses.'
                                + (pembanding && pembanding.job > 0
                                    ? ' Mesin 7 hari terakhir: ' + angkaM2(pembanding.luas_m2) + ' / ' + pembanding.job + ' job — panel ini menyegarkan sendiri tiap 15 detik.'
                                    : ' Belum ada aktivitas mesin yang terekam pekan ini.');
                        } else {
                            banding.textContent = (d.cocok_nama && d.semua && d.semua.job > 0)
                                ? 'Seluruh mesin periode ini: ' + angkaM2(d.semua.luas_m2) + ' / ' + d.semua.job + ' job'
                                : 'Nama konsumen/tim tidak ditemukan di nama berkas cetak — angka mesin hanya pembanding, isi manual bila perlu.';
                        }
                    }
                }

                async function segarkanMonitoringSublime() {
                    const el = document.getElementById('sublime-monitoring');
                    if (!el) return;
                    try {
                        const res = await fetch(el.dataset.url, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        renderSublimeMonitoring(await res.json());
                    } catch (e) { /* abaikan: data lama tetap tampil */ }
                }

                function isiDariMonitoringSublime() {
                    const d = window.__sublimeMonitoring;
                    const sel = document.getElementById('id_sublime_bahan');
                    if (!d || !sel || !sel.value) {
                        Swal.fire('Pilih bahan dulu', 'Pilih SUBLIME PAPER / TINTA SUBLIME pada form di bawah, lalu tekan Isi dari Monitoring.', 'info');
                        return;
                    }
                    // Total mesin TIDAK PERNAH menjadi isian form: tanpa job
                    // atas nama order ini, tombol sengaja nonaktif dan jalan
                    // pintas lewat JS pun ditolak di sini.
                    if (!d.cocok_nama) {
                        Swal.fire('Tidak ada job atas nama order ini', 'Monitoring Cetak tidak menemukan job dengan nama konsumen/tim/nomor order ini. Isi pemakaian manual sesuai produksi aktual.', 'warning');
                        return;
                    }
                    const idBahan = parseInt(sel.value, 10);
                    const bahan = (window.__sublimeBahan || []).find(function (b) { return b.id_bahan === idBahan; });
                    const kertas = (d.kertas || []).find(function (k) { return k.id_bahan === idBahan; });
                    const tinta = (d.tinta || []).find(function (t) { return t.id_bahan === idBahan; });

                    if (!kertas && !tinta) {
                        Swal.fire('Bukan bahan Sublime', 'Data monitoring hanya menghitung SUBLIME PAPER dan tinta mesin Sublime.', 'info');
                        return;
                    }

                    const luas = Number(d.luas_m2) || 0;
                    if (luas <= 0) {
                        Swal.fire('Belum ada ukuran terbaca', 'Tidak ada job selesai dengan ukuran di nama berkas untuk order ini. Isi manual, atau rapikan nama berkas cetak (mis. "Tim A 150 x 90").', 'warning');
                        return;
                    }

                    const nilai = kertas ? (Number(kertas.qty) || 0) : (Number(tinta.qty) || 0);
                    const label = (bahan && bahan.satuan) === 'roll'
                        ? angkaM2(luas) + ' → ' + nilai.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ' roll'
                        : '≈ ' + nilai.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ' liter dari ' + angkaM2(luas);

                    const isi = function () {
                        // Panjang/lebar WAJIB dikosongkan: server menghitung
                        // luas dari panjang x lebar LEBIH DULU bila keduanya
                        // terisi, sehingga nilai lama akan menimpa luas
                        // monitoring yang baru saja disetujui operator.
                        const inputPanjang = document.getElementById('input_sublime_panjang');
                        const inputLebar = document.getElementById('input_sublime_lebar');
                        if (inputPanjang) inputPanjang.value = '';
                        if (inputLebar) inputLebar.value = '';
                        if (kertas) {
                            const inputLuas = document.getElementById('input_sublime_luas');
                            if (inputLuas) inputLuas.value = luas.toFixed(4);
                            const qty = document.getElementById('input_sublime_qty');
                            if (qty) qty.value = '';
                        } else {
                            const qty = document.getElementById('input_sublime_qty');
                            if (qty) qty.value = nilai.toFixed(4);
                            const inputLuas = document.getElementById('input_sublime_luas');
                            if (inputLuas) inputLuas.value = '';
                        }
                        const sumber = document.getElementById('input_sublime_sumber');
                        if (sumber) sumber.value = 'monitoring-cetak';
                        const catatan = document.getElementById('input_sublime_catatan');
                        if (catatan) {
                            catatan.value = 'Monitoring Cetak ' + ((d.mesin && d.mesin.nama) || '') + ': ' + d.job + ' job, ' + angkaM2(luas);
                        }
                    };

                    // Nilai dari master/agent di-escape sebelum masuk HTML
                    // dialog (nama bahan/mesin tidak pernah jadi markup).
                    const escHtml = function (s) {
                        return String(s ?? '').replace(/[&<>"']/g, function (c) {
                            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                        });
                    };

                    Swal.fire({
                        title: 'Isi dari Monitoring Cetak?',
                        html: '<div style="font-size:12.5px;text-align:left">' +
                            '<p>Bahan: <b>' + escHtml(bahan ? sel.options[sel.selectedIndex].text.split(' (')[0] : '-') + '</b></p>' +
                            '<p>Perkiraan pemakaian: <b>' + escHtml(label) + '</b></p>' +
                            '<p style="color:#64748b">Sumber: Monitoring Cetak ' + escHtml((d.mesin && d.mesin.nama) || '') + ', ' + d.job + ' job selesai atas nama order ini. Pastikan job tersebut memang untuk order ini.</p>' +
                            '</div>',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, isi form',
                        cancelButtonText: 'Batal',
                    }).then(function (r) { if (r.isConfirmed) isi(); });
                }

                // Real-time: segarkan tiap 15 detik selama tab terlihat.
                document.addEventListener('DOMContentLoaded', function () {
                    setInterval(function () {
                        if (document.visibilityState === 'visible') segarkanMonitoringSublime();
                    }, 15000);
                });
            </script>
        @endif
    </x-card>
    @endif

    <x-modal id="tambah-susulan" title="Tambah Barang Susulan" maxWidth="4xl">
    <x-hint tip="Barang lama pada order ini tidak akan berubah/terhapus - cocok untuk kasus qty/jenis barang bertambah setelah order awal berjalan (mis. panitia bertambah, butuh jersey tambahan)." icon="box-open" />
        <form id="form-tambah-susulan" action="{{ route('jersey.orders.lines.susulan', $order->id) }}" method="POST">
            @csrf
            {{-- id_konsumen dibawa supaya preview-harga bisa menemukan golongan
                 konsumen (tier Retail/Member) - tanpa ini, selalu jatuh ke tier
                 id_golongan NULL yang tidak ada di master, sehingga jersey
                 dihitung Rp 0 di modal ini. --}}
            <input type="hidden" name="id_konsumen" value="{{ $order->id_konsumen }}">
            <div class="jersey-line-card bg-slate-50/60 rounded-2xl border border-slate-200 overflow-hidden mb-5" data-prefix="lines[0]">
                @include('jersey.orders._line-card-fields', ['idx' => 0, 'line' => null, 'productTypes' => $productTypes, 'categories' => $categories, 'materials' => $materials, 'sizes' => $sizes, 'sleeveTypes' => $sleeveTypes, 'collarTypes' => $collarTypes])
            </div>
            <div class="flex items-center justify-between gap-4 flex-wrap mb-4 bg-indigo-600 rounded-2xl px-6 py-4">
                <span class="text-[10px] font-medium text-indigo-200 uppercase tracking-widest">Perkiraan Harga Barang Susulan Ini</span>
                <span id="preview-total-susulan" class="text-xl font-medium text-white">Rp 0</span>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="closeModal('tambah-susulan')" class="flex-1 py-3 rounded-xl bg-slate-100 text-slate-500 text-xs font-medium uppercase">Batal</button>
                <button type="submit" class="flex-[2] py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-medium uppercase">Simpan Barang Susulan</button>
            </div>
        </form>
    </x-modal>

    <x-modal id="tambah-pembayaran" title="Catat Pembayaran" maxWidth="md">
        <form id="form-tambah-pembayaran" action="{{ route('jersey.keuangan.bayar.store', $order->id) }}" method="POST">
            @csrf
            <div class="mb-4 p-3 bg-rose-50 rounded-xl text-xs text-rose-600 font-medium">
                Sisa tagihan order ini: Rp {{ number_format($order->sisa_tagihan, 0, ',', '.') }}
            </div>
            <div class="grid grid-cols-2 gap-3 mb-4">
                <x-form.group label="Tanggal Bayar" dalam>
                    <x-form.input type="date" name="tanggal_bayar" value="{{ now()->format('Y-m-d') }}" required />
                </x-form.group>
                <x-form.group label="Jumlah (Rp)" dalam>
                    <input type="text" inputmode="numeric" name="jumlah_display" id="pembayaran-jumlah-display" required
                        class="format-ribuan w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner"
                        placeholder="0">
                    <input type="hidden" name="jumlah" id="pembayaran-jumlah">
                </x-form.group>
            </div>
            {{-- Hitungan langsung: sisa setelah pembayaran ini, atau kembalian bila uangnya lebih. --}}
            <div id="pembayaran-hitung" class="mb-4 flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 text-sm" data-sisa="{{ (float) $order->sisa_tagihan }}" aria-live="polite">
                <span id="pembayaran-hitung-label" class="text-slate-500">Sisa setelah pembayaran ini</span>
                <span id="pembayaran-hitung-nilai" class="font-medium text-slate-700">Rp {{ number_format($order->sisa_tagihan, 0, ',', '.') }}</span>
            </div>
            <x-form.group label="Metode Bayar" class="mb-4" dalam>
                <x-form.select name="metode_bayar">
                    @foreach(['Tunai', 'Transfer', 'QRIS', 'Lainnya'] as $m)
                        <option value="{{ $m }}">{{ $m }}</option>
                    @endforeach
                </x-form.select>
            </x-form.group>
            <div class="mb-4">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2">Bukti Bayar (opsional)</label>
                <div class="bukti-dropzone relative border-2 border-dashed border-slate-200 rounded-xl p-4 text-center cursor-pointer hover:border-indigo-300" tabindex="0" onclick="document.getElementById('bukti-file-input').click()">
                    <img loading="lazy" decoding="async" class="bukti-preview hidden mx-auto max-h-32 rounded-lg mb-2" 
                    <p class="bukti-placeholder text-[11px] text-slate-400"><i class="fas fa-receipt mb-1 block text-lg text-slate-500"></i>Klik, Tempel (Ctrl+V), atau Pilih File</p>
                    <input type="file" id="bukti-file-input" class="hidden" accept="image/*">
                </div>
                <input type="hidden" name="bukti_path" id="bukti-path">
                <p class="bukti-status text-[10px] mt-1"></p>
            </div>
            <x-form.group label="Keterangan (opsional)" class="mb-4" dalam>
                <input type="text" name="keterangan" placeholder="mis. Cicilan ke-2" class="w-full bg-slate-50 border-none rounded-xl py-3 px-4 text-sm font-medium text-slate-600 focus:ring-2 focus:ring-indigo-500/20 shadow-inner">
            </x-form.group>
            <div class="pt-2 flex gap-3">
                <button type="button" onclick="closeModal('tambah-pembayaran')" class="flex-1 py-3 rounded-xl bg-slate-100 text-slate-500 text-xs font-medium uppercase">Batal</button>
                <button type="submit" class="flex-1 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium uppercase">Simpan Pembayaran</button>
            </div>
        </form>
    </x-modal>
</div>

{{-- Template baris pemain kosong - dipakai tombol "+ Tambah Pemain" di
     dalam modal Tambah Barang Susulan (pola sama seperti create.blade.php). --}}
<template id="template_baris_pemain_jersey">
    @include('jersey.orders._player-row-fields', ['prefix' => '__PREFIX__', 'itemIdx' => '__ITEM__', 'item' => null, 'sizes' => $sizes, 'sleeveTypes' => $sleeveTypes, 'collarTypes' => $collarTypes])
</template>

@push('scripts')
@include('jersey.orders._size-helper')
{{-- Import CSV Daftar Pemain (modal susulan): parser + validasi master (sekali per halaman). --}}
@include('jersey.orders._csv-pemain-tools')
@include('jersey.orders._urut-ekspor-pemain')
<script>
    function togglePrintMenuRingkasan(event) {
        event.stopPropagation();
        const menu = document.getElementById('print-menu-ringkasan');
        menu.classList.toggle('hidden');
    }
    document.addEventListener('click', () => { var _pm = document.getElementById('print-menu-ringkasan'); if (_pm && _pm.classList) _pm.classList.add('hidden'); });

    function confirmHapusOrderJersey() {
        Swal.fire({
            title: 'Hapus / batalkan Pesanan Jersey?',
            html: 'Order <b>{{ $order->order_number }}</b> beserta seluruh barang & rinciannya akan dihapus. Jika order sudah diakui sebagai pendapatan atau sudah ada pembayaran, ini hanya MENGAJUKAN pembatalan ke Administrator (jurnal dibalik setelah disetujui).',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: 'var(--color-rose-800)',
            confirmButtonText: 'Ya, Lanjutkan',
            cancelButtonText: 'Batal',
            customClass: { confirmButton: 'rounded-lg px-6 py-2.5', cancelButton: 'rounded-lg px-6 py-2.5 text-slate-600' },
        }).then((result) => {
            if (result.isConfirmed) document.getElementById('delete-form-jersey-order').submit();
        });
    }

    function confirmHapusPembayaran(id) {
        Swal.fire({
            title: 'Ajukan void pembayaran?',
            html: 'Pembayaran baru di-void dan jurnalnya dibalik setelah disetujui Administrator di Alur Persetujuan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: 'var(--color-rose-800)',
            confirmButtonText: 'Ya, Lanjutkan',
            cancelButtonText: 'Batal',
            customClass: { confirmButton: 'rounded-lg px-6 py-2.5', cancelButton: 'rounded-lg px-6 py-2.5 text-slate-600' },
        }).then((result) => {
            if (result.isConfirmed) document.getElementById(`delete-payment-form-${id}`).submit();
        });
    }

    // ---- Modal Tambah Pembayaran: bukti bayar via klik-pilih-file ATAU
    // tempel (Ctrl+V). Paste dipasang GLOBAL di document (bukan di elemen
    // dropzone) dengan alasan sama seperti upload thumbnail: klik dropzone
    // membuka dialog pilih file OS lewat <input type=file>, dan fokus
    // browser tidak kembali dengan andal ke dropzone setelah dialog itu
    // ditutup/dibatalkan, sehingga listener 'paste' berbasis fokus tidak
    // pernah kepicu. ----
    document.addEventListener('DOMContentLoaded', () => {
        const dropzone = document.querySelector('.bukti-dropzone');
        if (!dropzone) return;
        document.getElementById('bukti-file-input').addEventListener('change', (e) => {
            if (e.target.files && e.target.files[0]) prosesUploadBukti(e.target.files[0]);
        });
    });
    document.addEventListener('paste', (e) => {
        const dropzone = document.querySelector('.bukti-dropzone');
        if (!dropzone) return;
        var _mp = document.getElementById('modal-tambah-pembayaran');
        if (_mp && _mp.classList && _mp.classList.contains('hidden')) return;
        var _cd = (e.clipboardData || window.clipboardData);
        const items = _cd ? _cd.items : undefined;
        if (!items) return;
        for (const item of items) {
            if (item.type.startsWith('image/')) {
                prosesUploadBukti(item.getAsFile());
                e.preventDefault();
                return;
            }
        }
    });

    async function prosesUploadBukti(file) {
        const statusEl = document.querySelector('.bukti-status');
        statusEl.textContent = 'Memampatkan gambar...';
        statusEl.classList.remove('text-rose-500');
        // Target & dimensi lebih besar daripada thumbnail desain (200KB,
        // sampai 1200px) - ini bukti transfer/struk, nominal & tanggalnya
        // harus tetap kebaca jelas, tidak boleh dikompres seagresif
        // thumbnail yang murni acuan visual.
        let fileUpload = file;
        try {
            const compressed = await compressImage(file, 200 * 1024, [1200, 900, 700, 500, 350]);
            fileUpload = new File([compressed], file.name.replace(/\.[^./]+$/, '') + '.jpg', { type: 'image/jpeg' });
        } catch (e) { /* gagal kompres (jarang) - lanjut pakai file asli */ }
        statusEl.textContent = 'Mengunggah...';
        const formData = new FormData();
        formData.append('bukti', fileUpload);
        formData.append('_token', '{{ csrf_token() }}');
        try {
            const res = await fetch('{{ route("jersey.keuangan.upload-bukti") }}', { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData });
            const data = await res.json();
            if (data.status === 'success') {
                document.getElementById('bukti-path').value = data.path;
                const img = document.querySelector('.bukti-preview');
                img.src = data.url;
                img.classList.remove('hidden');
                document.querySelector('.bukti-placeholder').classList.add('hidden');
                statusEl.textContent = 'Bukti siap. Klik kotak untuk mengganti.';
            } else {
                statusEl.textContent = data.message || 'Gagal mengunggah, coba lagi.';
                statusEl.classList.add('text-rose-500');
            }
        } catch (e) {
            statusEl.textContent = 'Gagal mengunggah, coba lagi.';
            statusEl.classList.add('text-rose-500');
        }
    }

    // Hitungan langsung pembayaran: kurang, pas, atau kembalian.
    (function () {
        const kotak = document.getElementById('pembayaran-hitung');
        const label = document.getElementById('pembayaran-hitung-label');
        const nilai = document.getElementById('pembayaran-hitung-nilai');
        const isian = document.getElementById('pembayaran-jumlah-display');
        const metode = document.querySelector('#form-tambah-pembayaran [name="metode_bayar"]');
        const sisa = parseFloat(kotak.dataset.sisa) || 0;
        const rp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
        function hitung() {
            const bayar = cleanRupiah(isian.value) || 0;
            const selisih = bayar - sisa;
            nilai.className = 'font-medium';
            if (selisih > 0 && metode.value === 'Tunai') {
                label.textContent = 'Kembalian untuk pelanggan';
                nilai.textContent = rp(selisih);
                nilai.classList.add('text-emerald-600');
            } else if (selisih > 0) {
                label.textContent = 'Melebihi sisa tagihan (non-tunai tidak ada kembalian)';
                nilai.textContent = rp(selisih);
                nilai.classList.add('text-rose-600');
            } else {
                label.textContent = selisih === 0 ? 'Lunas, tanpa kembalian' : 'Sisa setelah pembayaran ini';
                nilai.textContent = rp(Math.abs(selisih));
                nilai.classList.add(selisih === 0 ? 'text-emerald-600' : 'text-slate-700');
            }
        }
        isian.addEventListener('input', hitung);
        metode.addEventListener('change', hitung);
    })();

    document.getElementById('form-tambah-pembayaran').addEventListener('submit', (e) => {
        document.getElementById('pembayaran-jumlah').value = cleanRupiah(document.getElementById('pembayaran-jumlah-display').value);
    });

    // ---- Modal Tambah Barang Susulan - dukungan mode order (toggle),
    // daftar pemain, & upload thumbnail sama persis dengan Pesanan Jersey
    // Baru / Kelola Barang (satu kartu barang saja, idx tetap 0). ----
    // ---- Pengunci optimis perpindahan mode order (sama dengan
    // create.blade.php): input milik mode lama DIBUANG saat mode pindah,
    // bukan cuma disembunyikan - browser tetap mengirim input tersembunyi,
    // jadi kalau dibiarkan qty/pemain lama ikut terhitung ke harga di
    // server (penumpukan perkiraan harga). ----
    async function toggleLineType(radio) {
        const card = radio.closest('.jersey-line-card');
        const tipe = radio.value;
        const modeLama = card.dataset.modeAktif
            || (function () { var _r = [...card.querySelectorAll('input[name$="[order_type]"]')].find(function (r) { var _l = r.closest('label'); return _l && _l.classList && _l.classList.contains('border-indigo-500'); }); return _r ? _r.value : undefined; })()
            || 'quantity_only';

        const adaQty = [...card.querySelectorAll('.input-qty-ukuran')].some(i => parseInt(i.value) > 0);
        const adaPemain = [...card.querySelectorAll('.baris-pemain')].some(r => r.querySelector('[name*="player_name"]').value.trim() !== '');

        const pemainAkanDibuang = tipe === 'quantity_only' && adaPemain;
        const qtyAkanDibuang = tipe === 'player_list' && adaQty;

        if (pemainAkanDibuang || qtyAkanDibuang) {
            const konfirmasi = await Swal.fire({
                title: 'Ganti Mode Order?',
                html: pemainAkanDibuang
                    ? 'Daftar pemain yang sudah diisi akan <b>dikosongkan</b> - mode <b>Qty per Ukuran</b> tidak memakai daftar pemain. Kalau dibiarkan, pemain itu tetap terkirim &amp; ikut terhitung ke harga.'
                    : 'Qty per ukuran yang sudah diisi akan <b>dikosongkan</b> - mode <b>Daftar Pemain</b> tidak memakai qty per ukuran. Kalau dibiarkan, qty itu tetap terkirim &amp; ikut terhitung ke harga (penumpukan harga).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--color-rose-800)',
                confirmButtonText: 'Ya, Kosongkan & Ganti Mode',
                cancelButtonText: 'Batal',
                customClass: { confirmButton: 'rounded-lg px-6 py-2.5', cancelButton: 'rounded-lg px-6 py-2.5 text-slate-600' },
            });
            if (!konfirmasi.isConfirmed) {
                card.querySelectorAll('input[name$="[order_type]"]').forEach(r => { r.checked = r.value === modeLama; });
                sinkronkanTampilanMode(card);
                return;
            }
            if (pemainAkanDibuang) card.querySelectorAll('.baris-pemain').forEach(tr => tr.remove());
            if (qtyAkanDibuang) card.querySelectorAll('.input-qty-ukuran').forEach(i => { i.value = 0; });
            if (typeof hitungUlangQtyUkuran === 'function') hitungUlangQtyUkuran();
        }

        // Mode Daftar Pemain: qty per ukuran TIDAK dipakai sama sekali, jadi
        // inputnya dinonaktifkan - bukan cuma disembunyikan. Wrapper `hidden`
        // hanya menyembunyikan tampilan; input di dalamnya tetap terkirim ke
        // server, dan itulah sumber bug qty 35 -> 70 (35 pemain + sisa
        // size_quantities 35 dijumlahkan). Disable = tidak terkirim sama sekali.
        // Mode Campuran tetap memakai keduanya, jadi tidak dinonaktifkan.
        const wrapperQty = card.querySelector('.wrapper-qty-ukuran');
        if (wrapperQty) {
            const bukanModePemain = tipe === 'player_list';
            wrapperQty.classList.toggle('hidden', bukanModePemain);
            wrapperQty.querySelectorAll('input, select').forEach(el => {
                el.disabled = bukanModePemain;
            });
        }
        var _w = card.querySelector('.wrapper-daftar-pemain'); if (_w && _w.classList) _w.classList.toggle('hidden', tipe === 'quantity_only');
        if (tipe !== 'quantity_only' && card.querySelectorAll('.tbody-pemain .baris-pemain').length === 0) {
            tambahBarisPemain(card.querySelector('.wrapper-daftar-pemain button'));
        }
        sinkronkanTampilanMode(card);
        perbaruiVisibilitasLenganKerah(card);
        if (typeof jadwalkanPreviewHarga === 'function') jadwalkanPreviewHarga();
        if (typeof jadwalkanPreviewHargaSusulan === 'function') jadwalkanPreviewHargaSusulan();
    }

    function sinkronkanTampilanMode(card) {
        const terpilih = card.querySelector('input[name$="[order_type]"]:checked');
        if (terpilih) card.dataset.modeAktif = terpilih.value;
        card.querySelectorAll('.line-type-option').forEach(label => {
            const checked = label.querySelector('input').checked;
            label.classList.toggle('border-indigo-500', checked);
            label.classList.toggle('bg-indigo-50', checked);
            label.classList.toggle('text-indigo-700', checked);
            label.classList.toggle('border-slate-100', !checked);
            label.classList.toggle('text-slate-400', !checked);
        });
    }

    function tambahBarisPemain(btn) {
        const card = btn.closest('.jersey-line-card');
        const tbody = card.querySelector('.tbody-pemain');
        // Jangan pakai jumlah baris: setelah baris tengah dihapus, jumlah
        // bisa sama dengan indeks yang masih dipakai -> name[] ganda dan
        // pemain terakhir menimpa pemain sebelumnya saat disimpan.
        const indeks = [...tbody.querySelectorAll('input[name*="[items]"][name$="[player_name]"]')]
            .map(i => { const m = (i.name || '').match(/\[items\]\[(\d+)\]\[player_name\]$/); return m ? Number(m[1]) : -1; });
        const itemIdx = indeks.length ? Math.max(...indeks) + 1 : 0;
        const html = document.getElementById('template_baris_pemain_jersey').innerHTML
            .replaceAll('__PREFIX__', 'lines[0]')
            .replaceAll('__ITEM__', itemIdx);
        tbody.insertAdjacentHTML('beforeend', html);
        perbaruiVisibilitasLenganKerah(card);
        jadwalkanPreviewHargaSusulan();
    }

    // ---- Perkiraan harga LIVE untuk modal Tambah Barang Susulan - pola
    // sama persis dengan create.blade.php/edit-lines.blade.php, cuma target
    // form & elemen totalnya beda (satu barang saja, idx tetap 0). ----
    let timerPreviewHargaSusulan = null;
    function jadwalkanPreviewHargaSusulan() {
        clearTimeout(timerPreviewHargaSusulan);
        timerPreviewHargaSusulan = setTimeout(jalankanPreviewHargaSusulan, 400);
    }

    async function jalankanPreviewHargaSusulan() {
        const form = document.getElementById('form-tambah-susulan');
        if (!form) return;
        let data;
        try {
            const fd = new FormData(form);
            fd.delete('_method');
            const res = await fetch('{{ route("jersey.orders.preview-harga") }}', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: fd,
            });
            data = await res.json();
        } catch (e) {
            return;
        }

        const card = form.querySelector('.jersey-line-card');
        const info = (data.lines ? data.lines['0'] : null);
        var _nEl = card ? card.querySelector('.line-price-preview-value') : null;
        const nilaiEl = _nEl;
        var _dEl = card ? card.querySelector('.line-price-preview-detail') : null;
        const detailEl = _dEl;
        if (nilaiEl) {
            if (!info) {
                nilaiEl.textContent = 'Rp 0';
                if (detailEl) detailEl.textContent = 'Isi qty & pilihan barang untuk lihat perkiraan harga.';
            } else {
                nilaiEl.textContent = 'Rp ' + Math.round(info.subtotal).toLocaleString('id-ID');
                // Teks detail hanya menyimpan CATATAN - angka rinciannya di
                // daftar line-price-preview-list (satu baris per komponen harga).
                const catatan = [];
                if (!info.ada_tier) catatan.push('belum ada tier harga yang cocok');
                if (info.pemain_tanpa_ukuran > 0) catatan.push(`${info.pemain_tanpa_ukuran} pemain belum pilih ukuran (dihitung harga dewasa)`);
                if (detailEl) detailEl.textContent = catatan.join(', ') || (info.tier_label ? `Tier ${info.tier_label}` : '');
            }
        }
        // Daftar rincian harga pada modal/Tambah Susulan - pola sama dengan
        // halaman create/edit-lines: createElement/textContent, bukan string HTML.
        var _lEl = card ? card.querySelector('.line-price-preview-list') : null;
        const listEl = _lEl;
        if (listEl) {
            listEl.innerHTML = '';
            const barisRincian = (info && Array.isArray(info.rincian)) ? info.rincian : [];
            for (const r of barisRincian) {
                if (r == null || r.amount == null) continue;
                const li = document.createElement('li');
                li.className = 'flex items-center justify-between gap-3 py-1';
                const kiri = document.createElement('span');
                kiri.className = 'min-w-0';
                kiri.textContent = r.label;
                const kanan = document.createElement('span');
                kanan.className = 'font-medium tabular-nums shrink-0';
                const nominal = Math.round(r.amount);
                kanan.textContent = (nominal < 0 ? '−Rp ' : 'Rp ') + Math.abs(nominal).toLocaleString('id-ID');
                li.append(kiri, kanan);
                listEl.appendChild(li);
            }
            listEl.classList.toggle('hidden', barisRincian.length === 0);
        }

        const totalEl = document.getElementById('preview-total-susulan');
        if (totalEl) totalEl.textContent = 'Rp ' + Math.round(data.total_order || 0).toLocaleString('id-ID');
    }

    document.getElementById('form-tambah-susulan').addEventListener('input', (e) => {
        if (e.target.closest('.jersey-line-card')) jadwalkanPreviewHargaSusulan();
    });
    document.getElementById('form-tambah-susulan').addEventListener('change', (e) => {
        if (e.target.closest('.jersey-line-card')) jadwalkanPreviewHargaSusulan();
    });

    // Lengan/Kerah default (level barang) tidak relevan untuk mode Daftar
    // Pemain (selalu pakai pilihan tiap pemain). Dropdown Lengan/Kerah
    // TIDAK lagi disembunyikan untuk tipe produk tanpa lengan/kerah (mis.
    // Celana) - master "Tanpa Lengan"/"Tanpa Kerah" WAJIB dipilih eksplisit
    // supaya selalu tercatat di database, sama seperti di create.blade.php.
    function perbaruiVisibilitasLenganKerah(source) {
        // Sumber kebenaran: flag master has_sleeve_collar via data attribute.
        const card = source.closest ? source.closest('.jersey-line-card') : source;
        if (!card) return;
        var _ot = card.querySelector('input[name$="[order_type]"]:checked');
        const orderType = (_ot ? _ot.value : null) || 'quantity_only';
        var _ops = card.querySelector('select[name$="[jersey_product_type_id]"]');
        const opsiProduk = (_ops && _ops.selectedOptions) ? _ops.selectedOptions[0] : undefined;
        const hasSleeveCollar = (opsiProduk && opsiProduk.value === '')
            || (opsiProduk && opsiProduk.dataset && opsiProduk.dataset.hasSleeveCollar !== '0');
        const tampilkanDefault = orderType !== 'player_list' && hasSleeveCollar;

        card.querySelectorAll('.wrapper-lengan-kerah-default').forEach(el => {
            el.classList.toggle('hidden', !tampilkanDefault);
            el.querySelectorAll('select, input').forEach(f => {
                f.required = tampilkanDefault;
                if (tampilkanDefault && f.dataset.autoTanpa === '1') {
                    f.value = '';
                    delete f.dataset.autoTanpa;
                }
            });
            if (!hasSleeveCollar) {
                el.querySelectorAll('select').forEach(f => {
                    if (f.value === '') {
                        const tanpa = [...f.options].find(o => o.textContent.indexOf('Tanpa') === 0);
                        if (tanpa) { f.value = tanpa.value; f.dataset.autoTanpa = '1'; }
                    }
                });
            }
        });
        card.querySelectorAll('.col-lengan-kerah').forEach(el => el.classList.toggle('hidden', !hasSleeveCollar));
        card.querySelectorAll('.baris-pemain select[name$="[jersey_sleeve_type_id]"], .baris-pemain select[name$="[jersey_collar_type_id]"]').forEach(f => {
            f.required = hasSleeveCollar;
            if (!hasSleeveCollar) {
                if (f.value === '') {
                    const tanpa = [...f.options].find(o => o.textContent.indexOf('Tanpa') === 0);
                    if (tanpa) { f.value = tanpa.value; f.dataset.autoTanpa = '1'; }
                }
            } else if (f.dataset.autoTanpa === '1') {
                f.value = '';
                delete f.dataset.autoTanpa;
            }
        });
    }

    // CATATAN PENTING: paste TIDAK dipasang langsung ke elemen dropzone
    // (dulu begitu, dan gagal). Kotak dropzone punya onclick yang memicu
    // .click() pada <input type=file> tersembunyi di dalamnya untuk buka
    // dialog pilih file OS - begitu dialog itu terbuka lalu ditutup/
    // dibatalkan, fokus browser TIDAK kembali ke kotak dropzone, jadi
    // listener 'paste' yang butuh fokus pada dropzone itu sendiri tidak
    // pernah kepicu - persis gejala yang dilaporkan: paste gambar dari
    // WhatsApp tidak berfungsi. Solusi: satu listener 'paste' GLOBAL di
    // document, mengarah ke kartu yang terakhir disentuh mouse (hover/klik)
    // pada dropzone-nya - tidak bergantung pada fokus DOM yang rapuh
    // setelah dialog file native.
    let kartuAktifUntukPasteThumbnail = null;
    function pasangPasteThumbnail(card) {
        const dropzone = card.querySelector('.thumbnail-dropzone');
        dropzone.addEventListener('mouseenter', () => { kartuAktifUntukPasteThumbnail = card; });
        dropzone.addEventListener('click', () => { kartuAktifUntukPasteThumbnail = card; });
    }
    document.addEventListener('paste', (e) => {
        if (!kartuAktifUntukPasteThumbnail || !document.body.contains(kartuAktifUntukPasteThumbnail)) return;
        var _cd = (e.clipboardData || window.clipboardData);
        const items = _cd ? _cd.items : undefined;
        if (!items) return;
        for (const item of items) {
            if (item.type.startsWith('image/')) {
                prosesUploadThumbnailBarang(kartuAktifUntukPasteThumbnail, item.getAsFile());
                e.preventDefault();
                return;
            }
        }
    });

    async function uploadThumbnailLine(input) {
        if (!input.files || !input.files[0]) return;
        await prosesUploadThumbnailBarang(input.closest('.jersey-line-card'), input.files[0]);
    }

    async function prosesUploadThumbnailBarang(card, file) {
        const statusEl = card.querySelector('.thumbnail-status');
        statusEl.textContent = 'Memampatkan gambar...';
        statusEl.classList.remove('text-rose-500');
        // Dikompres di browser dulu - lihat catatan di
        // jersey/orders/create.blade.php::prosesUploadThumbnail(). PDF
        // dirender jadi gambar; format berkas desain lain (CDR, AI, EPS)
        // dikirim apa adanya.
        let fileUpload = file;
        try {
            const prepared = await siapkanBerkasUntukUnggah(file, file.name);
            fileUpload = prepared.file;
        } catch (e) { /* gagal kompres (jarang) - lanjut pakai file asli */ }
        statusEl.textContent = 'Mengunggah...';
        const formData = new FormData();
        formData.append('thumbnail', fileUpload);
        formData.append('_token', '{{ csrf_token() }}');
        try {
            const res = await fetch('{{ route("jersey.orders.upload-thumbnail") }}', { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData });
            const data = await res.json();
            if (data.status === 'success') {
                card.querySelector('.thumbnail-path').value = data.path;
                const img = card.querySelector('.thumbnail-preview');
                if (data.bisa_ditampilkan) {
                    img.src = data.url;
                    img.classList.remove('hidden');
                    card.querySelectorAll('.thumbnail-placeholder').forEach(el => el.classList.add('hidden'));
                    statusEl.textContent = 'Thumbnail siap. Klik kotak untuk mengganti.';
                } else {
                    // Berkas desain non-gambar: tile berkas default + lencana
                    // ekstensi (bukan gambar rusak/kosong).
                    img.removeAttribute('src');
                    img.classList.add('hidden');
                    const ext = (data.nama_asli || '').split('.').pop() || '';
                    card.querySelectorAll('.thumbnail-placeholder').forEach(el => {
                        const extEl = el.querySelector('.thumb-filetype-ext');
                        if (extEl && ext) extEl.textContent = ext.toUpperCase();
                        el.classList.remove('hidden');
                    });
                    statusEl.textContent = 'Berkas desain siap' + (ext ? ' (' + ext.toUpperCase() + ')' : '') + '. File ada di server, dibuka tim produksi.';
                }
            } else {
                // Pesan galat validasi ada di errors.thumbnail[0] (mis.
                // "Ukuran file terlalu besar (maksimal 10 MB).") - data.message
                // cuma kalimat generik bahasa Inggris dari Laravel.
                const pesan = (data.errors && data.errors.thumbnail && data.errors.thumbnail[0]) || data.message || data.msg || 'Gagal mengunggah, coba lagi.';
                statusEl.textContent = pesan;
                statusEl.classList.add('text-rose-500');
                Swal.fire('Berkas desain belum terunggah', pesan, 'error');
            }
        } catch (e) {
            // Respons bukan JSON (res.json() gagal) - hampir selalu karena body
            // POST melewati post_max_size PHP (40 MB): PHP membuang seluruh
            // unggahan dan menjawab halaman galat, bukan JSON.
            if (fileUpload.size > 30 * 1024 * 1024) {
                statusEl.textContent = 'Ukuran berkas ' + Math.round(fileUpload.size / (1024 * 1024)) + ' MB melampaui batas server (39 MB). Kecilkan dokumen, lalu unggah lagi.';
                Swal.fire('Berkas terlalu besar', statusEl.textContent, 'error');
            } else {
                statusEl.textContent = 'Gagal mengunggah, coba lagi.';
                Swal.fire('Gagal mengunggah', 'Periksa jaringan lalu coba lagi.', 'error');
            }
            statusEl.classList.add('text-rose-500');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const card = document.querySelector('#modal-tambah-susulan .jersey-line-card');
        if (card) {
            pasangPasteThumbnail(card);
            perbaruiVisibilitasLenganKerah(card);
        }
    });

    // Penanda submit sedang berjalan untuk modal Tambah Barang Susulan. Handler
    // di bawah mengambil alih submit, jadi penaga global di layouts/app.blade.php
    // tidak berlaku - dan penaga server tidak ada di jalur ini karena form
    // disubmit lewat form.submit() tanpa submit_id baru setiap klik.
    let sedangSimpanSusulan = false;

    document.getElementById('form-tambah-susulan').addEventListener('submit', async function (e) {
        e.preventDefault();

        if (sedangSimpanSusulan) return;

        document.querySelectorAll('#modal-tambah-susulan .baris-pemain').forEach(row => {
            if (row.querySelector('[name*="player_name"]').value.trim() === '') row.remove();
        });

        const card = document.querySelector('#modal-tambah-susulan .jersey-line-card');
        if (!card || card.querySelector('.thumbnail-path').value.trim() === '') {
            Swal.fire('Thumbnail Belum Diisi', 'Barang susulan wajib ada thumbnail desain.', 'warning');
            return;
        }

        // Audit kelengkapan (sama seperti create.blade.php): dropdown wajib
        // + ukuran pemain + qty minimal - blokir simpan dengan daftar
        // kekurangan & tandai field kosong.
        card.querySelectorAll('input, select').forEach(el => el.classList.remove('ring-2', 'ring-rose-400', 'bg-rose-50/40'));
        const kurang = [];
        const namaSusulan = card.querySelector('[name*="[nama_barang]"]').value.trim() || 'Barang susulan';

        const wajibPilih = [
            ['[name*="[jersey_product_type_id]"]', 'Tipe Produk'],
            ['[name*="[jersey_category_id]"]', 'Kategori'],
            ['[name*="[jersey_material_id]"]', 'Bahan'],
        ];
        for (const [selector, label] of wajibPilih) {
            const el = card.querySelector(selector);
            if (el && !el.value) {
                kurang.push(`${namaSusulan}: ${label} belum dipilih`);
                el.classList.add('ring-2', 'ring-rose-400', 'bg-rose-50/40');
            }
        }

        const pemainSusulan = [...card.querySelectorAll('.baris-pemain')].filter(r => r.querySelector('[name*="player_name"]').value.trim() !== '');
        const pemainTanpaUkuran = pemainSusulan.filter(r => !r.querySelector('[name*="[size]"]').value);
        pemainTanpaUkuran.forEach(r => r.querySelector('[name*="[size]"]').classList.add('ring-2', 'ring-rose-400', 'bg-rose-50/40'));
        if (pemainSusulan.length > 0 && pemainTanpaUkuran.length > 0) {
            kurang.push(`${namaSusulan}: ${pemainTanpaUkuran.length} pemain belum memilih Ukuran`);
        }

        // Pagar qty ukuran susulan: error tampil sebelum form dikirim.
        const galatQty = window.periksaSizeQuantitiesJersey
            ? window.periksaSizeQuantitiesJersey(this)
            : [];
        if (galatQty.length) {
            const qtySalah = this.querySelector('.input-qty-ukuran.ring-rose-400');
            if (qtySalah) qtySalah.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        kurang.push(...galatQty);

        if (kurang.length > 0) {
            const daftar = kurang.map(k => `<li>${escHtml(k)}</li>`).join('');
            Swal.fire({
                title: 'Lengkapi Data Pesanan Lebih Dulu',
                html: `<ul style="text-align:left; font-size:12.5px; padding-left:1.2em;">${daftar}</ul>`,
                icon: 'warning',
                confirmButtonText: 'Ya, Saya Lengkapi',
                customClass: { confirmButton: 'rounded-lg px-6 py-2.5' },
            });
            return;
        }

        let peringatan = [];
        try {
            const res = await fetch('{{ route("jersey.orders.cek-kelengkapan") }}', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: new FormData(this),
            });
            const data = await res.json();
            peringatan = data.peringatan || [];
        } catch (err) {
            peringatan = [];
        }

        if (peringatan.length > 0) {
            const daftar = peringatan.map(p => `<li>${escHtml(p)}</li>`).join('');
            const konfirmasi = await Swal.fire({
                title: 'Ada Komponen Belum Lengkap',
                html: `<ul style="text-align:left; font-size:12.5px; padding-left:1.2em;">${daftar}</ul>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--color-rose-800)',
                confirmButtonText: 'Ya, Simpan Sekarang',
                cancelButtonText: 'Batal, Saya Cek Lagi',
                customClass: { confirmButton: 'rounded-lg px-6 py-2.5', cancelButton: 'rounded-lg px-6 py-2.5 text-slate-600' },
            });
            if (!konfirmasi.isConfirmed) return;
        }

        // ---- Penaga kirim ganda + loading state ----
        // Disetel tepat sebelum submit supaya tidak pernah tertahan kalau ada
        // validasi di atas yang menolak.
        sedangSimpanSusulan = true;
        const btnSimpan = this.querySelector('button[type="submit"]');
        if (btnSimpan) {
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-60', 'cursor-not-allowed');
            btnSimpan.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Menyimpan...';
        }

        // Pagar pengaman: kalau navigasi tidak terjadi, tombol jangan terkunci.
        setTimeout(() => {
            sedangSimpanSusulan = false;
            if (!btnSimpan) return;
            btnSimpan.disabled = false;
            btnSimpan.classList.remove('opacity-60', 'cursor-not-allowed');
            btnSimpan.innerHTML = 'Simpan Barang Susulan';
        }, 20000);

        this.submit();
    });
</script>
@endpush
@endsection
