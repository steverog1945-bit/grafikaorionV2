{{-- Sebelumnya file ini bare fragment (tanpa @extends) - dulu tidak
     masalah karena cuma dipakai sebagai POST-redirect-back dari modal
     singkat di Kelola Kas (jarang benar-benar dilihat penuh). Sekarang
     jadi SATU-SATUNYA jalur closing (tombol "Closing Kas Sekarang"
     langsung ke sini), jadi perlu sidebar/layout app supaya tidak terasa
     seperti halaman lepas/rusak. --}}
@extends('layouts.app')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-[1600px] mx-auto">

    <x-page-header title="Closing Alur Kas Kasir" subtitle="Rekap sesi kas sejak {{ $mulaiSesi->translatedFormat('d F Y, H:i') }} sebelum menutup & mengunci sesi.">
        <x-slot:actions>
            <x-button href="{{ route('kasir.kelola') }}" variant="outline">
                <i class="fas fa-arrow-left"></i> Kembali
            </x-button>
        </x-slot:actions>
    </x-page-header>

@if($tutupPaksa)
    <div class="max-w-4xl mx-auto mb-4 flex items-start gap-3 bg-rose-50 border-2 border-rose-200 rounded-2xl px-5 py-4 text-sm font-medium text-rose-700">
        <i class="fas fa-user-shield mt-0.5"></i>
        <span>Tutup paksa: sesi kas ini milik kasir lain. Isi <b>alasan</b> pada kolom keterangan; tindakan ini dicatat di Log Aktivitas.</span>
    </div>
@endif

{{-- PAGAR CLOSING: sesi kas tidak boleh ditutup selama masih ada nota di
     Antrean Baru. Daftar nota ditampilkan supaya kasir tahu persis mana yang
     harus diterima/dibatalkan dulu, bukan cuma pesan "tidak bisa". Server
     tetap memeriksa ulang di simpanClosing() - tombol nonaktif di sini hanya
     bantuan tampilan. --}}
@if($antreanClosing->isNotEmpty())
    <div class="max-w-4xl mx-auto mb-4 bg-rose-50 border-2 border-rose-200 rounded-2xl px-5 py-4">
        <div class="flex items-start gap-3">
            <i class="fas fa-triangle-exclamation mt-0.5 text-rose-600"></i>
            <div class="text-sm text-rose-700">
                <p class="font-semibold">Kas belum bisa ditutup - masih ada {{ $antreanClosing->count() }} nota di Antrean Baru.</p>
                <p class="mt-1">Terima (lalu proses pembayarannya) atau batalkan nota berikut dulu, baru lakukan closing:</p>
                <ul class="mt-2 space-y-1">
                    @foreach($antreanClosing->take(5) as $a)
                        <li class="font-medium">
                            {{ $a->nomor_nota }} - {{ $a->nama_konsumen }}
                            <span class="font-normal text-rose-500">({{ \Carbon\Carbon::parse($a->tgl_order)->translatedFormat('d M Y, H:i') }})</span>
                        </li>
                    @endforeach
                </ul>
                @if($antreanClosing->count() > 5)
                    <p class="mt-1 font-medium">+ {{ $antreanClosing->count() - 5 }} nota lainnya</p>
                @endif
                <a href="{{ route('kasir.waiting') }}" class="mt-3 inline-flex items-center gap-2 font-medium text-rose-700 underline hover:text-rose-800">
                    <i class="fas fa-arrow-right"></i> Buka Antrean Baru
                </a>
            </div>
        </div>
    </div>
