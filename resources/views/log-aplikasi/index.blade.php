@extends('layouts.app')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-6xl mx-auto">

    <x-page-header title="Log Aplikasi"
        subtitle="Baca-saja ekor berkas log Laravel (storage/logs) untuk mendiagnosis error. Hanya Administrator/Owner." />

    <div class="mb-6 rounded-2xl bg-amber-50 border border-amber-100 p-4 text-sm text-amber-700">
        <i class="fas fa-shield-halved mr-2"></i>
        Log bisa memuat data pelanggan atau pesan SQL. Jangan bagikan tangkapan layar log ke pihak luar.
        Halaman ini tidak bisa menghapus atau mengubah berkas.
    </div>

    {{-- FILTER --}}
    <x-card class="mb-6">
        <form method="GET" action="{{ route('log-aplikasi.index') }}" class="grid gap-4 md:grid-cols-12 md:items-end">
            <div class="md:col-span-4">
                <label for="berkas" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Berkas Log</label>
                <select name="berkas" id="berkas" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                    @forelse ($berkasTersedia as $nama => $meta)
                        <option value="{{ $nama }}" @selected($nama === $berkas)>
                            {{ $nama }} ({{ number_format($meta['ukuran'] / 1024, 0, ',', '.') }} KB)
                        </option>
                    @empty
                        <option value="">Belum ada berkas log</option>
                    @endforelse
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="tingkat" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Tingkat</label>
                <select name="tingkat" id="tingkat" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                    <option value="">Semua</option>
                    @foreach ($tingkatMasalah as $t)
                        <option value="{{ $t }}" @selected($tingkat === $t)>{{ $t }}</option>
                    @endforeach
                    @foreach (['NOTICE', 'INFO', 'DEBUG'] as $t)
                        <option value="{{ $t }}" @selected($tingkat === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="baris" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Jumlah entri</label>
                <select name="baris" id="baris" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                    @foreach ([50, 200, 500] as $n)
                        <option value="{{ $n }}" @selected($batas === $n)>{{ $n }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-4">
                <label for="cari" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Cari teks</label>
                <input type="text" name="cari" id="cari" value="{{ $cari }}" maxlength="100"
                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm"
                    placeholder="mis. SQLSTATE, exception, nama berkas">
            </div>

            <div class="md:col-span-12 flex flex-wrap items-center gap-4">
                <button type="submit" class="h-10 px-6 rounded-xl bg-indigo-600 text-white text-[11px] font-medium uppercase tracking-widest hover:bg-indigo-700">
                    Tampilkan
                </button>

                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer select-none">
                    <input type="checkbox" name="hanya_masalah" value="1" @checked($hanyaMasalah)
                        class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    Hanya masalah (ERROR + tersembunyi)
                </label>

                <a href="{{ route('log-aplikasi.index') }}" class="h-10 px-4 inline-flex items-center rounded-xl bg-slate-100 text-slate-500 text-[11px] font-medium uppercase tracking-widest hover:bg-slate-200">
                    Reset
                </a>
            </div>
        </form>
    </x-card>

    @if ($berkas !== '')
        {{-- RINGKASAN --}}
        <div class="flex flex-wrap items-center gap-2 mb-5">
            @foreach ($ringkasan as $level => $jumlah)
                @if ($jumlah > 0)
                    @php
                        $kelas = match (true) {
                            $level === 'TERSEMBUNYI' => 'bg-fuchsia-50 text-fuchsia-700 border border-fuchsia-100',
                            in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) => 'bg-rose-50 text-rose-600 border border-rose-100',
                            $level === 'WARNING' => 'bg-amber-50 text-amber-600 border border-amber-100',
                            $level === 'INFO' => 'bg-emerald-50 text-emerald-600 border border-emerald-100',
                            default => 'bg-slate-100 text-slate-500 border border-slate-200',
                        };
                    @endphp
                    <span class="inline-flex items-center px-3 py-1 rounded-lg text-[10px] font-semibold uppercase tracking-wider {{ $kelas }}">
                        @if ($level === 'TERSEMBUNYI')
                            <i class="fas fa-eye-slash mr-1.5"></i> Tersembunyi {{ $jumlah }}
                        @else
                            {{ $level }} {{ $jumlah }}
                        @endif
                    </span>
                @endif
            @endforeach
        </div>

        @if ($ringkasan['TERSEMBUNYI'] > 0)
            <div class="mb-5 rounded-2xl bg-fuchsia-50 border border-fuchsia-100 p-4 text-sm text-fuchsia-700">
                <i class="fas fa-triangle-exclamation mr-2"></i>
                Ditemukan <b>{{ $ringkasan['TERSEMBUNYI'] }}</b> baris bermasalah yang <b>tidak punya penanda level</b>
                (mis. output <code>PHP Fatal error</code>, <code>SQLSTATE</code>, atau jejak exception tanpa awalan
                <code>[tanggal] env.LEVEL</code>). Baris ini tetap ditampilkan agar tidak lolos dari pemeriksaan.
            </div>
        @endif

        <x-card title="{{ $berkas }}"
            subtitle="Menampilkan {{ number_format(count($entri), 0, ',', '.') }} dari {{ number_format($totalTersaring, 0, ',', '.') }} entri yang cocok. Urutan lama di atas, baru di bawah.">
            @if (count($entri) === 0)
                <x-empty-state title="Tidak ada entri yang cocok"
                    description="Coba ubah tingkat, matikan 'Hanya masalah', kosongkan pencarian, atau pilih berkas lain." />
            @else
                <div class="space-y-2">
                    @foreach ($entri as $e)
                        @php
                            $tersembunyi = (bool) $e['tersembunyi'];
                            $gawat = $tersembunyi || in_array($e['tingkat'], ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true);
                            $perhatian = $e['tingkat'] === 'WARNING';

                            $badge = $tersembunyi
                                ? 'bg-fuchsia-100 text-fuchsia-700'
                                : ($gawat ? 'bg-rose-100 text-rose-700' : ($perhatian ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500'));

                            $garis = $tersembunyi
                                ? 'border-l-fuchsia-400'
                                : ($gawat ? 'border-l-rose-400' : ($perhatian ? 'border-l-amber-400' : 'border-l-slate-200'));
                        @endphp

                        <div class="rounded-xl border border-slate-100 border-l-4 {{ $garis }} bg-white">
                            <div class="flex flex-wrap items-center gap-2 px-4 pt-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider {{ $badge }}">
                                    @if ($tersembunyi)
                                        <i class="fas fa-eye-slash mr-1"></i> Error tersembunyi
                                    @else
                                        {{ $e['tingkat'] }}
                                    @endif
                                </span>

                                @if ($tersembunyi && $e['penanda'] !== '')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-500">
                                        {{ $e['penanda'] }}
                                    </span>
                                @endif

                                @if ($e['waktu'] !== '')
                                    <span class="text-[11px] font-medium text-slate-500">{{ $e['waktu'] }}</span>
                                @endif

                                @if ($e['lingkungan'] !== '')
                                    <span class="text-[11px] text-slate-400">{{ $e['lingkungan'] }}</span>
                                @endif

                                <span class="ml-auto text-[10px] text-slate-300">baris {{ $e['nomor'] }}</span>
                            </div>

                            <div class="px-4 py-2">
                                <p class="text-[12.5px] font-medium text-slate-700 break-words">
                                    {{ \Illuminate\Support\Str::limit($e['pesan'], 400) }}
                                </p>

                                @if ($e['exception'])
                                    <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-400">
                                        @if ($e['exception']['class'])
                                            <span><i class="fas fa-code mr-1"></i>{{ $e['exception']['class'] }}</span>
                                        @endif
                                        @if ($e['exception']['file'])
                                            <span class="break-all">
                                                <i class="fas fa-location-dot mr-1"></i>{{ $e['exception']['file'] }}@if ($e['exception']['line']):{{ $e['exception']['line'] }}@endif
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                @if (trim($e['detail']) !== trim($e['pesan']) || $e['baris'] > 1)
                                    <details class="group mt-2">
                                        <summary class="cursor-pointer list-none text-[11px] font-medium text-indigo-500 hover:text-indigo-600">
                                            <i class="fas fa-chevron-right text-[9px] mr-1 transition group-open:rotate-90"></i>
                                            Lihat jejak lengkap ({{ $e['baris'] }} baris)
                                        </summary>
                                        <pre class="mt-2 max-h-80 overflow-auto rounded-lg bg-slate-950 p-3 text-[11px] leading-5 font-mono text-slate-200 whitespace-pre-wrap break-words m-0">{{ $e['detail'] }}</pre>
                                    </details>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($totalTersaring > count($entri))
                    <p class="mt-4 text-xs text-slate-400">
                        Menampilkan {{ number_format(count($entri), 0, ',', '.') }} entri terbaru dari
                        {{ number_format($totalTersaring, 0, ',', '.') }} yang cocok. Naikkan "Jumlah entri" untuk melihat lebih banyak.
                    </p>
                @endif
            @endif
        </x-card>
    @else
        <x-card>
            <x-empty-state title="Belum ada berkas log"
                description="Berkas laravel.log / laravel-YYYY-MM-DD.log belum tersedia di storage/logs." />
        </x-card>
    @endif
</div>
@endsection
