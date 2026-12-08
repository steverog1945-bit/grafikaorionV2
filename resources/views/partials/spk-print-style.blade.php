<link rel="stylesheet" href="{{ asset('vendor/fonts/inter.css') }}">
@php
    // Pilihan kertas datang dari toolbar cetak (?kertas=...&orientasi=...&margin=...&skala=...).
    // Default A4 portrait, margin 10mm, skala 100%.
    $cetakKertas = \App\Support\OpsiCetak::kodeKertas(request()->query('kertas'));
    $cetakOrientasi = \App\Support\OpsiCetak::orientasi(request()->query('orientasi'));
    $cetakMarginKode = \App\Support\OpsiCetak::marginKode(request()->query('margin'));
    $cetakMargin = \App\Support\OpsiCetak::margin($cetakMarginKode);
    $cetakSkala = \App\Support\OpsiCetak::skala(request()->query('skala'));
@endphp
{{-- Halaman cetak ini berdiri sendiri: tidak memakai layouts/app.blade.php
     yang biasanya menyuntikkan token warna. Tanpa blok ini semua
     var(--ink-900) / var(--line-200) kosong, sehingga kepala dokumen tidak
     berlatar gelap dan garis tabel hilang. Partial yang sama dipakai halaman
     publik untuk masalah yang persis sama. --}}
@include('publik.partials.theme-vars')
<style>
    /* ==========================================================================
       GAYA CETAK SPK - dipakai bersama

       Bedanya dari partials/print-style.blade.php: ini bukan strukthermal
       atau nota, tapi dokumen kerja internal yang Tempel di mesin dan
       dibaca operator produksi. Jadi tetap perlu padat dan jelas, tapi
       tidak perlu countdown ke kertas.

       Yang diubah dari versi lama, dan alasannya:

       - Gradient ungu di topbar diganti var(--ink-900) pekat. OpenCode tidak
         memakai gradient; warna solid gelapnya justru lebih terbaca
         di printer dan memakai tinta jauh lebih sedikit.
       - Bobot 800 -> 500 di semua tempat. Di dokumen ini teks dibaca
         sambil berdiri di depan mesin, bukan di meja; 800 hanya menambah
         bobot yang tidak dibutuhkan. Kerapian datang dari jarak dan
         ukuran, bukan dari tebal.
       - Huruf besar + letter-spacing lebar dibuang. Di slip yang
         dipakai sambil bekerja, huruf besar justru memperlambat.
       - Garis warna 4px di kiri judul bagian dibuang. Itu dekorasi yang
         tidak membawa informasi; judul sudah jelas dari posisinya.
       - Bingkai putus-putus di sekitar gambar diganti garis solid
         satu piksel, supaya tidak tertukar dengan gambar itu sendiri.
       - Semua warna dari token OpenCode: var(--ink-900) teks utama, var(--ink-600)
         sekunder, var(--ink-600) tersier, var(--neutral-100) latar, var(--line-200) garis,
         var(--color-indigo-600) aksen, var(--color-emerald-600) sukses, var(--color-amber-700) kritis, var(--color-amber-500)
         peringatan.
       ========================================================================== */
    * { box-sizing: border-box; }

    /* ----------------------------------------------------------------------
       Halaman cetak
       ----------------------------------------------------------------------
       Sebelumnya partial ini TIDAK punya aturan @page sama sekali, jadi
       ukuran kertas ditentukan peramban. Di kertas A5 (128-138mm area
       tercetak) tabel 7 kolom memakai layout otomatis, melebar melebihi
       kertas, lalu sisi kanan (Kerah / Keterangan) terpotong.

       Sekarang ukuran kertas dipilih operator di toolbar dan ditulis di
       sini, dan tabel memakai layout tetap supaya lebarnya tidak bisa
       melebihi area cetak. */
