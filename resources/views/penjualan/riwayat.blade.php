@extends('layouts.app')

@section('content')



<div class="w-full px-4 sm:px-6 lg:px-8 py-10 max-w-[1600px] mx-auto">

    <x-page-header title="Riwayat Nota" :subtitle="$konsumenTerpilih ? 'Daftar transaksi penjualan per konsumen' : 'Daftar transaksi penjualan Rp- default hari ini'">
        <x-slot:actions>
            @if($isAdmin)
                <a href="{{ route('penjualan.edit-approval') }}" class="relative inline-flex items-center gap-2 px-5 py-3 rounded-2xl bg-amber-50 text-amber-700 border border-amber-100 hover:bg-amber-100 transition-all font-medium text-xs uppercase tracking-widest">
                    <i class="fas fa-user-shield"></i> Persetujuan Edit Nota
                    @if($pendingEditCount > 0)
                        <span class="absolute -top-2 -right-2 w-5 h-5 rounded-full bg-rose-500 text-white text-[10px] font-medium flex items-center justify-center">{{ $pendingEditCount }}</span>
                    @endif
                </a>
            @endif
            <x-button href="{{ route('penjualan.create') }}" variant="outline">
                <i class="fas fa-arrow-left"></i> Kembali ke Kasir
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if($konsumenTerpilih)
        <div class="mb-6 flex items-center justify-between bg-indigo-50 border border-indigo-100 rounded-2xl px-6 py-4">
            <p class="text-[13px] text-indigo-700">
                <i class="fas fa-user mr-1.5"></i>
                Menampilkan seluruh riwayat untuk <b>{{ mb_strtoupper((string) ($konsumenTerpilih->nama_konsumen)) }}</b>
                @if($from || $to)
                    (dipersempit ke rentang tanggal di bawah)
                @endif
            </p>
            <a href="{{ route('penjualan.riwayat') }}" class="text-[11px] font-medium text-indigo-500 uppercase tracking-widest hover:underline">
                <i class="fas fa-times-circle mr-1"></i> Hapus Filter Konsumen
            </a>
        </div>
    @endif

    {{-- FILTER RANGE TANGGAL --}}
    <x-card class="mb-8">
        <form method="GET" action="{{ route('penjualan.riwayat') }}" class="flex flex-wrap items-end gap-4">
            @if($konsumenTerpilih)
                <input type="hidden" name="id_konsumen" value="{{ $konsumenTerpilih->id_konsumen }}">
            @endif
            <div class="w-full md:w-56">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-2">Dari Tanggal</label>
                <x-form.input type="date" name="from" value="{{ $from }}" />
            </div>

            <div class="w-full md:w-56">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-2">Sampai Tanggal</label>
                <x-form.input type="date" name="to" value="{{ $to }}" />
            </div>

            {{-- Pencarian live: No. Nota / konsumen. Tanpa nama input yang
                 mengunci hasil (aman ikut terkirim sebagai ?q= saat "Tampilkan"
                 supaya filter berlaku ke halaman mana pun, bukan cuma halaman
                 aktif). --}}
            <div class="w-full md:w-72">
                <label class="block text-[10px] font-medium text-slate-400 uppercase tracking-widest mb-2 ml-2">No. Nota / Konsumen</label>
                <x-form.input type="text" name="q" id="pencarian-riwayat" value="{{ request('q') }}" placeholder="Cari Nama Konsumen ..." autocomplete="off" />
            </div>

            <x-button type="submit">
                <i class="fas fa-filter"></i> Tampilkan
            </x-button>

            <x-button href="{{ route('penjualan.riwayat') }}" variant="outline">
                Hari Ini
            </x-button>
        </form>
    </x-card>

    <x-table>
        <thead>
            <tr>
                <th class="px-4 py-5 text-center w-10">#</th>
                <th class="px-8 py-5 text-left">No. Nota</th>
                <th class="px-6 py-5 text-left">Tanggal & Jam</th>
                <th class="px-6 py-5 text-left">Pelanggan</th>
                <th class="px-6 py-5 text-left">Golongan</th>
                <th class="px-6 py-5 text-left">Tipe Order</th>
                <th class="px-6 py-5 text-left">Kasir</th>
                <th class="px-6 py-5 text-center">Status</th>
                <th class="px-6 py-5 text-right">Total</th>
                <th class="px-8 py-5 text-right">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-50">
            @forelse($transaksis as $i => $t)
            <tr class="group hover:bg-slate-50/30 transition-all {{ $t->status_nota === 'Dibatalkan' ? 'opacity-50' : '' }}"
                data-search="{{ strtolower(($t->nomor_nota ?? '') . ' ' . ($t->nama_konsumen ?? '')) }}">
                <td class="px-4 py-5 text-center text-[11px] text-slate-400">{{ $transaksis->firstItem() + $i }}</td>
                <td class="px-8 py-5">
                    <span class="text-[13px] font-medium text-slate-700">{{ $t->nomor_nota }}</span>
                </td>
                <td class="px-6 py-5">
                    <span class="text-sm font-medium text-slate-600">{{ \Carbon\Carbon::parse($t->tgl_order)->translatedFormat('d M Y') }}</span>
                    <div class="text-[11px] text-slate-400">{{ \Carbon\Carbon::parse($t->tgl_order)->format('H:i') }}</div>
                </td>
                <td class="px-6 py-5">
                    <span class="text-sm font-medium text-slate-700">{{ mb_strtoupper((string) ($t->nama_konsumen)) }}</span>
                </td>
                <td class="px-6 py-5">
                    <span class="text-xs text-slate-500">{{ $t->nama_golongan ?? '-' }}</span>
                </td>
                <td class="px-6 py-5">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-medium {{ ($t->tipe_order ?? 'Reguler') === 'PO' ? 'bg-amber-50 text-amber-700 border border-amber-100' : 'bg-slate-50 text-slate-500 border border-slate-100' }}">
                        {{ $t->tipe_order ?? 'Reguler' }}
                    </span>
                </td>
                <td class="px-6 py-5">
                    <span class="text-sm text-slate-500">{{ $t->nama_kasir ?? '-' }}</span>
                </td>
                <td class="px-6 py-5 text-center">
                    @if($t->status_nota === 'Dibatalkan')
                        <x-badge status="Dibatalkan" variant="danger" />
                    @else
                        <x-badge :status="$t->status_pembayaran" />
                    @endif
                </td>
                <td class="px-6 py-5 text-right">
                    @bolehHarga<span class="text-[14px] font-medium text-indigo-600">Rp {{ number_format($t->total_bayar, 0, ',', '.') }}</span>@endbolehHarga
                </td>
                <td class="px-8 py-5 text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        {{-- Aksi baris berupa IKON saja (label teks membuat kolom
                             aksi terlalu lebar dan mendorong tombol lain keluar
                             layar). Setiap ikon tetap punya title + aria-label
                             agar maksudnya jelas saat disentuh/dibaca screen reader. --}}
                        <a href="{{ route('penjualan.show', $t->id_transaksi) }}"
                           class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-indigo-600 hover:bg-indigo-50 transition-all"
                           title="Lihat nota" aria-label="Lihat nota">
                            <i class="far fa-eye"></i>
                        </a>
                        @if($t->status_nota !== 'Dibatalkan' && \App\Support\Izin::boleh(auth()->user(), [3, 16, 48]))
                            <a href="{{ route('kasir.print-opsi', $t->id_transaksi) }}" target="_blank"
                               class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all"
                               title="Cetak nota" aria-label="Cetak nota">
                                <i class="fas fa-print"></i>
                            </a>
                        @endif

                        {{-- Salin ringkasan tagihan: operator mengirim info nota
                             (nomor, tanggal, konsumen, total/sisa, rekening)
                             ke konsumen lewat WhatsApp. Nilai uang hanya
                             untuk role yang boleh melihat harga. --}}
                        @bolehHarga
                            @if($t->status_nota !== 'Dibatalkan')
                                <button type="button"
                                        class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-emerald-600 hover:bg-emerald-50 transition-all"
                                        title="Salin ringkasan tagihan untuk dikirim ke konsumen"
                                        aria-label="Salin ringkasan tagihan"
                                        data-tagihan
                                        data-nota="{{ $t->nomor_nota }}"
                                        data-tanggal="{{ \Carbon\Carbon::parse($t->tgl_order)->translatedFormat('d M Y H:i') }}"
                                        data-konsumen="{{ mb_strtoupper((string) $t->nama_konsumen) }}"
                                        data-total="{{ (float) $t->total_bayar }}"
                                        data-terbayar="{{ (float) $t->total_terbayar }}"
                                        onclick="salinTagihan(this)">
                                    <i class="far fa-copy"></i>
                                </button>
                            @endif
                        @endbolehHarga

                        {{-- EDIT NOTA (selisih). Satu jalur untuk semua: operator
                             yang membuat nota (termasuk Operator Desain) bisa
                             mengoreksinya langsung lewat Input Pesanan. Nota TIDAK
                             dibatalkan - yang berubah hanya selisihnya.

                             Tombol lama "Ajukan Edit" (batal + buat ulang lewat
                             persetujuan Administrator) sudah dilepas: alur itu
                             membatalkan nota, mengembalikan seluruh stok, dan
                             membalik jurnal - jauh lebih besar daripada yang
                             sebenarnya perlu untuk koreksi nominal.

                             Syarat & alasannya dihitung server
                             (NotaEditService) yang sama dengan saat menyimpan,
                             jadi tombol di daftar dan penolakan saat disimpan
                             tidak bisa berbeda pendapat. --}}
                        @if($t->boleh_edit)
                            <a href="{{ route('penjualan.create', ['edit' => $t->id_transaksi]) }}"
                               class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-amber-600 hover:bg-amber-50 transition-all"
                               title="Koreksi item nota ini (stok & jurnal hanya menyesuaikan selisihnya)"
                               aria-label="Edit nota">
                                <i class="far fa-edit"></i>
                            </a>
                        @elseif($t->status_nota !== 'Dibatalkan' && !empty($t->alasan_edit) && (int) $t->id_user_kasir === (int) auth()->id())
                            <span class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-slate-300"
                                  title="{{ $t->alasan_edit }}" aria-label="Edit nota belum diperbolehkan">
                                <i class="far fa-edit"></i>
                            </span>
                        @endif

                        @php
                            $bisaTambahItemRiwayat = $t->status_nota !== 'Dibatalkan'
                                && in_array($t->status_order, ['Menunggu Kasir', 'Diterima Kasir'], true)
                                && (int) $t->id_user_kasir === (int) auth()->id()
                                && \Carbon\Carbon::parse($t->tgl_order)->toDateString() === now()->toDateString();
                        @endphp
                        @if($bisaTambahItemRiwayat)
                            <a href="{{ route('penjualan.create', ['susulan' => $t->id_transaksi]) }}"
                               class="inline-flex items-center justify-center w-11 h-11 rounded-lg text-indigo-500 hover:bg-indigo-50 transition-all"
                               title="Tambah order susulan ke nota ini (hanya hari ini)"
                               aria-label="Tambah item susulan">
                                <i class="fas fa-plus"></i>
                            </a>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10">
                    <x-empty-state title="Belum ada nota pada rentang tanggal ini" />
                </td>
            </tr>
            @endforelse
        </tbody>
    </x-table>

    <x-table.pagination :paginator="$transaksis" />

    <script>
        // Live search riwayat: murni filter di client terhadap baris yang
        // dimuat di halaman ini (data-search = nomor nota + nama konsumen).
        // Untuk mencari melewati halaman/paginasi, tekan "Tampilkan" - server
        // // lalu memfilternya lewat ?q= (lihat PenjualanController::riwayat).
        (function () {
            var input = document.getElementById('pencarian-riwayat');
            var tbody = document.querySelector('tbody');
            if (!input || !tbody) return;

            var baris = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-search]'));
            if (!baris.length) return;
            var barisKosong = null;

            function kolomKosong() {
                var tr = document.createElement('tr');
                var td = document.createElement('td');
                td.colSpan = 10;
                td.innerHTML = '<div style="text-align:center;padding:2rem 0;" class="text-slate-400 text-sm">Tidak ada nota yang cocok di halaman ini.</div>';
                tr.appendChild(td);
                return tr;
            }

            function terapkan() {
                var q = (input.value || '').trim().toLowerCase();
                if (barisKosong) { barisKosong.remove(); barisKosong = null; }
                var tampil = 0;
                baris.forEach(function (tr) {
                    var cocok = !q || tr.getAttribute('data-search').indexOf(q) !== -1;
                    tr.style.display = cocok ? '' : 'none';
                    if (cocok) tampil++;
                });
                if (q && tampil === 0) {
                    barisKosong = kolomKosong();
                    tbody.appendChild(barisKosong);
                }
            }

            input.addEventListener('input', terapkan);
        })();

        // ---------------------------------------------------------------- salin tagihan
        // Rekening tujuan transfer diambil dari Master Bank (bank_perusahaan),
        // dikirim controller sebagai $bankPerusahaan.
        var REKENING_TAGIHAN = [
            @foreach($bankPerusahaan as $b)
            { bank: @json($b->nama_bank), nomor: @json($b->nomor_rekening), atasNama: @json($b->atas_nama) },
            @endforeach
        ];
        // Susunan teks diatur Administrator di Pengaturan Aplikasi
        // (app_settings.format_salin_tagihan). Kosong = format bawaan.
        var TEMPLATE_TAGIHAN = @json($formatTagihan);

        function rupiahTagihan(n) {
            return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        }

        // Isi placeholder {nama} pada template. Baris yang memuat placeholder
        // BERNILAI KOSONG (mis. {sisa} saat belum ada DP) ikut dihilangkan
        // supaya teks tidak berisi baris kosong yang membingungkan. Bila baris
        // yang hilang itu berada tepat di bawah judul bagian (mis. "Transfer
        // ke:"), judulnya ikut dibuang agar tidak menggantung tanpa isi.
        function isiTemplateTagihan(template, nilai) {
            var sumber = String(template || '').split(/\r?\n/);
            var keluaran = [];
            function adaKunci(kunci) {
                return Object.prototype.hasOwnProperty.call(nilai, kunci);
            }
            sumber.forEach(function (baris, indeks) {
                var lewati = false;
                baris.replace(/\{([a-z_]+)\}/g, function (m, kunci) {
                    if (adaKunci(kunci) && nilai[kunci] === '') lewati = true;
                    return m;
                });
                if (lewati) {
                    var sebelumnya = indeks > 0 ? sumber[indeks - 1] : '';
                    var judul = sebelumnya.trim();
                    if (judul && /:$/.test(judul) && !/\{[a-z_]+\}/.test(judul)
                        && keluaran.length && keluaran[keluaran.length - 1] === sebelumnya) {
                        keluaran.pop();
                        if (keluaran.length && keluaran[keluaran.length - 1].trim() === '') keluaran.pop();
                    }
                    return;
                }
                baris.replace(/\{([a-z_]+)\}/g, function (m, kunci) {
                    return adaKunci(kunci) ? nilai[kunci] : m;
                }).split('\n').forEach(function (b) { keluaran.push(b); });
            });
            while (keluaran.length && keluaran[0].trim() === '') keluaran.shift();
            while (keluaran.length && keluaran[keluaran.length - 1].trim() === '') keluaran.pop();
            return keluaran.join('\n');
        }

        function salinTagihan(btn) {
            var d = btn.dataset;
            var total = Number(d.total) || 0;
            var terbayar = Number(d.terbayar) || 0;
            var lunas = total > 0 && terbayar >= total;
            var teks = isiTemplateTagihan(TEMPLATE_TAGIHAN, {
                nota: d.nota || '',
                tanggal: d.tanggal || '',
                konsumen: d.konsumen || '',
                total: rupiahTagihan(total),
                terbayar: terbayar > 0 ? rupiahTagihan(terbayar) : '',
                sisa: (terbayar > 0 && !lunas) ? rupiahTagihan(Math.max(total - terbayar, 0)) : '',
                status: lunas ? 'LUNAS' : '',
                rekening: REKENING_TAGIHAN.map(function (r) {
                    return '- ' + r.bank + ' ' + r.nomor + (r.atasNama ? ' a.n ' + r.atasNama : '');
                }).join('\n'),
            });
            var berhasil = function () {
                if (btn._timerTagihan) clearTimeout(btn._timerTagihan);
                var isiAsal = btn.innerHTML;
                var judulAsal = btn.getAttribute('title');
                var labelAsal = btn.getAttribute('aria-label');
                btn.innerHTML = '<i class="fas fa-check"></i>';
                btn.setAttribute('title', 'Tersalin');
                btn.setAttribute('aria-label', 'Tersalin');
                btn.classList.add('text-emerald-700', 'bg-emerald-50');
                btn._timerTagihan = setTimeout(function () {
                    btn.innerHTML = isiAsal;
                    btn.setAttribute('title', judulAsal);
                    btn.setAttribute('aria-label', labelAsal);
                    btn.classList.remove('text-emerald-700', 'bg-emerald-50');
                    btn._timerTagihan = null;
                }, 1800);
            };
            var gagal = function () {
                if (btn._timerTagihan) clearTimeout(btn._timerTagihan);
                var isiAsal = btn.innerHTML;
                var judulAsal = btn.getAttribute('title');
                var labelAsal = btn.getAttribute('aria-label');
                btn.innerHTML = '<i class="fas fa-times"></i>';
                btn.setAttribute('title', 'Gagal menyalin - salin teks secara manual');
                btn.setAttribute('aria-label', 'Gagal menyalin tagihan');
                btn.classList.add('text-rose-700', 'bg-rose-50');
                btn._timerTagihan = setTimeout(function () {
                    btn.innerHTML = isiAsal;
                    btn.setAttribute('title', judulAsal);
                    btn.setAttribute('aria-label', labelAsal);
                    btn.classList.remove('text-rose-700', 'bg-rose-50');
                    btn._timerTagihan = null;
                }, 2200);
            };

            // Clipboard API hanya tersedia di HTTPS/localhost. ERP diakses lewat
            // http://<ip-lan>, jadi cadangan textarea + execCommand wajib ada.
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(teks).then(berhasil, function () { salinTeksCadangan(teks, berhasil, gagal); });
            } else {
                salinTeksCadangan(teks, berhasil, gagal);
            }
        }

        function salinTeksCadangan(teks, berhasil, gagal) {
            var ta = document.createElement('textarea');
            ta.value = teks;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-1000px';
            ta.style.fontSize = '16px';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, teks.length);
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(ta);
            if (ok) berhasil();
            else if (gagal) gagal();
        }
    </script>
</div>
@endsection