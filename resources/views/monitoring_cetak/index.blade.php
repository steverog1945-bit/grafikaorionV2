@extends('layouts.app')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 py-8 max-w-[1600px] mx-auto">

<x-page-header title="Monitoring Cetak" subtitle="Timing cetak tim produksi per mesin · antrean SPK hari ini">
    <x-slot:actions>
        <a href="{{ route('spk.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-[13px] font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-800">
            <i class="fas fa-list-check text-xs"></i> Antrian SPK
        </a>
    </x-slot:actions>
</x-page-header>

<div id="agent-api-banner" class="{{ ($agent_api_enabled ?? true) ? 'hidden ' : '' }}mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700" role="alert">
    API agent di server sedang <b>NONAKTIF</b> (<code>MONITORING_CETAK_AGENT_ENABLED</code>) — semua PC produksi akan tampil OFFLINE sampai flag ini dinyalakan dan web server direstart.
</div>
<div id="poll-status" class="hidden mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800" role="status"></div>

{{-- KPI STRIP --}}
@php
    $kpis = [
        ['id' => 'kpi-mesin', 'label' => 'Mesin Terpantau', 'value' => $machines->count(), 'sub' => "{$agents_online}/{$agents_total} agent online"],
        ['id' => 'kpi-cetak', 'label' => 'Sedang Cetak', 'value' => $sedang_cetak_agent, 'sub' => 'dikonfirmasi agent'],
        ['id' => 'kpi-antre', 'label' => 'Antre', 'value' => $counts['antre'], 'sub' => 'belum diambil'],
        ['id' => 'kpi-desain', 'label' => 'Desain / Prepress', 'value' => $counts['desain'], 'sub' => 'belum masuk mesin'],
        ['id' => 'kpi-selesai', 'label' => 'Selesai Hari Ini', 'value' => $counts['selesai'], 'sub' => 'status SPK = Selesai'],
    ];
@endphp
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-6" id="kpi-strip">
    @foreach($kpis as $k)
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
            <p class="text-[11px] font-medium uppercase tracking-wide text-slate-400">{{ $k['label'] }}</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums" id="{{ $k['id'] }}">{{ $k['value'] }}</p>
            <p class="mt-0.5 text-[11px] text-slate-500">{{ $k['sub'] }}</p>
        </div>
    @endforeach
</div>

{{-- MESIN --}}
<div class="mb-2 flex flex-wrap items-center justify-between gap-2">
    <h2 class="text-sm font-semibold text-slate-800">Status Mesin</h2>
    <p class="text-[11px] text-slate-500">sumber: agent spooler/RIP &middot; refresh tiap 4 dtk &middot; ETA dari histori agent (90 hari)</p>
