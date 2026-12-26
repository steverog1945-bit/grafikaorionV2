{{--
    Sumber tunggal tubuh SPK Percetakan. Dipakai oleh:
    - spk.print       (satu item/id_detail per dokumen)
    - spk.print-semua (semua item aktif dalam satu nota)
    Variabel wajib: $detail, $finishingItems, $format, $statusBayarCetak.
--}}
    <div class="sheet">
        @include('partials.print-header', ['docTitle' => 'Surat Perintah Kerja (SPK)'])

        <table class="info-titik">
            @if($format === 'thermal')
            <tr><td class="l">No. SPK</td><td class="t">:</td><td>#{{ $detail->id_detail }}</td></tr>
            <tr><td class="l">No. Nota</td><td class="t">:</td><td>{{ $detail->nomor_nota }}</td></tr>
            <tr><td class="l">Tanggal</td><td class="t">:</td><td>{{ \Carbon\Carbon::parse($detail->tgl_order)->format('d/m/Y H:i') }}</td></tr>
            <tr><td class="l">Konsumen</td><td class="t">:</td><td>{{ mb_strtoupper((string) ($detail->nama_konsumen)) }}</td></tr>
            <tr><td class="l">Divisi/Mesin</td><td class="t">:</td><td>{{ $detail->divisi ?? '-' }}</td></tr>
            @else
            <tr><td>No. SPK</td><td class="right">#{{ $detail->id_detail }}</td></tr>
            <tr><td>No. Nota</td><td class="right">{{ $detail->nomor_nota }}</td></tr>
            <tr><td>Tanggal Order</td><td class="right">{{ \Carbon\Carbon::parse($detail->tgl_order)->format('d/m/Y H:i') }}</td></tr>
            <tr><td>Konsumen</td><td class="right">{{ mb_strtoupper((string) ($detail->nama_konsumen)) }}</td></tr>
            <tr><td>Divisi/Mesin</td><td class="right">{{ $detail->divisi ?? '-' }}</td></tr>
            @endif
        </table>

        <div class="divider"></div>

        @if($format === 'thermal')
        {{-- Ukuran yang ditampilkan adalah luas hasil hitung (m2), bukan
             panjang x lebar mentah yang diketik operator. Baris lama belum
             punya qty_hitung, jadi dihitung ulang dari ukuran tersimpan. --}}
        @php
            $luasCetak = (float) ($detail->qty_hitung ?? 0);
            if ($luasCetak <= 0) {
                $luasCetak = ((float) $detail->p_ukuran * (float) $detail->l_ukuran / 10000) * (float) $detail->qty;
            }
        @endphp
        <div class="identitas-kerja">
            <div class="judul" title="{{ $detail->nama_file }}">{{ $detail->nama_file }}</div>
            <div class="baris"><span class="label">Produk</span><span class="nilai">{{ $detail->nama_produk }}</span></div>
            @if($detail->metode_hitung === 'ukuran')
            <div class="baris"><span class="label">Luas hitung</span><span class="nilai">{{ angka($luasCetak, 2) }} m&sup2;</span></div>
            @endif
            <div class="baris"><span class="label">Qty order / cetak</span><span class="nilai">{{ angka($detail->qty, 4) }} / {{ $detail->qty_cetak ?? '-' }}</span></div>
        </div>
        @else
        <table class="info-titik">
            <tr><td>Nama File</td><td class="right">{{ $detail->nama_file }}</td></tr>
            <tr><td>Produk</td><td class="right">{{ $detail->nama_produk }}</td></tr>
            @if($detail->metode_hitung === 'ukuran')
            <tr><td>Ukuran</td><td class="right">{{ angka($detail->p_ukuran, 4) }} x {{ angka($detail->l_ukuran, 4) }} cm</td></tr>
            @endif
            <tr><td>Qty Order</td><td class="right">{{ angka($detail->qty, 4) }}</td></tr>
            <tr><td>Qty Cetak</td><td class="right">{{ $detail->qty_cetak ?? '-' }}</td></tr>
        </table>
        @endif

        <table class="info-titik">
            @foreach($finishingItems as $fin)
            @php $rincianFin = \App\Services\FinishingItemService::rincianTeks($fin); @endphp
            <tr><td colspan="{{ $format === 'thermal' ? 3 : 2 }}" style="font-weight:500; padding-top:6px;">Finishing: {{ $fin->nama_finishing }} ({{ $fin->status_finishing }})@if($rincianFin !== '') &middot; {{ $rincianFin }}@endif{{ $fin->catatan ? ' - ' . $fin->catatan : '' }}</td></tr>
            @endforeach
            @if($finishingItems->isEmpty() && ($detail->nama_finishing ?? null))
            <tr><td colspan="{{ $format === 'thermal' ? 3 : 2 }}" style="font-weight:500; padding-top:6px;">Finishing: {{ $detail->nama_finishing }}</td></tr>
            @endif
            @if($detail->status_urgent)
            {{-- Tanda urgent dipindah dari "*** TEBAL ***" ke warna kritis
                 OpenCode (var(--color-amber-700)). Pada dokumen yang ditempel di mesin,
                 warna lebih cepat tertangkap daripada huruf tebal, dan
                 tidak perlu tanda bintang yang menambah lebar. --}}
            <tr><td colspan="{{ $format === 'thermal' ? 3 : 2 }}" class="{{ $format === 'thermal' ? '' : 'right' }}" style="font-weight:500; color:var(--color-amber-700);">URGENT</td></tr>
            @endif
        </table>

        <div class="divider"></div>

        <p class="center">
            Status: <span class="status-badge">{{ strtoupper($detail->status_spk) }}</span><br>
            Status Bayar: <span class="status-badge">{{ strtoupper($statusBayarCetak) }}</span>
        </p>

        {{-- Barcode Code128 berisi "TRX" + id_transaksi (BUKAN id_detail/
             nomor_nota) - begitu discan di Monitoring Kasir, kode ini
             langsung membawa kasir ke halaman Bayar transaksi terkait
             (route kasir.bayarForm sudah menerima id_transaksi apa adanya,
             tidak perlu endpoint pencarian baru). Dirender client-side
             (JsBarcode) supaya tidak perlu tambahan library PHP baru di
             composer. --}}
        <div class="center" style="margin: {{ $format === 'thermal' ? '0' : '8px 0' }}; text-align:center;">
            <div id="qr-spk-{{ $detail->id_detail }}" style="display:inline-block"></div>
            {{-- Kode ini dibaca scanner atau diketik ulang manual, jadi
             spacing-nya bukan dekorasi. Diturunkan dari 1px ke 0.5px:
             pada label sepanjang 10px, 1px sudah cukup untuk
             membuat huruf bersenggolan. --}}
            <div style="font-size:10px; letter-spacing:0.5px; margin-top:{{ $format === 'thermal' ? '0' : '2px' }};">TRX{{ $detail->id_transaksi }}</div>
            <div style="font-size:{{ $format === 'thermal' ? '10px' : '9px' }}; color:var(--color-slate-500);">Scan dengan kamera HP untuk membuka pembayaran</div>
        </div>

        @if(ket_ringkas($detail->catatan_produksi) !== '')
        <div class="catatan">
            <strong>Catatan Produksi:</strong><br>
            {{ ket_ringkas($detail->catatan_produksi) }}
        </div>
        @endif

        @if($format !== 'thermal')
        <div class="signature">
            <div>
                <div class="line">Diambil Oleh</div>
            </div>
            <div>
                <div class="line">Diperiksa Oleh</div>
            </div>
        </div>
        @endif
    </div>