</style>
<style id="spk-page-opsi">{!! \App\Support\OpsiCetak::aturanHalaman($cetakKertas, $cetakOrientasi, $cetakMarginKode) !!}</style>
<style id="spk-gaya-utama">
    body {
        /* Inter: huruf yang sama dengan layar aplikasi, dilayani dari server sendiri. */
        font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        font-size: 13px;
        line-height: 1.45;
        margin: 0;
        padding: 20px;
        color: var(--ink-900);
        background: var(--neutral-100);
    }

    .sheet {
        max-width: 760px;
        margin: 0 auto;
        background: var(--color-white);
        border: 1px solid var(--line-200);
        border-radius: 8px;
        overflow: hidden;
    }

    /* Pratinjau di layar memakai lebar kertas yang dipilih, supaya operator
       melihat bagian mana yang sempit/terpotong SEBELUM menekan Cetak. */
    .sheet.kertas-a4 { max-width: 210mm; }
    .sheet.kertas-a5 { max-width: 148mm; }
    .sheet.kertas-f4 { max-width: 215mm; }
    .sheet.kertas-letter { max-width: 216mm; }

    /* Pratinjau mendatar: lebar kertas bertukar dengan tingginya. Tanpa
       aturan ini lembar tetap selebar potret padahal @page sudah landscape,
       sehingga operator melihat separuh kanan kertas kosong dan mengira
       isinya terpotong. */
    .sheet.kertas-a4.orientasi-landscape { max-width: 297mm; }
    .sheet.kertas-a5.orientasi-landscape { max-width: 210mm; }
    .sheet.kertas-f4.orientasi-landscape { max-width: 330mm; }
    .sheet.kertas-letter.orientasi-landscape { max-width: 279mm; }

    /* Hemat tinta: kepala dokumen dicetak putih dengan teks gelap, bukan blok
       gelap selebar kertas. Berguna untuk printer toner dan cetak A5. */
    .sheet.hemat-tinta .topbar {
        background: var(--color-white);
        color: var(--ink-900);
        border-bottom: 1px solid var(--line-200);
    }
    .sheet.hemat-tinta .topbar .brand strong { color: var(--ink-900); }
    .sheet.hemat-tinta .topbar .brand span,
    .sheet.hemat-tinta .topbar .doc-label { color: var(--ink-600); }

    /* ----------------------------------------------------------------------
       Kepala
       ---------------------------------------------------------------------- */
    .topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        background: var(--ink-900);
        color: var(--paper);
    }
    .topbar .brand { display: flex; align-items: center; gap: 10px; }
    .topbar .brand img { height: 26px; object-fit: contain; background: var(--color-white); border-radius: 4px; padding: 2px; }
    .topbar .brand strong { display: block; font-size: 13px; font-weight: 500; letter-spacing: -0.01em; }
    .topbar .brand span { display: block; font-size: 13px; color: var(--ink-600); }

    .topbar .doc-badge { text-align: right; }
    /* Pil hilang. Label dokumen jadi teks biasa: bentuk pil tidak
       membawa informasi apa pun, dan menambah tinggi baris. */
    .topbar .doc-label {
        display: block; font-size: 13px; font-weight: 500; color: var(--ink-600);
    }
    .topbar .doc-code { display: block; margin-top: 3px; font-size: 13px; font-weight: 500; }

    /* ----------------------------------------------------------------------
       Blok utama: gambar desain di kiri, data di kanan
       ---------------------------------------------------------------------- */
    .hero { display: flex; gap: 18px; padding: 18px 20px; border-bottom: 1px solid var(--line-200); align-items: flex-start; }

    .hero-thumb {
        flex: 0 0 auto;
        min-width: 160px;
        min-height: 160px;
        max-width: 320px;
        max-height: 320px;
        border-radius: 6px;
        overflow: hidden;
        background: var(--neutral-100);
        border: 1px solid var(--line-200);
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .hero-thumb img { display: block; max-width: 320px; max-height: 320px; width: auto; height: auto; }

    /* Pratinjau: gambar desain adalah acuan kerja operator, jadi diberi
       porsi lebih besar daripada teks di sebelahnya. */
    .hero .hero-thumb { width: 46%; min-width: 0; max-width: 46%; max-height: none; }
    .hero-thumb .placeholder { color: var(--ink-600); font-size: 13px; text-align: center; padding: 0 12px; }
    /* Seragamkan font: elemen kecil bawaan browser di placeholder berkas
       (CDR/AI/EPS) ikut 13px, sama dengan seluruh isi SPK. */
    .hero-thumb .placeholder strong,
    .hero-thumb .placeholder small { font-size: 13px; }

    .hero-info { flex: 1; min-width: 0; }
    .hero-info h1 { margin: 0 0 4px; font-size: 13px; font-weight: 500; color: var(--ink-900); letter-spacing: -0.01em; }
    .hero-info .sub { margin: 0 0 14px; font-size: 13px; color: var(--ink-600); }

    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px; }
    /* Label field: 9px uppercase + 800 adalah pola yang paling sering
       membuat tabel terasa berat. Diganti 10px normal dengan warna
       tersier - tetap berbeda dari isinya, tapi tidak berteriak. */
    .info-grid .item span { display: block; font-size: 13px; color: var(--ink-600); margin-bottom: 2px; }
    .info-grid .item strong { font-size: 13px; font-weight: 500; color: var(--ink-900); }
    .info-grid .item strong.accent { color: var(--color-indigo-600); font-size: 13px; }
    /* Keterangan peran di dalam nilai (mis. "Administrator" setelah nama
       desainer). Bobot 400 supaya tidak ikut dibaca sebagai bagian dari
       nama, dan warnanya sama dengan label - keduanya properties. */
    .info-grid .item strong .info-catatan { font-weight: 400; color: var(--ink-600); }

    /* Blok kode QR di bawah tabel bahan. Terpusat, tanpa bingkai. */
    .kode-blok { margin: 8px 0; text-align: center; }
    .kode-qr { display: inline-block; }
    /* Kode transaksi dibaca scanner atau diketik ulang manual, jadi
       spacing-nya bukan dekorasi. 0.5px, bukan 1px - pada label 10px,
       1px sudah cukup untuk membuat huruf bersenggolan. */
    .kode-trx { font-size: 13px; letter-spacing: 0.5px; margin-top: 2px; color: var(--ink-900); }
    .scan-caption { font-size: 13px; color: var(--ink-600); }

    /* Catatan produksi */
    .keterangan-box { margin: 14px 20px 0; padding: 10px 0 0; border-top: 1px solid var(--line-200); }
    .keterangan-box p { margin: 0 0 3px; font-size: 13px; color: var(--ink-600); }
    .keterangan-box pre { margin: 0; font-family: inherit; font-size: 13px; white-space: pre-wrap; color: var(--ink-900); line-height: 1.6; }

    /* ----------------------------------------------------------------------
       Bagian
       ---------------------------------------------------------------------- */
    .section { padding: 16px 20px 4px; }

    /* Garis warna di kiri judul dihapus - dekorasi tanpa informasi. */
    .section-title {
        margin: 0 0 10px;
        font-size: 13px;
        font-weight: 500;
        color: var(--ink-900);
    }
    .section-title::before { content: none; }
    .section-title .note { font-size: 13px; color: var(--ink-600); }

    /* ----------------------------------------------------------------------
       Chip ukuran
       ---------------------------------------------------------------------- */
    .size-chips { display: flex; flex-wrap: wrap; gap: 8px; padding-bottom: 4px; }
    .size-chips .chip {
        display: flex;
        align-items: stretch;
        border-radius: 6px;
        overflow: hidden;
        border: 1px solid var(--line-200);
        min-width: 56px;
    }
    .size-chips .chip .chip-size {
        padding: 5px 9px;
        background: var(--neutral-100);
        font-size: 13px;
        font-weight: 500;
        color: var(--ink-900);
        display: flex;
        align-items: center;
    }
    .size-chips .chip .chip-qty {
        padding: 5px 10px;
        background: var(--neutral-100);
        font-size: 13px;
        font-weight: 500;
        color: var(--color-indigo-600);
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 26px;
        border-left: 1px solid var(--line-200);
    }
    .size-chips .chip-total {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-left: 4px;
        padding: 5px 12px;
        background: var(--ink-900);
        border-radius: 6px;
        color: var(--paper);
        font-size: 13px;
        font-weight: 500;
    }

    .empty-note { font-size: 13px; color: var(--ink-600); font-style: italic; }

    /* ----------------------------------------------------------------------
       Tabel
       ---------------------------------------------------------------------- */
    table.roster, table.material { width: 100%; border-collapse: collapse; margin-bottom: 6px; table-layout: fixed; }

    /* Teks panjang (nama barang, spesifikasi, keterangan) membungkus di dalam
       sel. Dengan layout tetap, kolom tidak bisa melebar melebihi kertas -
       inilah yang membuat tabel dulu terpotong di kertas sempit. */
    table.roster td, table.material td,
    table.roster th, table.material th { overflow-wrap: anywhere; word-break: break-word; }

    /* Lebar kolom tetap untuk tabel roster 7 kolom (SPK per barang & daftar
       nama di SPK semua barang). Tanpa ini, browser membagi rata dan kolom
       "Kerah" yang pendek tetap memakan ruang yang sama dengan "Nama". */
    table.roster-nama th:nth-child(1), table.roster-nama td:nth-child(1) { width: 6%; }
    table.roster-nama th:nth-child(2), table.roster-nama td:nth-child(2) { width: 27%; }
    table.roster-nama th:nth-child(3), table.roster-nama td:nth-child(3) { width: 12%; }
    table.roster-nama th:nth-child(4), table.roster-nama td:nth-child(4) { width: 12%; }
    table.roster-nama th:nth-child(5), table.roster-nama td:nth-child(5) { width: 14%; }
    table.roster-nama th:nth-child(6), table.roster-nama td:nth-child(6) { width: 14%; }
    table.roster-nama th:nth-child(7), table.roster-nama td:nth-child(7) { width: 15%; }

    /* Tabel ringkasan 6 kolom di Daftar SPK. */
    table.roster-ringkas th:nth-child(1), table.roster-ringkas td:nth-child(1) { width: 6%; }
    table.roster-ringkas th:nth-child(2), table.roster-ringkas td:nth-child(2) { width: 22%; }
    table.roster-ringkas th:nth-child(3), table.roster-ringkas td:nth-child(3) { width: 24%; }
    table.roster-ringkas th:nth-child(4), table.roster-ringkas td:nth-child(4) { width: 20%; }
    table.roster-ringkas th:nth-child(5), table.roster-ringkas td:nth-child(5) { width: 9%; }
    table.roster-ringkas th:nth-child(6), table.roster-ringkas td:nth-child(6) { width: 19%; }

    /* Tabel finishing 4 kolom di SPK non-jersey - kolom catatan butuh ruang
       paling lebar, kolom angka paling sempit. */
    table.material-finishing th:nth-child(1), table.material-finishing td:nth-child(1) { width: 26%; }
    table.material-finishing th:nth-child(2), table.material-finishing td:nth-child(2) { width: 22%; }
    table.material-finishing th:nth-child(3), table.material-finishing td:nth-child(3) { width: 14%; }
    table.material-finishing th:nth-child(4), table.material-finishing td:nth-child(4) { width: 38%; }

    table.roster th, table.material th {
        background: var(--neutral-100);
        font-size: 13px;
        font-weight: 500;
        color: var(--ink-600);
        text-align: left;
        padding: 6px 8px;
        border-bottom: 1px solid var(--line-200);
    }
    table.roster td, table.material td { padding: 6px 8px; font-size: 13px; border-bottom: 1px solid var(--neutral-100); color: var(--ink-900); }

    /* Zebra dihapus. Pada daftar bahan dan roster yang biasanya satu
       halaman penuh, garis horizontal sudah cukup membedakan baris;
       belang abu-abu hanya menambah kabut saatCETAK. */
    table.roster tr:nth-child(even) td,
    table.material tr:nth-child(even) td { background: transparent; }

    table.roster td.num, table.material td.num { text-align: right; font-weight: 500; color: var(--color-indigo-600); }

    /* Kolom angka di header juga rata kanan. Karena th sudah punya
       text-align: left dari aturan umum tabel, header angka harus
       ditimpa di sini - kalau tidak, judul "Perkiraan Meter" berdiri
       di kiri sementara angkanya di kanan, dan kolomnya terbaca dua
       arah. */
    table.roster th.num, table.material th.num { text-align: right; }

    /* Baris TOTAL. Garis atas 1px abu-abu + bobot 500, bukan garis
       1.5px hitam + bobot 800 seperti sebelumnya. */
    .total-row td {
        border-top: 1px solid var(--ink-600);
        font-weight: 500;
        color: var(--ink-900);
    }
    .total-row td.num { color: var(--ink-900); }

    /* Baris kosong ("Belum ada data estimasi..."). Padding-nya
       lebih longgar supaya pesan itu tidak terlihat seperti baris
       data yang isinya hilang. */
    .empty-row td { padding: 12px 8px; }

    /* Judul kelompok di dalam tabel bahan (Kain jersey / Rib). */
    table.material tr.kelompok td { padding-top: 12px; color: var(--ink-600); border-bottom: 1px solid var(--line-200); }

    /* ----------------------------------------------------------------------
       Catatan bawah
       ---------------------------------------------------------------------- */
    /* Latar kuning krem diganti garis pemisah + teks warna peringatan.
       Warna var(--color-amber-50) di printer Laser sering hilang atau berubah jadi
       abu-abu; teks berwarna lebih andal. */
    .footer-strip {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 6px 20px 0;
        padding: 8px 0 0;
        border-top: 1px solid var(--line-200);
    }
    .footer-strip .dot { width: 5px; height: 5px; border-radius: 50%; background: var(--color-amber-500); flex-shrink: 0; }
    .footer-strip span { font-size: 13px; color: var(--ink-900); }

    /* ----------------------------------------------------------------------
       Tanda tangan
       ---------------------------------------------------------------------- */
    .signature { display: flex; padding: 22px 20px 18px; gap: 20px; }
    .signature > div { flex: 1; text-align: center; }
    .signature p.role { font-size: 13px; color: var(--ink-600); margin: 0 0 42px; }
    .signature .line { border-top: 1px solid var(--ink-600); width: 75%; margin: 0 auto; }

    /* ----------------------------------------------------------------------
       Toolbar cetak - hanya tampil di layar, hilang saat dicetak
       ---------------------------------------------------------------------- */
    .print-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: center;
        gap: 10px;
        max-width: 760px;
        margin: 18px auto 0;
        padding: 12px;
        background: var(--color-white);
        border: 1px solid var(--line-200);
        border-radius: 8px;
    }
    .print-toolbar label { display: flex; flex-direction: column; gap: 4px; font-size: 11px; color: var(--ink-600); }
    .print-toolbar select {
        font-family: inherit;
        font-size: 12px;
        padding: 4px 6px;
        border: 1px solid var(--line-200);
        border-radius: 6px;
        background: var(--color-white);
        color: var(--ink-900);
    }
    .print-toolbar .print-aksi { display: flex; align-items: center; gap: 8px; }
    .print-toolbar .print-aksi a { font-size: 11px; color: var(--ink-600); text-decoration: underline; }
    .print-toolbar .print-aksi a:hover { color: var(--ink-900); }
    .print-catatan { max-width: 760px; margin: 8px auto 0; font-size: 11px; line-height: 1.5; color: var(--ink-600); text-align: center; }
    .print-catatan strong { color: var(--ink-900); font-weight: 500; }

    /* ----------------------------------------------------------------------
       Tombol cetak
       ---------------------------------------------------------------------- */
    .no-print { text-align: center; margin-top: 18px; }
    .no-print button {
        padding: 8px 20px;
        font-family: inherit;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        background: var(--ink-900);
        color: var(--paper);
        border: none;
        border-radius: 6px;
    }
    .no-print button:hover { background: var(--color-black); }

    /* ----------------------------------------------------------------------
       Kertas sempit (A5): rapatkan jarak saja. Ukuran font seragam 13px di
       seluruh lembar (nama, tanggal, quantity, dan kolom lainnya); tidak ada
       pengurangan font khusus kertas sempit.
       ---------------------------------------------------------------------- */
    .sheet.kertas-a5 .topbar { padding: 10px 14px; }
    .sheet.kertas-a5 .hero { padding: 12px 14px; gap: 12px; }
    .sheet.kertas-a5 .section { padding: 12px 14px 2px; }
    .sheet.kertas-a5 .keterangan-box { margin: 12px 14px 0; }
    .sheet.kertas-a5 .footer-strip { margin: 6px 14px 0; }
    .sheet.kertas-a5 .signature { padding: 16px 14px 14px; }
    .sheet.kertas-a5 table.roster th,
    .sheet.kertas-a5 table.roster td,
    .sheet.kertas-a5 table.material th,
    .sheet.kertas-a5 table.material td { padding: 4px 5px; }
    /* A5 hanya 128 mm lebar isi. Dengan pembagian A4, kolom "No. Punggung",
       "Ukuran", dan "Gender" terlalu sempit sehingga kata di kepala tabel
       pecah di tengah ("Pungg-ung"). Bagi ulang: nama tetap lega, kolom
       sempit dapat tambahan secukupnya. */
    .sheet.kertas-a5 table.roster-nama th:nth-child(1),
    .sheet.kertas-a5 table.roster-nama td:nth-child(1) { width: 7%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(2),
    .sheet.kertas-a5 table.roster-nama td:nth-child(2) { width: 22%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(3),
    .sheet.kertas-a5 table.roster-nama td:nth-child(3) { width: 17.5%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(4),
    .sheet.kertas-a5 table.roster-nama td:nth-child(4) { width: 13.2%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(5),
    .sheet.kertas-a5 table.roster-nama td:nth-child(5) { width: 13.2%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(6),
    .sheet.kertas-a5 table.roster-nama td:nth-child(6) { width: 13.2%; }
    .sheet.kertas-a5 table.roster-nama th:nth-child(7),
    .sheet.kertas-a5 table.roster-nama td:nth-child(7) { width: 13.9%; }
    .sheet.kertas-a5 .size-chips .chip .chip-size,
    .sheet.kertas-a5 .size-chips .chip .chip-qty,
    .sheet.kertas-a5 .size-chips .chip-total { padding: 3px 6px; }

    @media print {
        body { background: var(--color-white); padding: 0; }
        .sheet { border: none; border-radius: 0; max-width: none; width: 100%; overflow: visible; }
        .no-print { display: none !important; }

        /* Latar gelap header dicetak apa adanya. Tanpa ini peramban membuang
           latar gelapnya dan teks putih header hilang di atas kertas putih. */
        body, .topbar { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .sheet.hemat-tinta .topbar { background: var(--color-white) !important; }

        /* Margin halaman sudah diatur @page, jadi padding kiri-kanan dilepas
           supaya isi tidak dua kali termakan tepi kertas. */
        .hero, .section { padding-left: 0; padding-right: 0; }
        /* Blok kepala diberi warna penuh, jadi padding-nya bukan margin
           halaman melainkan jarak teks putih ke tepi blok gelap. Dulu ikut
           dilepas: tulisan "Surat Perintah Kerja" dan kode dokumen menempel
           ke tepi blok dan terlihat terpotong. */
        .topbar { padding-left: 4mm; padding-right: 4mm; }
        .keterangan-box, .footer-strip, .signature { margin-left: 0; margin-right: 0; padding-left: 0; padding-right: 0; }

        /* Gambar acuan desain adalah isi terpenting SPK. Ukurannya dipertahankan
           besar di semua kertas: 46% lebar di A4/F4/Letter, dan selebar kertas
           (ditumpuk di atas data) di A5 supaya tidak ikut mengecil. */
        .hero { flex-wrap: nowrap; align-items: flex-start; gap: 6mm; break-inside: avoid; page-break-inside: avoid; }
        .hero .hero-thumb {
            flex: 0 0 46%;
            width: 46%;
            min-width: 0;
            max-width: 46%;
            max-height: none;
            overflow: visible;
        }
        .hero-thumb img { width: 100%; max-width: 100%; height: auto; max-height: 130mm; object-fit: contain; }
        /* A5 tegak: gambar di atas data, tetapi tingginya dibatasi 80 mm supaya
           kepala dokumen + gambar + data tetap satu halaman. A5 mendatar
           tetap dua kolom karena tingginya hanya 128 mm. */
        .sheet.kertas-a5:not(.orientasi-landscape) .hero { flex-wrap: wrap; }
        .sheet.kertas-a5:not(.orientasi-landscape) .hero .hero-thumb {
            flex-basis: 100%;
            width: 100%;
            max-width: 100%;
        }
        .sheet.kertas-a5:not(.orientasi-landscape) .hero-thumb img {
            width: auto;
            max-width: 100%;
            height: auto;
            max-height: 80mm;
        }
        .info-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }

        /* Kepala tabel diulang di setiap halaman; satu baris tidak terbelah. */
        thead { display: table-header-group; }
        tr, .signature, .footer-strip { break-inside: avoid; page-break-inside: avoid; }
        /* Judul bagian tidak boleh tertinggal sendirian di dasar halaman
           (terlihat di A5: "Rincian Ukuran" di kaki halaman 1, chip di
           halaman 2). */
        .section-title { break-after: avoid; page-break-after: avoid; }

        @if($cetakSkala < 100)
        /* Skala manual: lembar diperkecil supaya masih muat bila isinya
           memang panjang (mis. daftar nama pemain sangat banyak). */
        #spk-sheet { zoom: {{ $cetakSkala / 100 }}; }
        @endif
    }
</style>