</div>
<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 mb-6" id="machine-grid">
    @forelse($machines as $m)
        @php
            $pill = match ($m['state']) {
                'printing' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'CETAK', 'bg-emerald-500'],
                'idle' => ['bg-slate-100 text-slate-600 border-slate-200', 'SIAGA', 'bg-slate-400'],
                'offline' => ['bg-amber-50 text-amber-800 border-amber-200', 'OFFLINE', 'bg-amber-500'],
                default => ['bg-slate-50 text-slate-500 border-slate-200', 'TANPA AGENT', 'bg-slate-300'],
            };
        @endphp
        <article class="rounded-xl border border-slate-200 bg-white p-4 flex flex-col gap-2" data-mesin-id="{{ $m['id'] }}">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900 leading-snug">{{ $m['nama_mesin'] }}</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $m['tipe_mesin'] ?: '—' }} &middot; {{ $m['software'] }}</p>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $pill[0] }}">
                    <span class="inline-block w-1.5 h-1.5 rounded-full {{ $pill[2] }}"></span>{{ $pill[1] }}
                </span>
            </div>
            <p class="text-[11px] text-slate-400">{{ $m['pc_ip'] ? 'PC ' . $m['pc_ip'] : '' }}{{ $m['printer_name'] ? ' · ' . $m['printer_name'] : '' }}</p>

            @if($m['state'] === 'printing')
                <p class="text-xs text-slate-700 truncate" title="{{ $m['current_doc'] }}"><span class="font-medium text-slate-900">Cetak:</span> {{ $m['current_doc'] ?: 'dokumen tidak diketahui' }}</p>
                @if($m['session_stale'] ?? false)
                    <p class="text-[11px] text-amber-700">data sesi terakhir (agent terputus atau sesi sudah lama tanpa penyelesaian)</p>
                @endif
                @if($m['progres'] !== null)
                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full bg-emerald-500" style="width: {{ $m['progres'] }}%"></span></div>
                    <div class="flex items-center justify-between text-[11px] text-slate-500 tabular-nums">
                        <span>{{ $m['pages_done'] ?? 0 }}/{{ $m['pages_total'] ?? '?' }} hal</span>
                        <span>{{ $m['progres'] }}%</span>
                    </div>
                @elseif(($m['progres_perkiraan'] ?? null) !== null)
                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full bg-emerald-300" style="width: {{ $m['progres_perkiraan'] }}%"></span></div>
                    <div class="flex items-center justify-between text-[11px] text-slate-500 tabular-nums">
                        <span>~{{ $m['progres_perkiraan'] }}% (perkiraan ETA)</span>
                        @if(($m['berjalan_detik'] ?? null) !== null)<span>sudah berjalan {{ intdiv((int) $m['berjalan_detik'], 60) }} mnt</span>@endif
                    </div>
                @else
                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden animate-pulse"><span class="block h-full w-1/3 bg-emerald-300 rounded-full"></span></div>
                    <div class="text-[11px] text-slate-500">progress counter belum dilaporkan agent (job dikirim ke RIP)@if(($m['berjalan_detik'] ?? null) !== null) &middot; sudah berjalan {{ intdiv((int) $m['berjalan_detik'], 60) }} mnt @endif</div>
                @endif
                <div class="text-[11px] leading-snug">
                    @if($m['eta'] && $m['eta']['eta_selesai_fmt'])
                        <span class="{{ $m['eta']['eta_telat'] ? 'text-rose-600' : 'text-emerald-700' }} font-medium">
                            ETA <span class="tabular-nums">{{ $m['eta']['eta_selesai_fmt'] }}</span> &middot; {{ $m['eta']['eta_sisa_label'] }}
                        </span>
                        <span class="text-slate-400"> &middot; akurasi {{ $m['eta']['eta_akurasi'] }} (n={{ $m['eta']['eta_sampel'] }}){{ ($m['eta']['eta_basis'] ?? null) ? ' · basis ' . ($m['eta']['eta_basis'] === 'mesin' ? 'mesin ini' : 'global (rendah)') : '' }}</span>
                    @else
                        <span class="text-slate-500 font-medium">ETA belum cukup data</span>
                        <span class="text-slate-400"> &middot; belum ada histori job selesai yang cukup</span>
                    @endif
                </div>
            @else
                <p class="text-xs text-slate-400">Tidak ada job berjalan di mesin ini</p>
            @endif

            <p class="mt-auto text-[11px] {{ $m['agent_online'] ? 'text-emerald-700' : 'text-slate-400' }}">
                @if($m['agent_id'])
                    agent: {{ $m['agent_nama'] }} &middot; {{ $m['agent_online'] ? 'online' : 'offline' }}@if($m['agent_last_seen']) &middot; {{ \Carbon\Carbon::parse($m['agent_last_seen'])->diffForHumans() }}@endif
                @else
                    tanpa agent &middot; status hanya dari antrean SPK
                @endif
            </p>
            <button type="button" data-pasangan data-mesin-id="{{ $m['id'] }}" data-mesin-nama="{{ $m['nama_mesin'] }}" data-printer="{{ $m['printer_name'] ?? '' }}" data-hotfolder="{{ ($m['hotfolder'] ?? false) ? '1' : '' }}" data-flexi="{{ ($m['flexi'] ?? false) ? '1' : '' }}" title="Unduh bundle installer agent (token baru setiap unduhan)" class="mt-2 inline-flex items-center gap-1.5 self-start rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[11px] font-medium text-indigo-700 hover:bg-indigo-100">
                <i class="fas fa-download text-[10px]"></i> Pasang agent
            </button>
        </article>
    @empty
        <div class="col-span-full rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
            <p class="text-sm font-medium text-slate-700">Belum ada mesin terdaftar</p>
            <p class="mt-1 text-xs text-slate-500">Daftarkan dari tabel ERP: <code class="bg-white border border-slate-200 rounded px-1.5 py-0.5">php artisan monitoring-cetak:seed-machines</code></p>
        </div>
    @endforelse
</div>

{{-- PEMAKAIAN SUBLIME (dari event mesin, real-time) --}}
@if(($sublime['tersedia'] ?? false))
<div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 mb-6" id="sublime-card">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-slate-800"><i class="fas fa-layer-group text-indigo-500 mr-1"></i> Pemakaian Sublime Hari Ini</h2>
        <p class="text-[11px] text-slate-500">dari event <code class="bg-white border border-slate-200 rounded px-1">completed</code> mesin {{ $sublime['mesin']['nama'] ?? '-' }} &middot; luas dibaca dari ukuran di nama berkas</p>
    </div>
    <div class="grid gap-3 sm:grid-cols-4 mt-3 text-center">
        <div class="rounded-xl bg-white px-3 py-2">
            <p class="text-[10px] uppercase tracking-widest text-slate-400">Job Selesai</p>
            <p class="text-lg font-semibold text-slate-900 tabular-nums" data-sb="job">{{ $sublime['job'] }}</p>
        </div>
        <div class="rounded-xl bg-white px-3 py-2">
            <p class="text-[10px] uppercase tracking-widest text-slate-400">Luas Tercetak</p>
            <p class="text-lg font-semibold text-slate-900 tabular-nums" data-sb="luas">{{ number_format((float) $sublime['luas_m2'], 2, ',', '.') }} m&sup2;</p>
        </div>
        <div class="rounded-xl bg-white px-3 py-2">
            <p class="text-[10px] uppercase tracking-widest text-slate-400">Sublime Paper</p>
            <p class="text-sm font-semibold text-slate-800 tabular-nums" data-sb="kertas">
                @forelse(($sublime['kertas'] ?? []) as $k)
                    {{ number_format((float) $k['qty'], 4, ',', '.') }} {{ $k['satuan_stok'] }}@if(! $loop->last), @endif
                @empty
                    -
                @endforelse
            </p>
        </div>
        <div class="rounded-xl bg-white px-3 py-2">
            <p class="text-[10px] uppercase tracking-widest text-slate-400">Tinta Sublime</p>
            <p class="text-sm font-semibold text-slate-800 tabular-nums" data-sb="tinta">
                @if(empty($sublime['tinta']))
                    tidak tersedia
                @else
                    @php $totalMl = collect($sublime['tinta'])->sum('ml'); @endphp
                    {{ number_format((float) $totalMl, 2, ',', '.') }} ml
                @endif
            </p>
        </div>
    </div>
    <p class="mt-2 text-[11px] text-slate-500" data-sb="catatan">
        @if(($sublime['job'] ?? 0) === 0)
            Belum ada job selesai hari ini pada mesin ini &mdash; kartu menyegarkan sendiri tiap 4 detik.
        @elseif(($sublime['tanpa_dimensi'] ?? 0) > 0)
            {{ $sublime['tanpa_dimensi'] }} job tanpa ukuran terbaca di nama berkas (tidak dihitung ke luas).
        @else
            Semua job selesai punya ukuran terbaca.
        @endif
    </p>
