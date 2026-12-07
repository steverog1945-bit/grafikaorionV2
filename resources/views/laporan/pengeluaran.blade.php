@extends('layouts.app')

@section('content')
<style>
    @media print {
        aside, .no-print { display: none !important; }
        main { margin-left: 0 !important; padding: 28px 32px !important; }
        body { background: var(--color-white) !important; }
    }
</style>
@include('partials.print-report-header', ['docTitle' => 'Laporan Pengeluaran', 'tglDari' => $tglDari, 'tglSampai' => $tglSampai])

<div class="w-full px-4 sm:px-6 lg:px-8 py-10 print:pt-0 max-w-[1600px] mx-auto">

    <div class="print:hidden">
        <x-page-header title="Laporan Pengeluaran">
            <x-slot:subtitle>
                Laporan <span class="mx-1 text-slate-500">/</span>
                Hanya pengeluaran kas tak terduga; setoran/pengurangan laci saat closing dikecualikan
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
        <form method="GET" action="{{ route('laporan.pengeluaran') }}" class="flex flex-wrap items-end gap-4">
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
                <a href="{{ route('laporan.pengeluaran') }}" class="text-[11px] font-medium text-rose-500 uppercase tracking-widest hover:underline ml-2">Reset</a>
            @endif
        </form>
    </x-card>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 print:hidden">
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Total Pengeluaran Kas Tak Terduga</p>
            <h3 class="text-2xl font-medium text-rose-600 mt-1">Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</h3>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-sm">
            <p class="text-[10px] font-medium text-slate-400 uppercase tracking-widest">Jumlah Baris</p>
            <h3 class="text-2xl font-medium text-slate-900 mt-1">{{ number_format($jumlahPengeluaran, 0, ',', '.') }}</h3>
        </div>
    </div>
    <div class="hidden print:block">
        <x-laporan.resume-table title="Resume" :rows="[
            'Total Pengeluaran Kas Tak Terduga' => 'Rp ' . number_format($totalPengeluaran, 0, ',', '.'),
            'Jumlah Baris' => number_format($jumlahPengeluaran, 0, ',', '.'),
        ]" />
    </div>

    <div class="text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-3 px-1 print:hidden">Detail Pengeluaran Kas Tak Terduga</div>

    <x-card>
        <div class="overflow-x-auto">
            <x-table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Keterangan</th>
                        <th>Oleh</th>
                        <th class="num">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($data as $p)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($p->waktu)->format('d/m/Y H:i') }}</td>
                        <td>{{ $p->keterangan ?: '-' }}</td>
                        <td>{{ $p->nama_user ?: '-' }}</td>
                        <td class="num">Rp {{ number_format($p->nominal, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="text-center py-6 text-slate-400">Tidak ada pengeluaran kas tak terduga pada rentang ini.</td>
                    </tr>
                    @endforelse
                    @if($data->isNotEmpty())
                    <tr class="total-row">
                        <td colspan="3">Total (rentang penuh)</td>
                        <td class="num">Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</td>
                    </tr>
                    @endif
                </tbody>
            </x-table>
        </div>
        @if($data->isNotEmpty())
        <div class="mt-4 print:hidden">{{ $data->links() }}</div>
        @endif
    </x-card>

    <div class="hidden print:block mt-4">
        <x-laporan.print-table title="Detail Pengeluaran Kas Tak Terduga" :headers="['Waktu', 'Keterangan', 'Oleh', 'Nominal']" :align="['left','left','left','right']">
            @foreach($data as $p)
            <tr>
                <td>{{ \Carbon\Carbon::parse($p->waktu)->format('d/m/Y H:i') }}</td>
                <td>{{ $p->keterangan ?: '-' }}</td>
                <td>{{ $p->nama_user ?: '-' }}</td>
                <td class="num">{{ number_format($p->nominal, 0, ',', '.') }}</td>
            </tr>
            @endforeach
            @if($data->isEmpty())
            <tr><td colspan="4">Tidak ada pengeluaran kas tak terduga pada rentang ini.</td></tr>
            @else
            <tr class="total-row">
                <td colspan="3">Total (rentang penuh)</td>
                <td class="num">{{ number_format($totalPengeluaran, 0, ',', '.') }}</td>
            </tr>
            @endif
        </x-laporan.print-table>
    </div>

    <p class="text-[11px] text-slate-400 mt-4 print:hidden">
        Sumber: Kas Tidak Terduga (kas_manual Keluar). Sengaja tidak termasuk: setoran / pengurangan laci saat closing
        (mis. "Setoran closing (modal laci)..."), kas masuk, kas kurang, Kas Kecil, pembayaran hutang, pembelian,
        setoran/pengembalian deposit, dan kas_manual dari sumber lain.
    </p>
</div>

@include('partials.print-report-footer')
@endsection
