@php
    // Nilai yang sedang aktif. Sumbernya query string, jadi pilihan kertas
    // bisa di-bookmark dan dibuka ulang persis seperti terakhir dipakai.
    $opsiKertas = \App\Support\OpsiCetak::kodeKertas(request()->query('kertas'));
    $opsiOrientasi = \App\Support\OpsiCetak::orientasi(request()->query('orientasi'));
    $opsiMargin = \App\Support\OpsiCetak::marginKode(request()->query('margin'));
    $opsiSkala = \App\Support\OpsiCetak::skala(request()->query('skala'));
    $opsiHemat = \App\Support\OpsiCetak::hemat(request()->query('hemat'));
@endphp
<div class="print-toolbar no-print" role="group" aria-label="Pengaturan cetak">
    <label for="spk-kertas">
        Kertas
        <select id="spk-kertas" data-opsi="kertas">
            @foreach(\App\Support\OpsiCetak::KERTAS as $kode => $info)
                <option value="{{ $kode }}" @selected($kode === $opsiKertas)>{{ $info['label'] }}</option>
            @endforeach
        </select>
    </label>

    <label for="spk-orientasi">
        Orientasi
        <select id="spk-orientasi" data-opsi="orientasi">
            <option value="portrait" @selected($opsiOrientasi === 'portrait')>Tegak (portrait)</option>
            <option value="landscape" @selected($opsiOrientasi === 'landscape')>Mendatar (landscape)</option>
        </select>
    </label>

    <label for="spk-margin">
        Margin
        <select id="spk-margin" data-opsi="margin">
            <option value="sempit" @selected($opsiMargin === 'sempit')>Sempit (6 mm)</option>
            <option value="normal" @selected($opsiMargin === 'normal')>Normal (10 mm)</option>
            <option value="lebar" @selected($opsiMargin === 'lebar')>Lebar (16 mm)</option>
        </select>
    </label>

    <label for="spk-skala">
        Skala
        <select id="spk-skala" data-opsi="skala">
            @foreach([100, 95, 90, 85, 80, 75, 70] as $persen)
                <option value="{{ $persen }}" @selected($persen === $opsiSkala)>{{ $persen }}%</option>
            @endforeach
        </select>
    </label>

    <label for="spk-hemat" style="flex-direction: row; align-items: center; gap: 6px; padding-bottom: 5px;">
        <input type="checkbox" id="spk-hemat" data-opsi="hemat" @checked($opsiHemat)>
        Hemat tinta
    </label>

    <div class="print-aksi">
        <button type="button" class="tombol-cetak" onclick="window.print()">Cetak</button>
        <a href="{{ url()->current() }}">Reset</a>
    </div>
</div>
<p class="print-catatan no-print">
    Di dialog cetak, pilih ukuran kertas yang sama dengan pilihan di atas dan matikan
    <strong>Fit to page / Sesuaikan ke halaman</strong> supaya gambar acuan tidak mengecil.
</p>

<script>
    // Pengaturan diterapkan langsung tanpa memuat ulang halaman: aturan @page
    // dan kelas lebar pratinjau diganti di tempat, jadi operator bisa mencoba
    // beberapa ukuran kertas lalu menekan Cetak sekali. Tanpa JavaScript,
    // pilihan tetap tersimpan lewat query string saat halaman dibuka ulang.
    (function () {
        var KERTAS = {
            a4: 'A4',
            a5: 'A5',
            f4: '215mm 330mm',
            letter: 'Letter'
        };
        var MARGIN = { sempit: '6mm', normal: '10mm', lebar: '16mm' };
        var sheet = document.getElementById('spk-sheet');
        var gaya = document.getElementById('spk-page-opsi');
        if (!sheet || !gaya) { return; }

        function baca() {
            var nilai = {};
            document.querySelectorAll('[data-opsi]').forEach(function (el) {
                nilai[el.dataset.opsi] = el.type === 'checkbox' ? el.checked : el.value;
            });
            return nilai;
        }

        function terapkan() {
            var o = baca();
            var ukuran = KERTAS[o.kertas] || 'A4';
            var margin = MARGIN[o.margin] || '10mm';
            var landscape = o.orientasi === 'landscape';
            var skala = Math.max(70, Math.min(100, parseInt(o.skala, 10) || 100));

            // Ukuran khusus ("215mm 330mm") tidak menerima kata kunci
            // orientation; dimensinya ditukar sendiri saat landscape.
            var aturanUkuran;
            if (ukuran.indexOf(' ') !== -1) {
                var bagian = ukuran.split(' ');
                aturanUkuran = landscape ? bagian[1] + ' ' + bagian[0] : ukuran;
            } else {
                aturanUkuran = ukuran + ' ' + (landscape ? 'landscape' : 'portrait');
            }

            var css = '@page { size: ' + aturanUkuran + '; margin: ' + margin + '; }';
            if (skala < 100) {
                css += '\n@media print { #spk-sheet { zoom: ' + (skala / 100) + '; } }';
            }
            gaya.textContent = css;

            sheet.classList.remove('kertas-a4', 'kertas-a5', 'kertas-f4', 'kertas-letter');
            sheet.classList.add('kertas-' + (KERTAS[o.kertas] ? o.kertas : 'a4'));
            sheet.classList.toggle('orientasi-landscape', landscape);
            sheet.classList.toggle('hemat-tinta', !!o.hemat);
        }

        document.querySelectorAll('[data-opsi]').forEach(function (el) {
            el.addEventListener('change', terapkan);
        });

        terapkan();
    })();
</script>