</div>
@endif

{{-- PEMAKAIAN PER MESIN LAIN (event completed tiap mesin, real-time) --}}
@if(!empty($pemakaian_mesin))
<div class="mb-6" id="pemakaian-mesin-section">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h2 class="text-sm font-semibold text-slate-800"><i class="fas fa-chart-column text-indigo-500 mr-1"></i> Pemakaian Bahan &amp; Tinta per Mesin Hari Ini</h2>
        <p class="text-[11px] text-slate-500">dari event <code class="bg-white border border-slate-200 rounded px-1">completed</code> tiap mesin &middot; luas dibaca dari ukuran di nama berkas &middot; angka usulan (stok dipotong lewat pencatatan pemakaian) &middot; mesin Sublime diringkas pada kartu khusus di atas</p>
    </div>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach($pemakaian_mesin as $pm)
        <div class="rounded-xl border border-slate-200 bg-white p-4" data-pm-mesin="{{ $pm['mesin']['id'] }}">
            <p class="text-sm font-semibold text-slate-800">{{ $pm['mesin']['nama'] }}@if($pm['mesin']['tipe']) <span class="text-[11px] font-medium text-slate-400">&middot; {{ $pm['mesin']['tipe'] }}</span>@endif</p>
            <div class="grid grid-cols-3 gap-2 mt-3 text-center">
                <div class="rounded-lg bg-slate-50 px-2 py-2">
                    <p class="text-[10px] uppercase tracking-widest text-slate-400">Job Selesai</p>
                    <p class="text-sm font-medium text-slate-800 tabular-nums" data-pm="job">{{ $pm['job'] }}</p>
                </div>
                <div class="rounded-lg bg-slate-50 px-2 py-2">
                    <p class="text-[10px] uppercase tracking-widest text-slate-400">Luas Tercetak</p>
                    <p class="text-sm font-medium text-slate-800 tabular-nums" data-pm="luas">{{ number_format((float) $pm['luas_m2'], 2, ',', '.') }} m²</p>
                </div>
                <div class="rounded-lg bg-slate-50 px-2 py-2">
                    <p class="text-[10px] uppercase tracking-widest text-slate-400">Tanpa Ukuran</p>
                    <p class="text-sm font-medium text-slate-800 tabular-nums" data-pm="tanpa">{{ $pm['tanpa_dimensi'] }}</p>
                </div>
            </div>
            <div class="mt-3 space-y-1 text-[11px] text-slate-600" data-pm="rincian">
                @foreach(($pm['kertas'] ?? []) as $k)
                    <p><strong>{{ $k['nama_bahan'] }}</strong>: {{ number_format((float) $k['qty'], 4, ',', '.') }} {{ $k['satuan_stok'] }} <span class="text-slate-400">(setara roll bila semua luas pada bahan ini)</span></p>
                @endforeach
                @foreach(($pm['tinta'] ?? []) as $t)
                    <p><strong>{{ $t['nama_bahan'] }}</strong>: {{ number_format((float) $t['qty'], 4, ',', '.') }} {{ $t['satuan_stok'] }} (&asymp; {{ number_format((float) $t['ml'], 2, ',', '.') }} ml)</p>
                @endforeach
                @if(empty($pm['kertas']) && empty($pm['tinta']))
                    <p>-</p>
                @endif
            </div>
            <p class="mt-2 text-[11px] text-slate-500" data-pm="catatan">
                @if(($pm['job'] ?? 0) === 0)
                    Belum ada job selesai hari ini pada mesin ini &mdash; kartu menyegarkan sendiri tiap 4 detik.
                @elseif(($pm['tanpa_dimensi'] ?? 0) > 0)
                    {{ $pm['tanpa_dimensi'] }} job tanpa ukuran terbaca di nama berkas (tidak dihitung ke luas).
                @else
                    Semua job selesai punya ukuran terbaca.
                @endif
            </p>
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- ANTREAN --}}
<div class="mb-2 flex flex-wrap items-center justify-between gap-2">
    <h2 class="text-sm font-semibold text-slate-800">Antrean Hari Ini</h2>
    <p class="text-[11px] text-slate-500">SPK hari ini (Asia/Jakarta) &middot; <span id="queue-count">{{ $queue->count() }}</span> item &middot; URGENT duluan &middot; ETA hanya untuk mesin sedang Cetak</p>
