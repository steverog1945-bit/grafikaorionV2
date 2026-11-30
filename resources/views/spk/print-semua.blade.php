<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Kerja SPK {{ $details->first()->nomor_nota }}</title>
    @include('partials.print-style')
    <style>
        /* Daftar kerja dibaca sambil dibagikan ke tim produksi, bukan
           disimpan. Untuk thermal, jarak atas/bawah nol, line-height dan
           ukuran huruf diturunkan mengikuti SPK satuan. Format A4 tidak
           berubah. */
        .print-header { margin-bottom: {{ $format === 'thermal' ? '0' : '6px' }}; }
        .divider { margin: {{ $format === 'thermal' ? '0' : '3px' }} 0; }
        .table-compact th, .table-compact td { padding: 1.5px 4px; }
        .item-daftar { margin-bottom: {{ $format === 'thermal' ? '0' : '4px' }}; }
        .item-daftar .nama {
            overflow: hidden;
            white-space: nowrap;
            font-size: {{ $format === 'thermal' ? '12px' : '13px' }};
            font-weight: 500;
            line-height: {{ $format === 'thermal' ? '1.15' : '1.5' }};
        }
        .item-daftar .nama-file {
            display: inline-block;
            max-width: 70%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: bottom;
        }
        .daftar-table { table-layout: fixed; }
        .daftar-table td.nama-file {
            max-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .item-daftar .meta {
            font-size: {{ $format === 'thermal' ? '11px' : '12px' }};
            color: var(--ink-600);
            line-height: {{ $format === 'thermal' ? '1.15' : '1.5' }};
        }
        /* Qty dan status menempel pada nama file selama masih muat; bila
           tidak muat ia pindah utuh ke baris berikutnya, tidak terpotong
           di tengah. */
        .meta-inline {
            font-size: {{ $format === 'thermal' ? '11px' : '11.5px' }};
            font-weight: 400;
            color: var(--ink-600);
            white-space: nowrap;
        }
        .daftar-table th { font-size: {{ $format === 'thermal' ? '10.5px' : '11.5px' }}; }
        .daftar-table td { font-size: {{ $format === 'thermal' ? '12px' : '13px' }}; }
        @if($format !== 'thermal')
        /* Daftar kerja A4 selebar kertas (bukan 480px milik struk, dan
           bukan selebar jendela browser - pratinjau harus sama dengan
           hasil cetak), sekitar 25px celah per sisi supaya margin
           portrait cukup jatuh di lubang kertas. */
        .sheet { max-width: 740px; margin-left: auto; margin-right: auto; }
        table.info-nota { max-width: 360px; margin: 0 auto; }
        @endif
    </style>
</head>
<body class="spk-rapat">
    @php
        $nota = $details->first();
    @endphp
    <div class="sheet">
        @include('partials.print-header', ['docTitle' => 'Daftar Kerja SPK'])

        {{-- Satu barcode untuk seluruh nota: scan sekali, semua item nota
             langsung terbuka di Monitoring Kasir. --}}
        <div class="center" style="margin: {{ $format === 'thermal' ? '0' : '6px 0 2px' }};">
            <div id="qr-spk-nota" style="display:inline-block"></div>
            <div style="font-size:10px; letter-spacing:0.5px; margin-top:{{ $format === 'thermal' ? '0' : '2px' }};">TRX{{ $nota->id_transaksi }}</div>
            <div style="font-size:{{ $format === 'thermal' ? '10px' : '9px' }}; color:var(--color-slate-500);">Scan: semua item nota</div>
        </div>

        <div class="divider"></div>

        <table class="table-compact info-nota info-titik">
            @if($format === 'thermal')
            <tr><td class="l">No. Nota</td><td class="t">:</td><td>{{ $nota->nomor_nota }}</td></tr>
            <tr><td class="l">Tanggal</td><td class="t">:</td><td>{{ \Carbon\Carbon::parse($nota->tgl_order)->format('d/m/Y H:i') }}</td></tr>
            <tr><td class="l">Konsumen</td><td class="t">:</td><td>{{ mb_strtoupper((string) ($nota->nama_konsumen)) }}</td></tr>
            <tr><td class="l">Jumlah Item</td><td class="t">:</td><td>{{ $details->count() }}</td></tr>
            <tr><td class="l">Status Bayar</td><td class="t">:</td><td>{{ strtoupper($statusBayarNota) }}</td></tr>
            @else
            <tr><td>No. Nota</td><td class="right">{{ $nota->nomor_nota }}</td></tr>
            <tr><td>Tanggal Order</td><td class="right">{{ \Carbon\Carbon::parse($nota->tgl_order)->format('d/m/Y H:i') }}</td></tr>
            <tr><td>Konsumen</td><td class="right">{{ mb_strtoupper((string) ($nota->nama_konsumen)) }}</td></tr>
            <tr><td>Jumlah Item</td><td class="right">{{ $details->count() }}</td></tr>
            <tr><td>Status Bayar</td><td class="right">{{ strtoupper($statusBayarNota) }}</td></tr>
            @endif
        </table>

        <div class="divider"></div>

        {{-- Isi daftar sengaja hanya: nama file/deskripsi, qty, status, dan
             keterangan desain (mis. "FILE SIAP CETAK - dari pelanggan").
             Produk, ukuran, dan finishing bisa dilihat setelah barcode
             discan/dibuka, jadi tidak dicetak di kertas. --}}
        @if($format === 'thermal')
            @foreach($details->values() as $i => $detail)
            <div class="item-daftar">
                <div class="nama"><span class="nama-file" title="{{ $detail->nama_file }}">{{ $i + 1 }}. {{ $detail->nama_file }}</span><span class="meta-inline"> &middot; qty {{ angka($detail->qty, 4) }} &middot; {{ $detail->status_spk }}@if($detail->status_urgent) (URGENT)@endif</span></div>
                @if(ket_ringkas($detail->catatan_produksi) !== '')
                <div class="meta">Ket: {{ ket_ringkas($detail->catatan_produksi) }}</div>
                @endif
            </div>
            @endforeach
        @else
            <table class="table-compact daftar-table">
                <thead>
                    <tr>
                        <th style="width:26px;">No</th>
                        <th style="width:64%;">Nama File / Deskripsi &middot; Qty &middot; Status</th>
                        <th>Keterangan Desain</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($details->values() as $i => $detail)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="nama-file" title="{{ $detail->nama_file }}">{{ $detail->nama_file }}<span class="meta-inline"> &middot; qty {{ angka($detail->qty, 4) }} &middot; {{ $detail->status_spk }}@if($detail->status_urgent) (URGENT)@endif</span></td>
                        <td>{{ ket_ringkas($detail->catatan_produksi) ?: '-' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="no-print">
        <button onclick="window.print()">Cetak Daftar SPK</button>
    </div>

    <script src="{{ asset('vendor/qrcode-generator/qrcode.min.js') }}"></script>
    <script>
        (function () {
            const el = document.getElementById('qr-spk-nota');
            if (!el) return;
            const qr = qrcode(0, 'M');
            qr.addData(@json(\App\Models\AppSetting::urlAkses() . '/kasir/bayar-form/' . $nota->id_transaksi));
            qr.make();
            el.innerHTML = qr.createSvgTag({ cellSize: {{ $format === 'thermal' ? 3 : 4 }}, margin: 2, scalable: true });
            const svg = el.querySelector('svg');
            if (svg) {
                svg.style.width = '{{ $format === 'thermal' ? 110 : 130 }}px';
                svg.style.height = '{{ $format === 'thermal' ? 110 : 130 }}px';
            }
        })();
    </script>
</body>
</html>
