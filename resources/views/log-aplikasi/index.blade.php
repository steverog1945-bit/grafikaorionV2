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

    <x-card class="mb-6">
        <form method="GET" action="{{ route('log-aplikasi.index') }}" class="grid gap-4 md:grid-cols-12 md:items-end">
            <div class="md:col-span-5">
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
                    @foreach (['ERROR', 'WARNING', 'CRITICAL', 'ALERT', 'EMERGENCY', 'INFO', 'DEBUG'] as $t)
                        <option value="{{ $t }}" @selected($tingkat === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="baris" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Jumlah baris</label>
                <select name="baris" id="baris" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                    @foreach ([50, 200, 500, 1000] as $n)
                        <option value="{{ $n }}" @selected($batas === $n)>{{ $n }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-3">
                <label for="cari" class="block text-[11px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-1">Cari teks</label>
                <input type="text" name="cari" id="cari" value="{{ $cari }}" maxlength="100"
                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm"
                    placeholder="mis. SQLSTATE, exception">
            </div>

            <div class="md:col-span-12 flex flex-wrap items-center gap-3">
                <button type="submit" class="h-10 px-6 rounded-xl bg-indigo-600 text-white text-[11px] font-medium uppercase tracking-widest hover:bg-indigo-700">
                    Tampilkan
                </button>
                <a href="{{ route('log-aplikasi.index') }}" class="h-10 px-4 inline-flex items-center rounded-xl bg-slate-100 text-slate-500 text-[11px] font-medium uppercase tracking-widest hover:bg-slate-200">
                    Reset
                </a>
                @if ($berkas !== '')
                    <span class="text-xs text-slate-400">Menampilkan maksimal {{ number_format($batas, 0, ',', '.') }} baris terakhir.</span>
                @endif
            </div>
        </form>
    </x-card>

    @if ($berkas !== '')
        <div class="flex flex-wrap gap-2 mb-4">
            @foreach ($ringkasan as $level => $jumlah)
                @if ($jumlah > 0)
                    <span class="inline-flex items-center px-3 py-1 rounded-lg text-[10px] font-semibold uppercase tracking-wider
                        {{ in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) ? 'bg-rose-50 text-rose-600' : ($level === 'WARNING' ? 'bg-amber-50 text-amber-600' : 'bg-slate-100 text-slate-500') }}">
                        {{ $level }} {{ $jumlah }}
                    </span>
                @endif
            @endforeach
        </div>

        <x-card title="{{ $berkas }}" subtitle="Urutan dari atas (lama) ke bawah (baru).">
            @if (count($baris) === 0)
                <x-empty-state title="Tidak ada baris yang cocok"
                    description="Coba ubah tingkat, kosongkan pencarian, atau pilih berkas lain." />
            @else
                <div class="max-h-[70vh] overflow-auto rounded-xl bg-slate-950 p-4">
                    <pre class="text-[11px] leading-5 font-mono text-slate-200 whitespace-pre-wrap break-words m-0">@foreach ($baris as $b)@php
                        $warna = match (true) {
                            in_array($b['tingkat'], ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) => 'text-rose-300',
                            $b['tingkat'] === 'WARNING' => 'text-amber-300',
                            $b['tingkat'] === 'INFO' => 'text-emerald-300',
                            default => 'text-slate-300',
                        };
                    @endphp<span class="{{ $warna }}">{{ $b['teks'] }}</span>
@endforeach</pre>
                </div>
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
