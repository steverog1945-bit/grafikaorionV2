<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Selesai SPK #{{ $detail->id_detail }}</title>
    @include('partials.print-style')
    <style>
        /* Stempel status: satu-satunya elemen besar di lembar ini. Dicetak
           hitam-putih, jadi bentuknya garis tebal - bukan warna. */
        .stempel-selesai {
            margin: 4px 0 6px;
            padding: 3px 8px;
            border: 2px solid currentColor;
            text-align: center;
            font-size: 15px;
            font-weight: 600;
            letter-spacing: 2px;
        }

        .bahan-list { list-style: none; margin: 0; padding: 0; }
        .bahan-list li {
            display: flex;
            justify-content: space-between;
            gap: 6px;
            padding: 2px 0;
            border-bottom: 1px dotted currentColor;
            font-size: 11px;
        }
        .bahan-list li:last-child { border-bottom: 0; }
        .bahan-list .qty { white-space: nowrap; }
        .bahan-list .nama { overflow-wrap: anywhere; }

        .keterangan-cetak {
            margin: 0;
            font-size: 10px;
            color: currentColor;
            line-height: 1.35;
        }

        /* print-style memakai token tema yang tidak dimuat di halaman cetak
           mandiri, jadi garis tanda tangan harus diberi warna nyata di sini. */
        .signature .line { border-top: 1px solid currentColor; }
    </style>
</head>
<body class="{{ $format === 'thermal' ? 'spk-rapat' : '' }}">
    <div class="sheet">
        @include('partials.print-header', ['docTitle' => 'Bukti Penyelesaian SPK'])

        <div class="stempel-selesai">SELESAI</div>

        @php
            $luas = ((float) $detail->p_ukuran * (float) $detail->l_ukuran / 10000) * (float) $detail->qty;
            $qtyCetak = $detail->qty_cetak ?? $detail->qty;
        @endphp

        <table class="info-titik">
            <tr><td class="l">No. SPK</td><td class="t">:</td><td>#{{ $detail->id_detail }}</td></tr>
            <tr><td class="l">No. Nota</td><td class="t">:</td><td>{{ $detail->nomor_nota }}</td></tr>
            <tr><td class="l">Selesai</td><td class="t">:</td><td>{{ \Carbon\Carbon::parse($waktuSelesai)->format('d/m/Y H:i') }}</td></tr>
            <tr><td class="l">Operator</td><td class="t">:</td><td>{{ $operatorSelesai ?: '-' }}</td></tr>
            <tr><td class="l">Konsumen</td><td class="t">:</td><td>{{ mb_strtoupper((string) $detail->nama_konsumen) }}</td></tr>
            <tr><td class="l">Divisi/Mesin</td><td class="t">:</td><td>{{ $detail->divisi ?? '-' }}</td></tr>
        </table>

        <div class="divider"></div>

        <div class="identitas-kerja">
            <div class="judul" title="{{ $detail->nama_file }}">{{ $detail->nama_file }}</div>
            <div class="baris"><span class="label">Produk</span><span class="nilai">{{ $detail->nama_produk }}</span></div>
            @if($detail->metode_hitung === 'ukuran')
            <div class="baris"><span class="label">Luas hitung</span><span class="nilai">{{ angka($luas, 2) }} m&sup2;</span></div>
            @endif
            <div class="baris"><span class="label">Qty order / cetak</span><span class="nilai">{{ angka($detail->qty, 4) }} / {{ angka($qtyCetak, 4) }}</span></div>
        </div>

        <div class="divider"></div>

        <div style="font-weight:500; font-size:11px;">Bahan terpakai</div>
        @if($bahan->isEmpty())
            <div class="sub" style="margin:2px 0 0;">Tidak ada bahan tercatat.</div>
        @else
            <ul class="bahan-list">
                @foreach($bahan as $b)
                <li>
                    <span class="nama">{{ $b->nama_bahan }}{{ $b->is_tinta ? ' (tinta)' : '' }}</span>
                    <span class="qty">{{ angka($b->qty_pakai, 4) }} {{ $b->satuan_stok }}</span>
                </li>
                @endforeach
            </ul>
        @endif

        <div class="divider"></div>

        <p class="center" style="margin:0;">
            QC: <span class="status-badge">{{ $qc ? $qc->hasil . ' (' . $qc->qty_lolos . ' lolos' . ((int) $qc->qty_reject > 0 ? ', ' . $qc->qty_reject . ' reject' : '') . ')' : 'Belum diperiksa' }}</span><br>
            Status SPK: <span class="status-badge">SELESAI</span>
        </p>

        @if(ket_ringkas($detail->catatan_produksi) !== '')
        <div class="catatan">
            <strong>Catatan Produksi:</strong><br>
            {{ ket_ringkas($detail->catatan_produksi) }}
        </div>
        @endif

        <div class="divider"></div>

        <p class="keterangan-cetak">
            Dicetak: {{ now()->format('d/m/Y H:i') }} oleh {{ optional(auth()->user())->username ?: '-' }}<br>
            Bukti penyelesaian produksi - bukan nota atau surat jalan.
        </p>

        <div class="signature">
            <div>
                <div class="line">Diserahkan Produksi</div>
            </div>
            <div>
                <div class="line">Diterima QC / Collecting</div>
            </div>
        </div>
    </div>

    <div class="no-print">
        <button onclick="window.print()">🖨️ Cetak</button>
    </div>
</body>
</html>
