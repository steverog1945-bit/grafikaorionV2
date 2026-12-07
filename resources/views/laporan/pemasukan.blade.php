@extends('layouts.app')

@section('content')
<style>
    @media print {
        aside, .no-print { display: none !important; }
        main { margin-left: 0 !important; padding: 28px 32px !important; }
        body { background: var(--color-white) !important; }
    }
</style>
@include('partials.print-report-header', ['docTitle' => 'Laporan Pemasukan', 'tglDari' => $tglDari, 'tglSampai' => $tglSampai])

<div class="w-full px-4 sm:px-6 lg:px-8 py-10 print:pt-0 max-w-[1600px] mx-auto">

    <div class="print:hidden">
        <x-page-header title="Laporan Pemasukan">
            <x-slot:subtitle>
                Laporan <span class="mx-1 text-slate-500">/</span>
                Pemasukan penjualan per hari: Cash, Transfer + QRIS, Debit
            </x-slot:subtitle>
            <x-slot:actions>
                <x-button type="button" onclick="cetakLaporanPenuh()" variant="secondary" class="no-print">
                    <i class="fas fa-print"></i>
                    Cetak
                </x-button>
            </x-slot:actions>
        </x-page-header>
    </div>

    <x-card class="mb-6 no-print">
        <form method="GET" action="{{ route('laporan.pemasukan') }}" class="flex flex-wrap items-end gap-4">
            <div class="w-full md:w-44">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-2">Dari Tanggal</label>
                <x-form.input type="date" name="tgl_dari" value="{{ $tglDari }}" />
            </div>
            <div class="w-full md:w-44">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-2">Sampai Tanggal</label>
                <x-form.input type="date" name="tgl_sampai" value="{{ $tglSampai }}" />
            </div>
            <x-button type="submit">
                <i class="fas fa-filter"></i>
                Filter
            </x-button>
            @if(request()->anyFilled(['tgl_dari', 'tgl_sampai']))
                <a href="{{ route('laporan.pemasukan') }}" class="text-[11px] font-medium text-rose-500 uppercase tracking-widest hover:underline ml-2">Reset</a>
            @endif
        </form>
    </x-card>

    {{-- Kartu ringkasan + tabel cetak --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6 print:hidden">
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Cash</p>
            <h3 class="text-2xl font-medium text-emerald-600 mt-1">Rp {{ number_format($totalCash, 0, ',', '.') }}</h3>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Transfer + QRIS</p>
            <h3 class="text-2xl font-medium text-indigo-600 mt-1">Rp {{ number_format($totalTransferQris, 0, ',', '.') }}</h3>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Debit</p>
            <h3 class="text-2xl font-medium text-sky-600 mt-1">Rp {{ number_format($totalDebit, 0, ',', '.') }}</h3>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Total Pemasukan</p>
            <h3 class="text-2xl font-medium text-slate-900 mt-1">Rp {{ number_format($totalPemasukan, 0, ',', '.') }}</h3>
        </div>
    </div>
    <div class="hidden print:block">
        <x-laporan.resume-table title="Resume" :rows="[
            'Cash' => 'Rp ' . number_format($totalCash, 0, ',', '.'),
            'Transfer + QRIS' => 'Rp ' . number_format($totalTransferQris, 0, ',', '.'),
            'Debit' => 'Rp ' . number_format($totalDebit, 0, ',', '.'),
            'Total Pemasukan' => 'Rp ' . number_format($totalPemasukan, 0, ',', '.'),
        ]" />
    </div>

    <div class="text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-3 px-1 print:hidden">Pemasukan per Hari</div>

    <x-card>
        <div class="overflow-x-auto">
            <x-table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="num">Cash</th>
                        <th class="num">Transfer + QRIS</th>
                        <th class="num">Debit</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($harian as $h)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($h->tanggal)->format('d/m/Y') }}</td>
                        <td class="num">Rp {{ number_format($h->cash, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($h->transfer_qris, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($h->debit, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($h->total, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="text-center py-6 text-slate-400">Tidak ada pemasukan pada rentang ini.</td>
                    </tr>
                    @endforelse
                    @if($harian->isNotEmpty())
                    <tr class="total-row">
                        <td>Total</td>
                        <td class="num">Rp {{ number_format($totalCash, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($totalTransferQris, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($totalDebit, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($totalPemasukan, 0, ',', '.') }}</td>
                    </tr>
                    @endif
                </tbody>
            </x-table>
        </div>
    </x-card>

    <div class="hidden print:block mt-4">
        <x-laporan.print-table title="Pemasukan per Hari" :headers="['Tanggal', 'Cash', 'Transfer + QRIS', 'Debit', 'Total']" :align="['left','right','right','right','right']">
            @foreach($harian as $h)
            <tr>
                <td>{{ \Carbon\Carbon::parse($h->tanggal)->format('d/m/Y') }}</td>
                <td class="num">{{ number_format($h->cash, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($h->transfer_qris, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($h->debit, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($h->total, 0, ',', '.') }}</td>
            </tr>
            @endforeach
            @if($harian->isEmpty())
            <tr><td colspan="5">Tidak ada pemasukan pada rentang ini.</td></tr>
            @else
            <tr class="total-row">
                <td>Total</td>
                <td class="num">{{ number_format($totalCash, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($totalTransferQris, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($totalDebit, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($totalPemasukan, 0, ',', '.') }}</td>
            </tr>
            @endif
        </x-laporan.print-table>
    </div>

    <p class="text-[11px] text-slate-400 mt-4 print:hidden">
        Metode pemasukan dipisah menjadi Cash, Transfer + QRIS (Transfer Bank + QRIS BRI satu kategori), dan Debit.
        Dikecualikan: pembayaran Deposit (dana yang sudah diterima lebih dulu), baris void, nota dibatalkan,
        serta kas masuk non-penjualan saat closing. Kas masuk non-penjualan dapat dilihat di Laporan Kas Utama.
    </p>
</div>

@include('partials.print-report-footer')
@endsection
