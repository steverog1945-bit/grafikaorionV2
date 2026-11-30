{{-- Tool CSV + urutan pemain untuk SATU kartu barang (di-include dari
     _line-card-fields). Fungsi didefinisikan sekali per halaman di
     _csv-pemain-tools.blade.php dan _urut-ekspor-pemain.blade.php. --}}
<div class="flex flex-wrap items-center gap-2">
    <button type="button" onclick="urutkanPemainPerUkuran(this)" title="Urutkan daftar pemain menurut Master Ukuran (S, M, L, ...), lalu nama" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-medium text-slate-600 hover:border-indigo-300 hover:text-indigo-600">
        <i class="fas fa-arrow-down-short-wide text-[9px]"></i> Urut Ukuran
    </button>
    <button type="button" onclick="csvPemainUnduhTemplate()" title="Unduh format CSV kosong (nama;nomor;ukuran;gender;lengan;kerah)" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-medium text-slate-600 hover:border-indigo-300 hover:text-indigo-600">
        <i class="fas fa-file-download text-[9px]"></i> Template CSV
    </button>
    <button type="button" onclick="csvPemainUnduhData(this)" title="Unduh pemain yang sedang ada di kartu ini sebagai CSV" class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1 text-[10px] font-medium text-emerald-700 hover:border-emerald-400">
        <i class="fas fa-file-export text-[9px]"></i> Export CSV
    </button>
    <button type="button" onclick="csvPemainMulai(this)" title="Ganti seluruh daftar pemain kartu ini dari file CSV" class="btn-import-csv-pemain inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-600 px-2 py-1 text-[10px] font-medium text-white hover:bg-emerald-700">
        <i class="fas fa-file-import text-[9px]"></i> Import CSV
    </button>
</div>