</div>
<x-table wrapperClass="overflow-hidden">
    <thead>
        <tr>
            <th class="p-4 w-10 text-center">#</th>
            <th class="p-4">Nota</th>
            <th class="p-4">Konsumen</th>
            <th class="p-4">File</th>
            <th class="p-4">Produk</th>
            <th class="p-4">Mesin</th>
            <th class="p-4 text-right">Qty</th>
            <th class="p-4 text-center">Status</th>
            <th class="p-4 text-center">Mulai</th>
            <th class="p-4 text-center">ETA</th>
            <th class="p-4 text-right">Sisa</th>
        </tr>
    </thead>
    <tbody id="queue-body">
        @forelse($queue as $i => $q)
            <tr class="{{ $q->status_urgent ? 'bg-rose-50/60' : '' }}">
                <td class="p-4 text-center text-xs tabular-nums text-slate-500">{{ $i + 1 }}@if($q->status_urgent)<br><span class="text-[9px] font-bold text-rose-600 uppercase">Urgent</span>@endif</td>
                <td class="p-4 text-xs font-medium text-slate-800 whitespace-nowrap">{{ $q->nomor_nota }}</td>
                <td class="p-4 text-xs text-slate-700">{{ mb_strtoupper((string) ($q->nama_konsumen)) }}</td>
                <td class="p-4 text-xs text-slate-600 max-w-[220px] truncate" title="{{ $q->nama_file }}">{{ $q->nama_file }}</td>
                <td class="p-4 text-xs text-slate-600">{{ $q->nama_produk }}</td>
                <td class="p-4 text-xs text-slate-600">{{ $q->nama_mesin ?? '—' }}</td>
                <td class="p-4 text-right text-xs tabular-nums text-slate-800">{{ $q->qty_cetak ?? $q->qty }}@if($q->qty_cetak !== null && (int) $q->qty_cetak !== (int) $q->qty)<span class="text-slate-400">/{{ $q->qty }}</span>@endif</td>
                <td class="p-4 text-center"><x-badge :status="$q->status_spk">{{ strtoupper($q->status_spk) }}</x-badge></td>
                <td class="p-4 text-center text-xs tabular-nums text-slate-600">{{ $q->eta_mulai_fmt ?? '—' }}</td>
                <td class="p-4 text-center text-xs tabular-nums text-slate-800">{{ $q->eta_selesai_fmt ?? '—' }}</td>
                <td class="p-4 text-right text-xs tabular-nums {{ $q->eta_telat ? 'text-rose-600' : 'text-amber-700' }}">{{ $q->eta_sisa_label ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="11"><x-empty-state title="Antrean kosong" /></td></tr>
        @endforelse
    </tbody>
</x-table>

<p class="text-[11px] text-slate-400 mt-4">
    Cara baca ETA: <b>progress</b> = counter halaman RIP (paling akurat) &middot; <b>median histori agent</b> = rata-rata waktu job di mesin yang sama &middot; <b>belum cukup data</b> = agent baru mulai. Klik operator sengaja tidak dipakai untuk ETA.
</p>

{{-- Modal Pasang Agent: siapkan bundle installer per mesin untuk dijalankan
     sebagai Administrator di PC tujuan (browser tidak bisa mengeksekusi
     instalasi di PC lain). --}}
<div id="modal-pasangan" data-base="{{ request()->getBaseUrl() }}" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true">
    <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl">
        <div class="flex items-start justify-between gap-3">
            <h3 class="text-sm font-semibold text-slate-800">Pasang Agent — <span id="pasangan-nama">Mesin</span></h3>
            <button type="button" id="pasangan-tutup" class="text-slate-400 hover:text-slate-600" aria-label="Tutup">&times;</button>
        </div>
        <p class="mt-2 text-xs text-slate-500 leading-snug">
            Unduh zip, bawa ke PC mesin, <b>ekstrak lalu klik dua kali <code class="bg-slate-100 rounded px-1">PASANG-AGENT.cmd</code></b>
            lalu klik Yes pada izin Administrator — tanpa mengetik perintah. Server, token baru, dan printer sudah terisi otomatis
            di dalam zip. Jendela akan berhenti menampilkan [OK]/[GAGAL] (tidak hilang sendiri).
            Isi nama printer persis dari <code class="bg-slate-100 rounded px-1">Win32_Printer</code> di PC tujuan bila sudah diketahui.
        </p>
        <form id="form-pasangan" method="GET" class="mt-4 space-y-3">
            <div>
                <label for="pasangan-printer" class="block text-xs font-medium text-slate-600 mb-1">Nama printer di PC tujuan (persis Win32_Printer)</label>
                <input type="text" name="printer" id="pasangan-printer" maxlength="100" placeholder="mis. EPSON SC-F7200 Series Comm Driver" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-indigo-500/20">
                <p class="mt-1 text-[11px] text-slate-500 leading-snug">Belum tahu nama persisnya? Setelah zip diekstrak di PC tujuan, jalankan <code class="bg-slate-100 rounded px-1">LIHAT-PRINTER.cmd</code> — daftar printer muncul dan jendela berhenti. Jangan mengetik <code class="bg-slate-100 rounded px-1">Get-WmiObject</code> di Command Prompt; itu perintah PowerShell.</p>
            </div>
            <div id="pasangan-hotpath-wrap" class="hidden">
                <label for="pasangan-hotpath" class="block text-xs font-medium text-slate-600 mb-1">HotPath folder hotfolder RIP di PC tujuan</label>
                <input type="text" name="hotpath" id="pasangan-hotpath" maxlength="255" placeholder="C:\RIP\IN" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div id="pasangan-flexi-note" class="hidden text-[11px] text-sky-800 bg-sky-50 border border-sky-100 rounded-lg px-3 py-2 leading-snug">
                Mesin FlexiPRINT bisa mencetak langsung dari RIP tanpa antrean printer Windows bernama mesin ini.
                Bila Win32_Printer di PC tujuan tidak punya nama mesin ini: kosongkan HotPath untuk mode spooler hanya jika ada antrean Flexi di Windows,
                atau isi HotPath folder hotfolder RIP untuk mode hotfolder. Bingung? Ekstrak bundle lalu jalankan
                <code class="bg-white rounded px-1">DIAGNOSA-MESIN.cmd</code> di PC tujuan dan kirim file hasilnya ke operator ERP.
            </div>
            <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2">
                Setiap unduhan menerbitkan token baru dan mematikan token sebelumnya untuk mesin ini. Jangan bagikan zip-nya; hapus setelah agent terpasang.
            </p>
            <div class="flex gap-2 justify-end">
                <button type="button" id="pasangan-batal" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Batal</button>
                <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-2 text-xs font-medium text-white hover:bg-indigo-700">
                    <i class="fas fa-download mr-1"></i> Unduh bundle (.zip)
                </button>
            </div>
        </form>
    </div>
</div>

</div>

<script>
(function () {
    // URL relatif terhadap base path aplikasi yang sedang melayani halaman:
    // route() absolut memakai APP_URL tanpa subpath folder (mis.
    // http://192.168.1.26/monitoring-cetak/status -> 404 di Apache htdocs),
    // sehingga polling tidak pernah sampai ke endpoint di LAN produksi.
    const STATUS_URL = @json(request()->getBaseUrl() . '/monitoring-cetak/status');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const grid = document.getElementById('machine-grid');
    let prevPrinting = new Set([...document.querySelectorAll('#machine-grid article[data-mesin-id]')]
        .filter((el) => el.innerText.includes('CETAK'))
        .map((el) => el.dataset.mesinId));

    const pillMap = {
        printing: ['bg-emerald-50 text-emerald-700 border-emerald-200', 'CETAK', 'bg-emerald-500'],
        idle: ['bg-slate-100 text-slate-600 border-slate-200', 'SIAGA', 'bg-slate-400'],
        offline: ['bg-amber-50 text-amber-800 border-amber-200', 'OFFLINE', 'bg-amber-500'],
        tanpa_agent: ['bg-slate-50 text-slate-500 border-slate-200', 'TANPA AGENT', 'bg-slate-300'],
    };

    function machineHTML(m) {
        const [pillCls, pillTxt, dot] = pillMap[m.state] || pillMap.tanpa_agent;
        const fmtDurasi = (detik) => {
            const d = Math.max(0, Math.floor(Number(detik) || 0));
            if (d < 60) return d + ' dtk';
            if (d < 3600) return Math.floor(d / 60) + ' mnt';
            return Math.floor(d / 3600) + ' jam ' + Math.floor((d % 3600) / 60) + ' mnt';
        };
        let body;
        if (m.state === 'printing') {
            // Escape SEKALI di titik render (sebelumnya doc_name di-escape
            // dua kali sehingga tampil "&amp;" mentah).
            const docRaw = m.current_doc ? String(m.current_doc) : 'dokumen tidak diketahui';
            const progNum = (m.progres === null || m.progres === undefined || Number.isNaN(Number(m.progres)))
                ? null : Math.min(100, Math.max(0, Number(m.progres)));
            const progEst = (m.progres_perkiraan === null || m.progres_perkiraan === undefined || Number.isNaN(Number(m.progres_perkiraan)))
                ? null : Math.min(100, Math.max(0, Number(m.progres_perkiraan)));
            const berjalan = (m.berjalan_detik !== null && m.berjalan_detik !== undefined && !Number.isNaN(Number(m.berjalan_detik)))
                ? fmtDurasi(m.berjalan_detik) : null;
            const staleLine = m.session_stale
                ? `<p class="text-[11px] text-amber-700">data sesi terakhir (agent terputus atau sesi sudah lama tanpa penyelesaian)</p>` : '';
            let prog;
            if (progNum !== null) {
                prog = `<div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full bg-emerald-500" style="width:${progNum}%"></span></div>
                   <div class="flex items-center justify-between text-[11px] text-slate-500 tabular-nums"><span>${esc(m.pages_done ?? 0)}/${esc(m.pages_total ?? '?')} hal</span><span>${progNum}%</span></div>`;
            } else if (progEst !== null) {
                prog = `<div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full bg-emerald-300" style="width:${progEst}%"></span></div>
                   <div class="flex items-center justify-between text-[11px] text-slate-500 tabular-nums"><span>~${progEst}% (perkiraan ETA)</span>${berjalan ? `<span>sudah berjalan ${berjalan}</span>` : ''}</div>`;
            } else {
                prog = `<div class="h-1.5 rounded-full bg-slate-100 overflow-hidden animate-pulse"><span class="block h-full w-1/3 bg-emerald-300 rounded-full"></span></div><div class="text-[11px] text-slate-500">progress counter belum dilaporkan agent${berjalan ? ' · sudah berjalan ' + berjalan : ''}</div>`;
            }
            const eta = m.eta;
            const basisLabel = eta && eta.eta_basis ? ` · basis ${eta.eta_basis === 'mesin' ? 'mesin ini' : 'global (rendah)'}` : '';
            const etaHtml = (eta && eta.eta_selesai_fmt)
                ? `<span class="${eta.eta_telat ? 'text-rose-600' : 'text-emerald-700'} font-medium">ETA <span class="tabular-nums">${esc(eta.eta_selesai_fmt)}</span> · ${esc(eta.eta_sisa_label ?? '')}</span><span class="text-slate-400"> · akurasi ${esc(eta.eta_akurasi)} (n=${esc(eta.eta_sampel)})${basisLabel}</span>`
                : `<span class="text-slate-500 font-medium">ETA belum cukup data</span><span class="text-slate-400"> · belum ada histori job selesai yang cukup</span>`;
            body = `${staleLine}<p class="text-xs text-slate-700 truncate" title="${esc(docRaw)}"><span class="font-medium text-slate-900">Cetak:</span> ${esc(docRaw)}</p>${prog}<div class="text-[11px] leading-snug">${etaHtml}</div>`;
        } else {
            body = `<p class="text-xs text-slate-400">Tidak ada job berjalan di mesin ini</p>`;
        }
        const agentLine = m.agent_id
            ? `<p class="mt-auto text-[11px] ${m.agent_online ? 'text-emerald-700' : 'text-slate-400'}">agent: ${esc(m.agent_nama)} · ${m.agent_online ? 'online' : 'offline'}${m.agent_last_seen ? ' · ' + new Date(m.agent_last_seen).toLocaleString('id-ID') : ''}</p>`
            : `<p class="mt-auto text-[11px] text-slate-400">tanpa agent · status hanya dari antrean SPK</p>`;
        const pasangBtn = `<button type="button" data-pasangan data-mesin-id="${Number(m.id) || 0}" data-mesin-nama="${esc(m.nama_mesin)}" data-printer="${esc(m.printer_name || '')}" data-hotfolder="${m.hotfolder ? '1' : ''}" data-flexi="${m.flexi ? '1' : ''}" title="Unduh bundle installer agent (token baru setiap unduhan)" class="mt-2 inline-flex items-center gap-1.5 self-start rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[11px] font-medium text-indigo-700 hover:bg-indigo-100"><i class="fas fa-download text-[10px]"></i> Pasang agent</button>`;
        return `<article class="rounded-xl border border-slate-200 bg-white p-4 flex flex-col gap-2" data-mesin-id="${m.id}">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0"><p class="text-sm font-semibold text-slate-900 leading-snug">${esc(m.nama_mesin)}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">${esc(m.tipe_mesin || '—')} · ${esc(m.software)}</p></div>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-[10px] font-semibold ${pillCls}"><span class="inline-block w-1.5 h-1.5 rounded-full ${dot}"></span>${pillTxt}</span>
            </div>
            <p class="text-[11px] text-slate-400">${m.pc_ip ? 'PC ' + esc(m.pc_ip) : ''}${m.printer_name ? ' · ' + esc(m.printer_name) : ''}</p>
            ${body}
            ${agentLine}
            ${pasangBtn}
        </article>`;
    }

    function queueRowHTML(q, i) {
        const urgent = q.status_urgent ? 'bg-rose-50/60' : '';
        const urg = q.status_urgent ? '<br><span class="text-[9px] font-bold text-rose-600 uppercase">Urgent</span>' : '';
        const qty = `${esc(q.qty_cetak ?? q.qty)}${q.qty_cetak !== null && Number(q.qty_cetak) !== Number(q.qty) ? `<span class="text-slate-400">/${esc(q.qty)}</span>` : ''}`;
        const etaCell = q.eta_selesai_fmt ?? '—';
        const sisa = q.eta_sisa_label ?? '—';
        const sisaCls = q.eta_telat ? 'text-rose-600' : 'text-amber-700';
        return `<tr class="${urgent}">
            <td class="p-4 text-center text-xs tabular-nums text-slate-500">${i + 1}${urg}</td>
            <td class="p-4 text-xs font-medium text-slate-800 whitespace-nowrap">${esc(q.nomor_nota)}</td>
            <td class="p-4 text-xs text-slate-700">${esc(String(q.nama_konsumen ?? '').toUpperCase())}</td>
            <td class="p-4 text-xs text-slate-600 max-w-[220px] truncate" title="${esc(q.nama_file ?? '')}">${esc(q.nama_file ?? '')}</td>
            <td class="p-4 text-xs text-slate-600">${esc(q.nama_produk)}</td>
            <td class="p-4 text-xs text-slate-600">${esc(q.nama_mesin ?? '—')}</td>
            <td class="p-4 text-right text-xs tabular-nums text-slate-800">${qty}</td>
            <td class="p-4 text-center"><span class="chip chip-info rounded-sm">${esc(String(q.status_spk).toUpperCase())}</span></td>
            <td class="p-4 text-center text-xs tabular-nums text-slate-600">${esc(q.eta_mulai_fmt ?? '—')}</td>
            <td class="p-4 text-center text-xs tabular-nums text-slate-800">${esc(etaCell)}</td>
            <td class="p-4 text-right text-xs tabular-nums ${sisaCls}">${esc(sisa)}</td>
        </tr>`;
    }

    function toast(msg) {
        const el = document.createElement('div');
        el.className = 'fixed bottom-6 right-6 z-50 rounded-lg border border-slate-200 bg-white px-4 py-2 text-xs font-medium text-slate-800 shadow-lg';
        el.textContent = msg;
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 6000);
    }

    // Modal Pasang Agent: event delegation (kartu mesin dibangun ulang oleh
    // polling, jadi handler dipasang sekali di document).
    function bukaModalPasangan(btn) {
        const modal = document.getElementById('modal-pasangan');
        if (!modal) return;
        const nama = document.getElementById('pasangan-nama');
        if (nama) nama.textContent = btn.dataset.mesinNama || 'Mesin';
        const printer = document.getElementById('pasangan-printer');
        if (printer) printer.value = btn.dataset.printer || '';
        const form = document.getElementById('form-pasangan');
        if (form) form.action = (modal.dataset.base || '') + '/monitoring-cetak/agent-bundle/' + (Number(btn.dataset.mesinId) || 0);
        const wrapHot = document.getElementById('pasangan-hotpath-wrap');
        if (wrapHot) wrapHot.classList.toggle('hidden', !(btn.dataset.hotfolder === '1' || btn.dataset.flexi === '1'));
        const flexiNote = document.getElementById('pasangan-flexi-note');
        if (flexiNote) flexiNote.classList.toggle('hidden', btn.dataset.flexi !== '1');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function tutupModalPasangan() {
        const modal = document.getElementById('modal-pasangan');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-pasangan]');
        if (btn) { bukaModalPasangan(btn); return; }
        if (e.target.id === 'pasangan-tutup' || e.target.id === 'pasangan-batal' || e.target.id === 'modal-pasangan') {
            tutupModalPasangan();
        }
    });

    // Kartu pemakaian Sublime: angka dari payload status yang sama (4 dtk).
    function renderSublime(s) {
        const card = document.getElementById('sublime-card');
        if (!card || !s) return;
        const set = (k, v) => { const n = card.querySelector('[data-sb="' + k + '"]'); if (n) n.textContent = v; };
        const nf = (n, d) => (Number(n) || 0).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
        set('job', s.job ?? 0);
        set('luas', nf(s.luas_m2, 2) + ' m²');
        set('kertas', (s.kertas || []).length
            ? s.kertas.map((k) => nf(k.qty, 4) + ' ' + k.satuan_stok).join(', ')
            : '-');
        const ml = (s.tinta || []).reduce((a, t) => a + (Number(t.ml) || 0), 0);
        set('tinta', (s.tinta || []).length ? nf(ml, 2) + ' ml' : 'tidak tersedia');
        set('catatan', (Number(s.job) || 0) === 0
            ? 'Belum ada job selesai hari ini pada mesin ini — kartu menyegarkan sendiri tiap 4 detik.'
            : (s.tanpa_dimensi || 0) > 0
                ? (s.tanpa_dimensi + ' job tanpa ukuran terbaca di nama berkas (tidak dihitung ke luas).')
                : 'Semua job selesai punya ukuran terbaca.');
    }

    // Kartu pemakaian per mesin lain (CENTURY STAR, FLORA, EPSON S80670, dst):
    // angka dari payload status yang sama (4 dtk), diperbarui per kartu mesin.
    function renderPemakaianMesin(list) {
        if (!Array.isArray(list)) return;
        const nf = (n, d) => (Number(n) || 0).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
        list.forEach(function (pm) {
            const card = document.querySelector('[data-pm-mesin="' + (pm.mesin && pm.mesin.id) + '"]');
            if (!card) return;
            const set = (k, v) => { const n = card.querySelector('[data-pm="' + k + '"]'); if (n) n.textContent = v; };
            set('job', pm.job ?? 0);
            set('luas', nf(pm.luas_m2, 2) + ' m²');
            set('tanpa', pm.tanpa_dimensi ?? 0);

            const rincian = card.querySelector('[data-pm="rincian"]');
            if (rincian) {
                rincian.innerHTML = '';
                const baris = function (nama, isi, catatan) {
                    const p = document.createElement('p');
                    const strong = document.createElement('strong');
                    strong.textContent = nama;
                    p.appendChild(strong);
                    p.appendChild(document.createTextNode(': ' + isi));
                    if (catatan) {
                        const span = document.createElement('span');
                        span.className = 'text-slate-400';
                        span.textContent = ' ' + catatan;
                        p.appendChild(span);
                    }
                    rincian.appendChild(p);
                };
                (pm.kertas || []).forEach(function (k) {
                    baris(k.nama_bahan, nf(k.qty, 4) + ' ' + k.satuan_stok, '(setara roll bila semua luas pada bahan ini)');
                });
                (pm.tinta || []).forEach(function (t) {
                    baris(t.nama_bahan, nf(t.qty, 4) + ' ' + t.satuan_stok + ' (≈ ' + nf(t.ml, 2) + ' ml)');
                });
                if (!(pm.kertas || []).length && !(pm.tinta || []).length) {
                    rincian.textContent = '-';
                }
            }

            set('catatan', (Number(pm.job) || 0) === 0
                ? 'Belum ada job selesai hari ini pada mesin ini — kartu menyegarkan sendiri tiap 4 detik.'
                : (pm.tanpa_dimensi || 0) > 0
                    ? (pm.tanpa_dimensi + ' job tanpa ukuran terbaca di nama berkas (tidak dihitung ke luas).')
                    : 'Semua job selesai punya ukuran terbaca.');
        });
    }

    let lastSuccessAt = null;

    function tampilkanBannerPoll(pesan) {
        const el = document.getElementById('poll-status');
        if (!el) return;
        el.textContent = pesan;
        el.classList.remove('hidden');
    }

    function sembunyikanBannerPoll() {
        const el = document.getElementById('poll-status');
        if (el) el.classList.add('hidden');
    }

    async function refresh() {
        try {
            const res = await fetch(STATUS_URL, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!res.ok) {
                let pesan = null;
                try {
                    const g = await res.clone().json();
                    if (g && g.needs_migration) {
                        pesan = 'Tabel Monitoring Cetak belum dimigrasi di server — jalankan: php artisan migrate --force';
                    }
                } catch (e) { /* body bukan JSON */ }
                tampilkanBannerPoll(pesan || ('Polling gagal (HTTP ' + res.status + ') — menampilkan data terakhir' + (lastSuccessAt ? ' pukul ' + lastSuccessAt.toLocaleTimeString('id-ID') : '') + '.'));
                return;
            }
            const d = await res.json();

            lastSuccessAt = new Date();
            sembunyikanBannerPoll();

            const bannerApi = document.getElementById('agent-api-banner');
            if (bannerApi) bannerApi.classList.toggle('hidden', d.agent_api_enabled !== false);

            // Kartu yang tidak dirender server pada muat pertama (data baru
            // tersedia sesudahnya) tidak bisa dibuat JS — muat ulang sekali
            // supaya kartu muncul tanpa operator menebak penyebabnya.
            if (!document.getElementById('sublime-card') && d.sublime && d.sublime.tersedia
                && !sessionStorage.getItem('mc-reload-sublime')) {
                sessionStorage.setItem('mc-reload-sublime', '1');
                location.reload();
                return;
            }
            if (!document.getElementById('pemakaian-mesin-section') && Array.isArray(d.pemakaian_mesin) && d.pemakaian_mesin.length
                && !sessionStorage.getItem('mc-reload-pemakaian')) {
                sessionStorage.setItem('mc-reload-pemakaian', '1');
                location.reload();
                return;
            }

            document.getElementById('kpi-mesin').textContent = d.machines.length;
            document.getElementById('kpi-cetak').textContent = d.sedang_cetak_agent;
            document.getElementById('kpi-antre').textContent = d.counts.antre;
            document.getElementById('kpi-desain').textContent = d.counts.desain;
            document.getElementById('kpi-selesai').textContent = d.counts.selesai;

            document.getElementById('queue-count').textContent = d.queue.length;
            grid.innerHTML = d.machines.map(machineHTML).join('') || '';
            renderSublime(d.sublime);
            renderPemakaianMesin(d.pemakaian_mesin);

            const nowPrinting = new Set(d.machines.filter((m) => m.state === 'printing').map((m) => String(m.id)));
            for (const id of prevPrinting) {
                if (!nowPrinting.has(id)) {
                    const m = d.machines.find((x) => String(x.id) === id);
                    if (m) toast(`${m.nama_mesin} selesai/berhenti mencetak`);
                }
            }
            prevPrinting = nowPrinting;

            document.getElementById('queue-body').innerHTML = d.queue.length
                ? d.queue.map(queueRowHTML).join('')
                : '<tr><td colspan="11"><p class="p-6 text-center text-sm text-slate-400">Antrean kosong</p></td></tr>';
        } catch (e) {
            // Jangan telan diam-diam: layar yang membeku harus terlihat
            // seperti data lama, bukan live.
            tampilkanBannerPoll('Polling gagal — menampilkan data terakhir' + (lastSuccessAt ? ' pukul ' + lastSuccessAt.toLocaleTimeString('id-ID') : '') + '.');
        }
    }

    setInterval(refresh, 4000);
})();
</script>
@endsection