@endif
<div class="max-w-4xl mx-auto p-6 bg-white rounded-2xl shadow-xl">

    {{-- REKAP TRANSAKSI - nota Order yang tgl_order-nya HARI INI, dipecah per
         Mesin/Divisi (lihat KasirController::previewClosing()). "Nota
         Penjualan Barang"/"Piutang Penjualan Barang" di referensi TIDAK
         direplikasi di sini - app ini cuma py satu jenis transaksi
         (transaksi+transaksi_detail mencakup produk & jasa sekaligus),
         tidak ada jalur "penjualan barang" terpisah dari "nota order"
         seperti sistem lama, jadi tidak py padanan data nyata. --}}
    <div class="mb-3">
        <span class="inline-block px-3 py-1 bg-rose-500 text-white text-[10px] font-medium uppercase tracking-widest rounded-lg">Rekap Transaksi</span>
    </div>
    <div class="rounded-2xl border border-slate-200 overflow-hidden mb-6">
        <div class="grid grid-cols-2 bg-emerald-50 border-b border-slate-200">
            <div class="px-5 py-3 text-xs font-medium text-emerald-800 uppercase">Nota Order Cetak</div>
            <div class="px-5 py-3 text-sm font-medium text-slate-700 text-right">Rp {{ rupiah($totalNotaOrder, false) }}</div>
        </div>
        {{-- Semua divisi dari tabel mesin dimunculkan, termasuk yang nol.
             Divisi sepi tidak disembunyikan: absennya order itu sendiri
             informasi, dan daftar yang berubah-ubah tiap hari tidak bisa
             dipakai membandingkan hari ini dengan kemarin. Yang punya
             order diberi latar dan teks penuh; yang kosong tetap terbaca
             tapi turun kelas supaya tidak bersaing dengan angka riil. --}}
        @forelse($rekapKategori as $rk)
        <div class="grid grid-cols-2 px-5 py-2.5 border-b border-slate-100 {{ $rk->ada_order ? 'bg-sky-50/40' : '' }}">
            <div class="text-xs font-medium pl-8 {{ $rk->ada_order ? 'text-slate-600' : 'text-slate-400' }}">
                {{ $rk->kategori }}
                @unless($rk->ada_order)<span class="font-normal">tanpa order</span>@endunless
            </div>
            <div class="text-xs font-medium text-right tabular-nums {{ $rk->ada_order ? 'text-slate-500' : 'text-slate-400' }}">
                Rp {{ rupiah($rk->total, false) }}
            </div>
        </div>
        @empty
        <div class="px-5 py-4 text-xs text-slate-400 italic text-center border-b border-slate-100">
            Tidak ada divisi yang terdaftar di master mesin, jadi rekap per divisi tidak bisa ditampilkan.
        </div>
        @endforelse

        <div class="grid grid-cols-2 bg-rose-50 border-b border-t border-slate-200">
            <div class="px-5 py-3 text-xs font-medium text-rose-700 uppercase">Piutang Nota Order</div>
            <div class="px-5 py-3 text-sm font-medium text-rose-600 text-right">Rp {{ rupiah($piutangNotaOrder, false) }}</div>
        </div>

        <div class="grid grid-cols-2 bg-indigo-600">
            <div class="px-5 py-4 text-xs font-medium text-white uppercase tracking-widest">Total Pendapatan</div>
            <div class="px-5 py-4 text-base font-medium text-white text-right">Rp {{ rupiah($totalPendapatan, false) }}</div>
        </div>
    </div>

    {{-- REKAP PEMBAYARAN - seluruh uang yang DITERIMA hari ini (tgl_bayar),
         dipecah pelunasan nota lama vs nota yang order & bayarnya sama-sama
         hari ini. "Bayar DP Transaksi Ref" di referensi TIDAK direplikasi -
         tidak py alur "transaksi referensi" yang jelas padanannya di app
         ini, dari pada dipaksakan tanpa tahu maksud pastinya. --}}
    <div class="mb-3">
        <span class="inline-block px-3 py-1 bg-emerald-500 text-white text-[10px] font-medium uppercase tracking-widest rounded-lg">Rekap Pembayaran</span>
    </div>
    <div class="rounded-2xl border border-slate-200 overflow-hidden mb-6">
        <div class="grid grid-cols-2 border-b border-slate-100 bg-sky-50/40">
            <div class="px-5 py-3 text-xs font-medium text-slate-600">Bayar Pelunasan (nota hari sebelumnya)</div>
            <div class="px-5 py-3 text-sm font-medium text-slate-700 text-right">Rp {{ rupiah($bayarPelunasan, false) }}</div>
        </div>
        <div class="grid grid-cols-2 bg-emerald-50/60">
            <div class="px-5 py-3 text-xs font-medium text-emerald-700 uppercase">Bayar Transaksi Hari Ini</div>
            <div class="px-5 py-3 text-sm font-medium text-emerald-700 text-right">Rp {{ rupiah($bayarHariIni, false) }}</div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-6 mb-8">
        <div class="p-6 bg-emerald-50 rounded-2xl border-2 border-emerald-100">
            <h3 class="font-medium text-emerald-800 mb-4">ALUR KAS TUNAI (LACI)</h3>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between"><span>Modal Awal (Flot)</span> <b>Rp {{ rupiah($kas->saldo_awal, false) }}</b></div>
                <div class="flex justify-between text-emerald-600"><span>Pemasukan Tunai Nota (+)</span> <b>Rp {{ rupiah($pemasukan->tunai_masuk, false) }}</b></div>
                <div class="flex justify-between text-emerald-600"><span>Kas Tidak Terduga Masuk (+)</span> <b>Rp {{ rupiah($manualMasuk, false) }}</b></div>
                <div class="flex justify-between text-red-500"><span>Kas Tidak Terduga Keluar (-)</span> <b>Rp {{ rupiah($pengeluaran_tunai, false) }}</b></div>
                <hr class="border-emerald-200">
                <div class="flex justify-between text-lg font-medium text-emerald-900">
                    <span>SALDO AKHIR LACI</span>
                    <span>Rp {{ rupiah($saldo_akhir_sistem, false) }}</span>
                </div>
            </div>
        </div>

        <div class="p-6 bg-blue-50 rounded-2xl border-2 border-blue-100">
            <h3 class="font-medium text-blue-800 mb-4">LAPORAN NON-TUNAI (NON-LACI)</h3>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between"><span>Total Masuk Transfer</span> <b>Rp {{ rupiah($pemasukan->transfer_masuk, false) }}</b></div>
                <div class="flex justify-between"><span>Total Masuk Debit</span> <b>Rp {{ rupiah($pemasukan->debit_masuk ?? 0, false) }}</b></div>
                <div class="flex justify-between"><span>Total Masuk Deposit</span> <b>Rp {{ rupiah($pemasukan->deposit_masuk ?? 0, false) }}</b></div>
                {{-- Ditegaskan eksplisit sesuai arahan pemilik aplikasi: Transfer
                     (juga Debit & Deposit) TIDAK pernah ikut closing kas -
                     murni laporan keuangan, tidak menyentuh keadaan fisik laci
                     sama sekali (tidak ada di SALDO AKHIR LACI, tidak ada di
                     Total Isi Laci, tidak mempengaruhi Selisih). --}}
                <p class="text-[10px] text-blue-500 mt-4 font-medium">*Transfer/QRIS BRI/Debit/Deposit hanya laporan keuangan - tidak ikut closing kas (tidak berwujud uang di laci).</p>
            </div>
        </div>
    </div>

    <form action="{{ route('kasir.simpan-closing') }}" method="POST" class="bg-slate-900 p-8 rounded-2xl text-white" id="form-closing">
        @csrf
        <input type="hidden" name="id_kas" value="{{ $kas->id_kas }}">
        <input type="hidden" name="saldo_sistem" value="{{ $saldo_akhir_sistem }}">
        <input type="hidden" name="tunai_masuk" value="{{ $pemasukan->tunai_masuk }}">
        <input type="hidden" name="transfer_masuk" value="{{ $pemasukan->transfer_masuk }}">
        <input type="hidden" name="debit_masuk" value="{{ $pemasukan->debit_masuk ?? 0 }}">
        <input type="hidden" name="tunai_keluar" value="{{ $pengeluaran_tunai }}">

        {{-- Total isi laci. Field ini DIAMAKAI "Saldo Revisi" di referensi
             pemilik aplikasi, tapi nama itu tidak menjelaskan apa pun bagi
             operator yang biasa dipakai kasir - di sini labelnya diganti
             jadi "Total Isi Laci (dihitung fisik)". --}}
        <label class="block text-center text-sm font-medium text-slate-400 mb-2 uppercase">Total Isi Laci (dihitung fisik)</label>
        <input type="text" inputmode="numeric" autocomplete="off" name="saldo_fisik" id="input-saldo-fisik" oninput="hitungSelisihLive()" class="w-full bg-transparent text-center text-4xl font-medium text-white border-b-2 border-slate-700 focus:outline-none focus:border-emerald-500 mb-2 format-ribuan" placeholder="0" required>

        {{-- Selisih DIHITUNG LIVE di browser (saldo fisik yang diketik vs
             SALDO AKHIR LACI sistem) - operator langsung tahu kurang/lebih
             SEBELUM menekan submit, bukan cuma tahu setelah tersimpan.
             Server tetap menghitung ulang angka final-nya sendiri (lihat
             KasirController::simpanClosing), ini murni bantuan tampilan. --}}
        <div id="display-selisih-live" class="text-center text-sm font-medium mb-6 text-slate-500">Selisih: Rp 0</div>

        <div class="mb-6">
            <label class="block text-center text-xs font-medium text-slate-400 mb-2 uppercase">Status Rolling Saldo Akhir</label>
            <select name="status_rolling" id="select-status-rolling" required class="w-full bg-white/10 border-none rounded-xl py-3 px-4 text-sm font-medium text-white focus:ring-2 focus:ring-emerald-500/40">
                <option value="Rolling">Rolling - Saldo Akhir Dipakai Kasir Besok (uang tetap di laci)</option>
                <option value="Tidak Rolling">Tidak Rolling - Uang Diambil/Disetor (besok mulai saldo baru)</option>
            </select>
        </div>

        <div class="mb-6 hidden" id="wrap-disetor">
            <label class="block text-center text-xs font-medium text-slate-400 mb-2 uppercase">Akun Tujuan Setoran</label>
            <select name="akun_tujuan" id="input-akun-tujuan" class="w-full bg-white/10 border-none rounded-xl py-3 px-4 text-sm font-medium text-white focus:ring-2 focus:ring-emerald-500/40">
                <option value="">-- Pilih akun tujuan --</option>
                @foreach(($akunTujuanList ?? []) as $ak)
                <option value="{{ $ak->kode_akun }}">{{ $ak->kode_akun }} - {{ $ak->nama_akun }} ({{ $ak->tipe_akun }})</option>
                @endforeach
            </select>
            <p class="text-[10px] text-slate-400 mt-1 text-center">Mutasi kas ke akun ini (bukan biaya).</p>

            <label class="block text-center text-xs font-medium text-slate-400 mb-2 mt-4 uppercase">Jumlah Disetor (Rp)</label>
            <input type="text" inputmode="numeric" autocomplete="off" name="jumlah_disetor" id="input-jumlah-disetor" oninput="hitungSisaModalLaci()" class="w-full bg-white/10 border-none rounded-xl py-3 px-4 text-sm font-medium text-white placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/40 format-ribuan" placeholder="0">
            <p class="text-[10px] text-slate-400 mt-1 text-center">Kosong dibiarkan = diisi otomatis <b>total isi laci - modal awal</b> (menyisakan modal standar). Ubah bebas kalau berbeda.</p>

            <label class="block text-center text-xs font-medium text-slate-400 mb-2 mt-4 uppercase">Sisa Modal Laci untuk Sesi Berikutnya (Rp)</label>
            <input type="text" inputmode="numeric" autocomplete="off" name="sisa_modal_laci" id="input-sisa-modal" readonly class="w-full bg-white/5 border-none rounded-xl py-3 px-4 text-sm font-medium text-emerald-300 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/40 format-ribuan" placeholder="0">
            <p class="text-[10px] text-slate-400 mt-1 text-center">Otomatis = total isi laci - jumlah disetor.</p>

            <label class="block text-center text-xs font-medium text-slate-400 mb-2 mt-4 uppercase">Disetor Kepada (penerima)</label>
            <input type="text" name="disetor_kepada" id="input-disetor" maxlength="100" autocomplete="off" placeholder="Nama penerima uang laci"
                class="w-full bg-white/10 border-none rounded-xl py-3 px-4 text-sm font-medium text-white placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/40">
        </div>

        <div class="mb-6" id="wrap-keterangan">
            <label class="block text-center text-xs font-medium text-slate-400 mb-2 uppercase" id="label-keterangan">Keterangan / Catatan Selisih</label>
            <textarea name="keterangan" id="input-keterangan" rows="3" placeholder="Wajib diisi kalau selisih tidak nol."
                class="w-full bg-white/10 border-none rounded-xl py-3 px-4 text-sm font-medium text-white placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/40"></textarea>
        </div>

        <button type="submit" @if($antreanClosing->isNotEmpty()) disabled aria-disabled="true" @endif class="w-full py-4 bg-emerald-500 hover:bg-emerald-400 text-white rounded-2xl font-medium uppercase tracking-widest transition-all disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-emerald-500">
            VERIFIKASI & KUNCI KASIR
        </button>
        @if($antreanClosing->isNotEmpty())
            <p class="mt-3 text-center text-xs font-medium text-rose-300">
                Closing diblokir sampai {{ $antreanClosing->count() }} nota di Antrean Baru diproses (diterima atau dibatalkan).
            </p>
        @endif
    </form>
