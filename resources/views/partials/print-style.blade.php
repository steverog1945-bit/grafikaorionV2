{{--
    CSS bersama untuk semua dokumen print (nota, closing kas, SPK).

    Include sekali per halaman SETELAH variabel $format ('thermal',
    'continuous', atau ukuran A4/A5) sudah didefinisikan, karena
    beberapa nilai di sini berbeda per format.

    KETIKAAN YANG MENGATUR SELURUH BERKAS INI:

    1. Font = font stack OpenCode, bukan Inter. Alasan praktis, bukan
       sekadar selera: halaman print TIDAK memuat stylesheet Inter
       sama sekali (file Inter hanya di-<link> di layout aplikasi),
       jadi `Inter` di stack print selama ini tidak pernah ada -
       browser langsung jatuh ke Segoe UI atau Arial. Menulis Inter
       di sini hanya menipu. Stack di bawah adalah milik OpenCode persis.

    2. Bobot hanya 500 (dan 400 untuk isi). OpenCode tidak punya
       600 ke atas. Untuk thermal ada alasan teknis yang lebih
       penting, ada di catatan tabel di bawah.

    3. Warna diambil dari token OpenCode (lihat theme.css di
       packages/ui/src/styles/theme.css repo sst/opencode):
         teks utama var(--ink-900), teks sekunder var(--ink-600), teks tersier var(--color-slate-400),
         garis var(--line-200), aksen var(--color-indigo-600), sukses var(--color-emerald-600), kritis var(--color-amber-700).
       Sebelumnya dokumen cetak memakai indigo (var(--brand-accent-light)) dan abu-abu
       kebiruan yang tidak ada di palet itu sama sekali. Untuk dokumen
       yang keluar dari printer, warna yang tidak ada di palet berarti
       tinta yang tidak disengaja.

    4. Minimalis: garis putus-putus dihapus ( became hairline solid),
       badge status berbentuk pil diganti teks, dan kotak catatan
       berbingkai diganti satu garis pemisah. Semua itu dekorasi yang
       tidak membawa informasi - di struk yang sempit, garis putus
       hanya menambah titik-titik yang membuat bacaan terasa lebih berat.
--}}
<style>
    * { box-sizing: border-box; }

    body {
        font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        margin: 0;
        padding: {{ $format === 'thermal' ? '8px' : '16px' }};
        color: var(--ink-900);
        background: var(--color-white);
        font-size: {{ $format === 'thermal' ? '13px' : '12px' }};
        line-height: 1.5;
        {{-- THERMAL: halaman di layar DISAMPAI jadi selebar kertas (80mm),
             bukan selebar jendela browser. Gunanya: yang dilihat operator
             persis yang akan keluar dari printer, dan "Save as PDF" dari
             dialog cetak menghasilkan halaman selebar kertas - bukan A4
             dengan ruang kosong excessive. Lebar halaman saat CETAK diatur
             oleh aturan @page di bawah. --}}
        {{ $format === 'thermal' ? 'width: 80mm; margin: 0 auto;' : '' }}
    }

    @if($format === 'thermal')
    {{-- Font thermal: Consolas (monospace, kolom angka sejajar), cadangan Verdana. --}}
    body, .sheet, .sheet table, .sheet td, .sheet th, .sheet p, .sheet div, .sheet span {
        font-family: Consolas, Verdana, "Courier New", monospace !important;
    }
    {{-- Logo ratakan ke wadah. Tanpa ini, logo berbentuk banner lebar bisa
         mendorong .sheet melebihi lebar kertas walaupun body sudah 80mm. --}}
    .print-header img { max-width: 100%; }
    @endif

    @if($format === 'continuous')
    {{-- CONTINUOUS / DOT-MATRIX HANYA. Printer dot mencetak per titik dan
         tidak merender anti-alias seperti layar. Font sans kecil jadi
         patah-patah, jadi kertas sambung memakai monospace yang sudah
         teruji untuk dot-matrix, teks hitam pekat, dan garis solid.
         Thermal, A4, SPK, dan closing TIDAK terpengaruh. --}}
    body, .sheet, .sheet table, .sheet td, .sheet th, .sheet p, .sheet div, .sheet span {
        font-family: "Courier New", Consolas, "Lucida Console", monospace !important;
    }
    body {
        font-size: 13px;
        line-height: 1.35;
        color: var(--color-black);
    }
    .print-header h1 {
        font-size: 17px;
        font-weight: 700;
        letter-spacing: 0;
        color: var(--color-black);
    }
    .print-header .company-info,
    .print-header .doc-title {
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0;
        color: var(--color-black);
    }
    th {
        font-weight: 700;
        color: var(--color-black);
        border-bottom: 1px solid var(--color-black);
    }
    .divider { border-top: 1px solid var(--color-black); }
    .total-row td { font-weight: 700; font-size: 13px; color: var(--color-black); }
    @endif

    {{-- Lebar kertas. 'continuous' (kertas sambung / dot-matrix) memakai
         ukuran font yang SAMA dengan A4 di seluruh style ini - dua-duanya
         "bukan thermal", hanya lebar kertasnya berbeda. --}}
    .sheet {
        max-width: {{ $format === 'thermal' ? '80mm' : ($format === 'continuous' ? '240mm' : '480px') }};
        /* THERMAL: blok nota ditarik ke KIRI, bukan dipusatkan di halaman.

           Alasan (permintaan pemilik): printer thermal kadang kena error
           koneksi dan yang keluar hanya bagian kiri kertas. Kalau nota
           dipusatkan, bagian kiri yang tercetak bisa jadi memotong
           kepala struk - nama toko, nomor nota, dan item pertama - yaitu
           bagian yang justru paling dibutuhkan saat CETAK ULANG.

           Yang dipindah hanya LETAK bloknya. Isi di dalamnya tetap
           terpusat persis seperti sebelumnya (kepala dokumen center, tabel
           tetap kiri-kanan), jadi tidak ada yang berubah secara visual
           selain posisinya di halaman. Format lain (A4 / continuous)
           tetap dipusatkan. */
        margin: {{ $format === 'thermal' ? '0' : '0 auto' }};
    }

    /* ----------------------------------------------------------------------
       Kepala dokumen
       ---------------------------------------------------------------------- */
    .print-header { text-align: center; margin-bottom: {{ $format === 'thermal' ? '10px' : '14px' }}; }

    .print-header img {
        max-height: {{ $format === 'thermal' ? '28px' : '40px' }};
        margin-bottom: 6px;
        object-fit: contain;
    }

    /* 500, bukan 700/800. Nama perusahaan adalah satu-satunya hal yang
       harus terbaca pertama kali di struk, dan pada bobot 500 dengan
       ukuran 15px (thermal) / 17px (A4) itu sudah cukup menonjol
       tanpa tebal. */
    .print-header h1 {
        font-size: {{ $format === 'thermal' ? '15px' : '17px' }};
        margin: 0;
        font-weight: 500;
        letter-spacing: -0.01em;
        color: var(--ink-900);
    }

    .print-header .company-info {
        font-size: 11px;
        color: var(--ink-600);
        margin: 3px 0 0;
        line-height: 1.45;
    }

    /* Judul dokumen tidak lagi huruf besar dengan letter-spacing lebar.
       Di struk thermal itu menambah lebar tanpa menambah hierarki;
       hierarki di sini datang dari ukuran dan warna saja. */
    .print-header .doc-title {
        font-size: {{ $format === 'thermal' ? '11px' : '11.5px' }};
        color: var(--color-indigo-600);
        font-weight: 500;
        margin: 7px 0 0;
    }

    .center { text-align: center; }
    .sub { font-size: 11px; color: var(--ink-600); margin: 0 0 10px; }

    /* ----------------------------------------------------------------------
       Tabel

       CATATAN THERMAL YANG HARAP TIDAK DIABAIKAN.

       Printer thermal merender 1-bit: tidak ada anti-alias abu-abu
       seperti di layar, hanya penuh atau kosong per piksel. Kombinasi
       "font kecil + bobot tebal + letter-spacing" membuat tepi huruf
       pecah jadi titik-titik, bukan garis utuh - keluhan yang sudah
       pernah masuk.

       Solusinya bukan mempertebal, tapi MEMBESARKAN. Ukuran 13px
       dengan bobot 400 memberi tepi yang jauh lebih utuh daripada
       11px dengan bobot 600, dan hasilnya juga lebih mudah dibaca
       dari jarak jauh. Karena itu isi tabel thermal 13px dan header
       tabel 11px bobot 500 — bukan 9px bobot 700.
    ---------------------------------------------------------------------- */
    table {
        width: 100%;
        border-collapse: collapse;
        font-size: {{ $format === 'thermal' ? '13px' : '12px' }};
    }

    th, td { padding: {{ $format === 'thermal' ? '2.5px' : '3px' }} 4px; text-align: left; vertical-align: top; }

    th {
        border-bottom: 1px solid var(--line-200);
        font-size: {{ $format === 'thermal' ? '11px' : '10.5px' }};
        font-weight: 500;
        color: var(--ink-600);
    }

    td.right, th.right { text-align: right; }

    /* Garis pemisah. Garis putus-putus dihapus: pada printer thermal
       garis putus digambar ulang tiap beberapa piksel sehingga menjadi
       noise, bukan batas yang terbaca. */
    .divider { border-top: 1px solid var(--line-200); margin: {{ $format === 'thermal' ? '5px' : '7px' }} 0; }

    /* Varian rapat, tetap dipertahankan karena beberapa halaman
       memakainya untuk bagian tertentu saja. */
    .table-compact th, .table-compact td { padding: 2px 4px; }
    .divider-tight { margin: 4px 0; }

    .total-row td {
        font-weight: 500;
        font-size: {{ $format === 'thermal' ? '14px' : '13.5px' }};
        color: var(--ink-900);
    }

    @if($format === 'thermal')
    /* Pasangan label : nilai pada SPK thermal. Sengaja memakai pola yang
       sama dengan nota (td.l | td.t | nilai): label rata kiri, titik dua
       di kolom sempit, nilai mengikuti. Aturan ini hanya hadir di thermal,
       jadi A4/continuous tidak berubah. */
    .info-titik td.l { width: 30%; white-space: nowrap; }
    .info-titik td.t { width: 12px; text-align: center; }

    /* SPK thermal: baris lebih rapat. Kertas 80mm tiap milimeter berarti
       lebih banyak item yang muat. Sengaja discoped ke halaman yang
       memasang class .spk-rapat, jadi nota dan Jersey tidak ikut berubah.
       Sesuai permintaan operator: jarak vertikal nol, line-height lebih
       kecil, dan semua ukuran huruf turun 1px dari ukuran thermal biasa. */
    body.spk-rapat { line-height: 1.2; font-size: 12px; }
    body.spk-rapat th,
    body.spk-rapat td { padding: 1.5px 4px; }
    body.spk-rapat table,
    body.spk-rapat td { font-size: 12px; }
    body.spk-rapat th { font-size: 10px; }
    body.spk-rapat p { margin: 0; }
    body.spk-rapat .print-header { margin-bottom: 0; }
    body.spk-rapat .print-header img { margin-bottom: 0; }
    body.spk-rapat .print-header h1 { font-size: 14px; }
    body.spk-rapat .print-header .company-info { margin-top: 0; line-height: 1.15; font-size: 10px; }
    body.spk-rapat .print-header .doc-title { margin-top: 0; font-size: 10px; }
    body.spk-rapat .status-badge { font-size: 10px; }
    body.spk-rapat .divider { margin: 0; }
    body.spk-rapat .catatan { padding-top: 4px; margin-top: 0; line-height: 1.2; font-size: 10px; }

    /* Identitas kerja SPK thermal. Nama file berdiri sebagai judul, produk dan
       luas hasil hitung mengikuti sebagai baris pendek. Ukuran p x l yang
       diketik operator sengaja tidak dipakai di sini. */
    body.spk-rapat .identitas-kerja {
        border-left: 2px solid currentColor;
        padding-left: 6px;
        margin: 0 0 2px;
        line-height: 1.2;
    }
    body.spk-rapat .identitas-kerja .judul {
        display: block;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 12px;
        font-weight: 500;
        color: var(--ink-900);
    }
    body.spk-rapat .identitas-kerja .baris {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 6px;
        font-size: 10px;
        line-height: 1.15;
    }
    body.spk-rapat .identitas-kerja .label { color: var(--ink-600); white-space: nowrap; }
    body.spk-rapat .identitas-kerja .nilai { color: var(--ink-900); text-align: right; word-break: break-word; }
    @endif

    /* Badge status. Sebelumnya pil berwarna; sekarang teks biasa
       dengan warna status. Bentuk pil tidak menambah informasi apa pun
       pada kertas, dan menambah tinggi baris pada struk sempit. */
    .status-badge {
        display: inline;
        padding: 0;
        border-radius: 0;
        background: none;
        color: var(--ink-900);
        font-weight: 500;
        font-size: 11px;
    }
    .status-badge[data-status="success"] { color: var(--color-emerald-600); }
    .status-badge[data-status="critical"] { color: var(--color-amber-700); }
    .status-badge[data-status="info"] { color: var(--color-indigo-600); }

    /* Catatan. Bingkai putus-putus + latar diganti satu garis pemisah
       di atas: isi catatan tetap terbaca, tapi tidak menambah kotak
       yang harus dicetak. */
    .catatan {
        border-top: 1px solid var(--line-200);
        padding: {{ $format === 'thermal' ? '6px' : '8px' }} 0 0;
        margin-top: {{ $format === 'thermal' ? '6px' : '8px' }};
        font-size: 11px;
        color: var(--ink-600);
    }

    .signature { display: flex; justify-content: space-between; margin-top: {{ $format === 'thermal' ? '24px' : '32px' }}; }
    .signature div { text-align: center; width: 45%; }
    .signature .line {
        border-top: 1px solid var(--color-slate-400);
        margin-top: {{ $format === 'thermal' ? '28px' : '36px' }};
        padding-top: 5px;
        font-size: 11px;
        color: var(--ink-600);
    }

    .selisih-negatif { color: var(--color-amber-700); }
    .selisih-positif { color: var(--color-emerald-600); }

    /* Catatan kaki memakai var(--ink-600), bukan var(--color-slate-400). Yang kedua hanya
       berkontras 2,3:1 terhadap putih - di layar masih terbaca, tapi di
       printer yang sering menghasilkan abu-abu tipis, teks seperti itu
       hilang. */
    .footer-note {
        text-align: center;
        font-size: 11px;
        color: var(--ink-600);
        margin-top: 8px;
    }

    /* ----------------------------------------------------------------------
       Tombol cetak (tidak ikut tercetak)
       ---------------------------------------------------------------------- */
    .no-print { text-align: center; margin-top: 20px; }

    .no-print button {
        padding: 8px 20px;
        font-family: inherit;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        /* Tombol utama OpenCode: var(--ink-900), bukan indigo. */
        background: var(--ink-900);
        color: var(--paper);
        border: none;
        border-radius: 6px;
    }
    .no-print button:hover { background: var(--color-black); }

    @media print {
        .no-print { display: none !important; }
        body { padding: 0; }
        {{-- THERMAL: halaman cetak = ukuran kertasnya sendiri (80mm), margin nol.

             PENTING UNTUK FIREFOX: `size: 80mm auto` TIDAK valid menurut
             grammar @page. Gecko hanya menerima `auto`, satu/<dua> <length>,
             atau <page-size> + orientasi; mencampur <length> dengan `auto`
             membuat seluruh deklarasi dibuang. Akibatnya Firefox mengirim
             job cetak memakai kertas default printer (A4), dan kertas yang
             keluar salah. Itu yang terjadi di PC kasir ORIONGRAFIKA03.

             Karena itu deklarasi VALID ditulis lebih dulu sebagai fallback:
             80mm lebar, 200mm tinggi (cukup untuk struk satu lembar). Lalu
             `80mm auto` tetap dicoba untuk browser yang menerimanya, supaya
             kertas kontinu tidak ikut ter-feed sampai 200mm. --}}
        {{-- CONTINUOUS: 240mm lebar x 140mm tinggi sudah landscape. Kata
             `landscape` sengaja ikut ditulis supaya driver dot-matrix yang
             mengabaikan urutan dimensi tetap menerima orientasi landscape. --}}
        @page {
            size: {{ $format === 'thermal' ? '80mm 200mm' : ($format === 'continuous' ? '240mm 140mm landscape' : 'auto') }};
            margin: 0;
        }
        @if($format === 'thermal')
        {{-- Progressive enhancement. Firefox mengabaikan aturan ini karena
             tidak valid; fallback 80mm x 200mm di atas yang dipakai. --}}
        @page {
            size: 80mm auto;
        }
        @endif
    }
</style>

{{-- THERMAL: langsung buka dialog cetak begitu halaman selesai dimuat.

     Tanpa preview: operator buka halaman cetak, dialognya sudah muncul,
     jadi cukup menekan Enter (atau pilih printer + Print). Tujuannya
     memperpendek jalan dari "buka nota -> klik cetak -> pilih printer ->
     print" menjadi "buka nota -> Enter".

     Delay 300ms supaya logo/gambar sempat selesai dimuat - kalau langsung
     dipanggil, logo bisa belum tampil di kertas. --}}
@if($format === 'thermal')
<script>
    window.addEventListener('load', function () {
        // Hanya kalau halaman ini dibuka langsung (bukan di dalam iframe).
        // Pratinjau nota di Pengaturan Aplikasi memakai iframe - kalau
        // auto-cetak ikut jalan di sana, membuka Pengaturan Aplikasi akan
        // memunculkan dialog cetak yang tidak diminta, dan dialog itu
        // memblokir halaman sampai ditutup.
        if (window.top !== window.self) return;
        setTimeout(function () { window.print(); }, 300);
    });
</script>
@endif