</div>

</div>

@push('scripts')
<script>
    const saldoAkhirSistemJs = {{ (float) $saldo_akhir_sistem }};
    const tutupPaksaJs = @json((bool) $tutupPaksa);
    // Ada nota di Antrean Baru? Tombol submit sudah dinonaktifkan, tetapi
    // Enter di kolom teks masih bisa memicu submit implisit - guard ini
    // menahannya dan menjelaskan alasannya.
    const adaAntreanClosingJs = @json($antreanClosing->isNotEmpty());
    // Modal awal sesi ini - acuan setoran standar saat Tidak Rolling:
    // yang disetor biasanya fisik - modal awal, menyisakan modal standar.
    const saldoAwalJs = {{ (float) $kas->saldo_awal }};

    function hitungSelisihLive() {
        const fisik = cleanRupiah(document.getElementById('input-saldo-fisik').value);
        const selisih = fisik - saldoAkhirSistemJs;
        const fmt = new Intl.NumberFormat('id-ID');
        const el = document.getElementById('display-selisih-live');

        if (selisih === 0) {
            el.innerHTML = 'Selisih: <span class="text-emerald-400">Rp 0 (Pas)</span>';
        } else if (Math.abs(selisih) <= 10000) {
            // Toleransi kecil: pembulatan / pengeluaran kecil yang lupa dicatat.
            // Tetap wajib keterangan, tapi jangan bikin kasir panik.
            el.innerHTML = `Selisih: <span class="text-amber-400">${selisih < 0 ? '-' : '+'} Rp ${fmt.format(Math.abs(selisih))} (${selisih < 0 ? 'kurang' : 'lebih'} - kecil, dalam toleransi)</span>`;
        } else if (selisih < 0) {
            el.innerHTML = `Selisih: <span class="text-rose-400">- Rp ${fmt.format(Math.abs(selisih))} (Kurang dari sistem)</span>`;
        } else {
            el.innerHTML = `Selisih: <span class="text-amber-400">+ Rp ${fmt.format(selisih)} (Lebih dari sistem)</span>`;
        }
        // Jaga agar sisa modal laci tetap sinkron dengan total isi laci.
        if (typeof hitungSisaModalLaci === 'function') hitungSisaModalLaci();
        return selisih;
    }

    function sinkronFormClosing() {
        const tidakRolling = document.getElementById('select-status-rolling').value === 'Tidak Rolling';
        const wrapDisetor = document.getElementById('wrap-disetor');
        const inputDisetor = document.getElementById('input-disetor');
        const inputAkun = document.getElementById('input-akun-tujuan');
        const inputJumlah = document.getElementById('input-jumlah-disetor');
        wrapDisetor.classList.toggle('hidden', !tidakRolling);
        inputDisetor.required = tidakRolling;
        if (inputAkun) inputAkun.required = tidakRolling;
        if (inputJumlah) {
            if (!tidakRolling) {
                inputJumlah.value = '';
                document.getElementById('input-sisa-modal').value = cleanRupiah(document.getElementById('input-saldo-fisik').value);
            } else {
                // Prefill setoran standar saat kolom masih kosong: total isi
                // laci - modal awal, menyisakan modal standar di laci. Kasir
                // tetap bebas mengubahnya (mis. setoran 0 atau menyisakan
                // lebih) - cek string kosong, bukan nilai 0, supaya nol yang
                // diketik sengaja tidak ditimpa saat select diubah-ubah.
                if (inputJumlah.value.trim() === '') {
                    const fisik = cleanRupiah(document.getElementById('input-saldo-fisik').value);
                    const standar = Math.max(0, fisik - saldoAwalJs);
                    inputJumlah.value = formatRupiah(Math.round(standar));
                }
                hitungSisaModalLaci();
            }
        }
    }

    function hitungSisaModalLaci() {
        const fisik = cleanRupiah(document.getElementById('input-saldo-fisik').value);
        const disetor = cleanRupiah(document.getElementById('input-jumlah-disetor').value);
        const sisa = Math.max(0, fisik - disetor);
        document.getElementById('input-sisa-modal').value = formatRupiah(Math.round(sisa));
    }

    document.getElementById('select-status-rolling').addEventListener('change', sinkronFormClosing);

    document.getElementById('form-closing').addEventListener('submit', function (e) {
        // Pagar antrean: closing tidak boleh jalan selama masih ada nota
        // menunggu diterima kasir. Server memeriksa ulang, ini hanya supaya
        // kasir tidak menunggu reload untuk tahu alasannya.
        if (adaAntreanClosingJs) {
            e.preventDefault();
            alert('Kas belum bisa ditutup: masih ada nota di Antrean Baru. Terima atau batalkan nota tersebut dulu.');
            return;
        }

        const selisih = hitungSelisihLive();
        const keterangan = document.getElementById('input-keterangan').value.trim();

        // Selisih tidak nol tanpa penjelasan tidak boleh dikunci.
        if (Math.abs(selisih) >= 0.005 && keterangan === '') {
            e.preventDefault();
            document.getElementById('label-keterangan').classList.add('text-rose-400');
            document.getElementById('input-keterangan').focus();
            alert('Selisih tidak nol - isi keterangan penyebabnya dulu.');
            return;
        }
        // Tutup paksa sesi kasir lain selalu butuh alasan.
        if (tutupPaksaJs && keterangan === '') {
            e.preventDefault();
            document.getElementById('input-keterangan').focus();
            alert('Tutup paksa wajib disertai alasan pada keterangan.');
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        hitungSelisihLive();
        sinkronFormClosing();
    });
</script>
@endpush
@endsection
