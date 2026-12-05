@auth
@php
    $skBisaGambar = function_exists('imagecreatefromstring');
    // Kompatibilitas: view cache lama masih mereferensikan variabel ini.
    // Lampiran kini selalu tersedia di komposer, jadi nilainya selalu true.
    $skBisaBerkas = true;
@endphp

<div id="skRail" class="sk-rail" aria-label="Panel chat dan catatan">
    <button type="button" id="skRailNote" class="sk-rail-btn" title="Catatan &amp; pengingat konsumen" aria-label="Buka catatan konsumen">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4.5h14a1.5 1.5 0 0 1 1.5 1.5v8.2L15.2 19.5H5A1.5 1.5 0 0 1 3.5 18V6A1.5 1.5 0 0 1 5 4.5z"/><path d="M14.5 19.5v-5.3h5.2"/><path d="M7.5 9h9M7.5 12.5h5.5"/></svg>
        <span class="sk-dot" id="skNoteDot" hidden></span>
    </button>
    <button type="button" id="skRailChat" class="sk-rail-btn" title="Chat tim" aria-label="Buka chat tim">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.3 9 9 0 0 1-3.8-.8L4 20.5l1.6-4.2A8 8 0 0 1 4 11.5a8.4 8.4 0 0 1 17 0z"/><path d="M8.5 10.5h7M8.5 13.5h4.5"/></svg>
        <span class="sk-badge" id="skChatBadge" hidden>0</span>
    </button>
</div>

<div class="sk-fab-group">
    <button type="button" id="skFabChat" class="sk-fab" aria-label="Buka chat tim">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.3 9 9 0 0 1-3.8-.8L4 20.5l1.6-4.2A8 8 0 0 1 4 11.5a8.4 8.4 0 0 1 17 0z"/></svg>
        <span class="sk-badge" id="skChatFabBadge" hidden>0</span>
    </button>
    <button type="button" id="skFabNote" class="sk-fab sk-fab-netral" aria-label="Buka catatan konsumen">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4.5h14a1.5 1.5 0 0 1 1.5 1.5v8.2L15.2 19.5H5A1.5 1.5 0 0 1 3.5 18V6A1.5 1.5 0 0 1 5 4.5z"/><path d="M14.5 19.5v-5.3h5.2"/></svg>
        <span class="sk-dot" id="skNoteFabDot" hidden></span>
    </button>
</div>

<aside id="skPanel" class="sk-panel" role="dialog" aria-label="Catatan dan pengingat konsumen" aria-hidden="true" inert>
    <div class="sk-panel-head">
        <div>
            <strong>Catatan Konsumen</strong>
            <small>Pengingat pribadi, tersimpan di server</small>
        </div>
        <div class="sk-aksi">
            <button type="button" class="sk-icon-btn" id="skNoteBaru" title="Catatan baru" aria-label="Catatan baru">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </button>
            <button type="button" class="sk-icon-btn" id="skPanelTutup" title="Tutup" aria-label="Tutup panel catatan">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
    </div>
    <div class="sk-panel-body">
        <form id="skNoteForm" class="sk-note-form" hidden autocomplete="off">
            <div class="sk-field">
                <label for="skJudul">Judul pengingat</label>
                <input id="skJudul" class="sk-input" type="text" maxlength="120" placeholder="Contoh: Banner konsumen selesai jam 15" required>
            </div>
            <div class="sk-field">
                <label for="skIsi">Catatan (opsional)</label>
                <textarea id="skIsi" class="sk-textarea" maxlength="5000" placeholder="Detail desain, ukuran, hal yang harus dihubungi..."></textarea>
            </div>
            <div class="sk-field">
                <label for="skKonsumen">Konsumen (opsional)</label>
                <input id="skKonsumen" class="sk-input" type="text" list="skKonsumenList" placeholder="Ketik nama atau nomor HP" autocomplete="off">
                <datalist id="skKonsumenList"></datalist>
                <small id="skKonsumenBantu" class="sk-bantu" aria-live="polite"></small>
            </div>
            <div class="sk-field">
                <label for="skPesanan">Pesanan (opsional)</label>
                <input id="skPesanan" class="sk-input" type="text" list="skPesananList" placeholder="Ketik nomor nota" autocomplete="off">
                <datalist id="skPesananList"></datalist>
                <small id="skPesananBantu" class="sk-bantu" aria-live="polite"></small>
            </div>
            <div class="sk-form-row">
                <div class="sk-field">
                    <label for="skIngatkan">Pengingat</label>
                    <input id="skIngatkan" class="sk-input" type="datetime-local">
                </div>
                <div class="sk-field">
                    <label for="skWarna">Warna</label>
                    <select id="skWarna" class="sk-select">
                        <option value="kuning">Kuning</option>
                        <option value="hijau">Hijau</option>
                        <option value="biru">Biru</option>
                        <option value="merah">Merah</option>
                        <option value="ungu">Ungu</option>
                    </select>
                </div>
            </div>
            <label class="sk-centang" for="skSticky">
                <input id="skSticky" type="checkbox">
                <span>Sticky (selalu di atas)</span>
            </label>
            <div class="sk-baris-tombol">
                <button type="submit" class="sk-btn" id="skNoteSimpan">Simpan catatan</button>
                <button type="button" class="sk-btn sk-btn-soft" id="skNoteBatal">Batal</button>
            </div>
        </form>
        <div id="skNoteList" aria-live="polite">
            <div class="sk-state">Memuat catatan...</div>
        </div>
    </div>
</aside>

<div id="skStickyFloat" class="sk-sticky-float" aria-live="polite"></div>

<div id="skChat" class="sk-chat" role="dialog" aria-label="Chat tim" aria-hidden="true" inert>
    <div class="sk-chat-head">
        <div>
            <strong>Chat Tim</strong>
            <small>Anggota tim aktif</small>
        </div>
        <div class="sk-aksi">
            <button type="button" class="sk-icon-btn" id="skChatSuara" title="Matikan suara notifikasi" aria-label="Matikan suara notifikasi" aria-pressed="true">
                <svg class="sk-suara-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5L6 9H3v6h3l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/></svg>
                <svg class="sk-suara-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none"><path d="M11 5L6 9H3v6h3l5 4V5z"/><path d="M16 9l5 6M21 9l-5 6"/></svg>
            </button>
            <button type="button" class="sk-icon-btn" id="skChatNotif" title="Aktifkan notifikasi browser" aria-label="Aktifkan notifikasi browser" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 6-3 7-3 7h18s-3-1-3-7"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
            </button>
            <button type="button" class="sk-icon-btn" id="skChatTutup" title="Tutup chat" aria-label="Tutup chat">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
    </div>
    <div id="skChatList" class="sk-chat-list" aria-live="polite">
        <div class="sk-state">Memuat pesan...</div>
    </div>
    <button type="button" class="sk-notif-mini" id="skChatNotifMini" hidden></button>
    <div id="skChatPreview" class="sk-preview" hidden>
        <img id="skChatPreviewImg" alt="Pratinjau gambar">
        <button type="button" class="sk-mini" id="skChatPreviewBatal">Hapus gambar</button>
    </div>
    <div id="skChatPreviewBerkas" class="sk-preview" hidden>
        <div class="sk-file-chip">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3.5H7A1.5 1.5 0 0 0 5.5 5v14A1.5 1.5 0 0 0 7 20.5h10a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3.5V8h4.5"/><path d="M9 12h6M9 15.5h4"/></svg>
            <span class="sk-file-nama" id="skChatPreviewBerkasNama"></span>
            <small class="sk-file-ukuran" id="skChatPreviewBerkasUkuran"></small>
        </div>
        <button type="button" class="sk-mini" id="skChatPreviewBerkasBatal">Hapus file</button>
    </div>
    <form id="skChatForm" class="sk-chat-form">
        <div class="sk-chat-meta">
            <select id="skChatTujuan" class="sk-select" data-typography-preserve title="Tujuan pesan" aria-label="Tujuan pesan"></select>
            @if($skBisaGambar)
            <label class="sk-lampiran" title="Lampirkan gambar (JPG/PNG/WebP, maks. 4 MB)" aria-label="Lampirkan gambar">
                <input type="file" id="skChatGambar" accept="image/jpeg,image/png,image/webp" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.5l-8.6 8.6a6 6 0 0 1-8.5-8.5l8.7-8.7a4 4 0 0 1 5.7 5.7l-8.7 8.7a2 2 0 0 1-2.8-2.8l8-8"/></svg>
            </label>
            @endif
            <label class="sk-lampiran" title="Lampirkan file (PDF, DOCX, XLSX, PPTX, TXT, JPG, PNG, WebP; maks. 10 MB)" aria-label="Lampirkan file dokumen atau gambar">
                <input type="file" id="skChatBerkas" accept=".pdf,.docx,.xlsx,.pptx,.txt,.jpg,.jpeg,.png,.webp,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.presentationml.presentation,text/plain,image/jpeg,image/png,image/webp" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3.5H7A1.5 1.5 0 0 0 5.5 5v14A1.5 1.5 0 0 0 7 20.5h10a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3.5V8h4.5"/><path d="M12 11.5v5M9.5 14h5"/></svg>
            </label>
        </div>
        <div class="sk-chat-baris">
            <textarea id="skChatIsi" rows="2" maxlength="2000" data-typography-preserve placeholder="Tulis pesan..." title="Enter untuk kirim, Shift+Enter untuk baris baru" aria-label="Isi pesan"></textarea>
            <button type="submit" class="sk-btn" id="skChatKirim">Kirim</button>
        </div>
    </form>
</div>

<div id="skToast" class="sk-toast" role="status" aria-live="polite"></div>

<script>
(function () {
    if (window.__orionChatStickyInit) return;
    window.__orionChatStickyInit = true;

    var SUMBER = {
        chat: @json(route('chat.pesan')),
        kirim: @json(route('chat.kirim')),
        ubah: @json(route('chat.update', ['id' => '__id__'])),
        hapus: @json(route('chat.hapus', ['id' => '__id__'])),
        baca: @json(route('chat.baca')),
        tujuan: @json(route('chat.tujuan')),
        catatan: @json(route('catatan.index')),
        tambahCatatan: @json(route('catatan.store')),
        konsumen: @json(route('catatan.konsumen')),
        pesanan: @json(route('catatan.pesanan'))
    };

    var meta = document.querySelector('meta[name="csrf-token"]');
    var CSRF = meta ? (meta.getAttribute('content') || '') : '';
    var $ = function (id) { return document.getElementById(id); };

    function pesanGalat(r, j) {
        if (j && typeof j.message === 'string' && j.message !== '') return j.message;
        var errors = j && j.errors;
        if (errors && typeof errors === 'object') {
            for (var k in errors) {
                if (!Object.prototype.hasOwnProperty.call(errors, k)) continue;
                var v = errors[k];
                if (Array.isArray(v) && v.length && v[0]) return String(v[0]);
                if (typeof v === 'string' && v !== '') return v;
            }
        }
        return 'Gagal memuat (' + r.status + ')';
    }

    function api(url, opsi) {
        opsi = opsi || {};
        var method = (opsi.method || 'GET').toUpperCase();
        if (method !== 'GET' && !CSRF) {
            return Promise.reject(new Error('Sesi berakhir. Muat ulang halaman sebelum mengirim.'));
        }

        var kepala = Object.assign({
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }, opsi.headers || {});
        if (method !== 'GET') kepala['X-CSRF-TOKEN'] = CSRF;
        opsi.headers = kepala;
        opsi.credentials = 'same-origin';

        return fetch(url, opsi).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) throw new Error(pesanGalat(r, j));
                return j;
            });
        });
    }

    function toast(teks) {
        var t = $('skToast');
        if (!t) return;
        t.textContent = teks;
        t.classList.add('sk-tampil');
        clearTimeout(t.__timer);
        t.__timer = setTimeout(function () { t.classList.remove('sk-tampil'); }, 4200);
    }

    function keadaan(wadah, teks, galat) {
        if (!wadah) return;
        wadah.textContent = '';
        var el = document.createElement('div');
        el.className = 'sk-state' + (galat ? ' sk-state-galat' : '');
        el.textContent = teks;
        wadah.appendChild(el);
    }

    function bersihkanKeadaan(wadah) {
        if (!wadah) return;
        var state = wadah.querySelector('.sk-state');
        if (state) state.remove();
    }

    var audio = null;
    var suaraAktif = true;
    var suaraTerakhir = 0;
    try { suaraAktif = localStorage.getItem('sk_suara_notifikasi') !== '0'; } catch (e) {}

    function siapkanAudio() {
        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return null;
            if (!audio) audio = new Ctx();
            if (audio.state === 'suspended' && audio.resume) audio.resume();
            return audio;
        } catch (e) { return null; }
    }

    // Autoplay diblokir sampai ada interaksi. Buka AudioContext pada interaksi pertama.
    ['pointerdown', 'keydown'].forEach(function (ev) {
        document.addEventListener(ev, function sekali() {
            siapkanAudio();
            document.removeEventListener(ev, sekali);
        }, { passive: true });
    });

    function bunyiNotifikasi(jenis) {
        if (!suaraAktif) return;
        var ctx = siapkanAudio();
        if (!ctx) return;
        var sekarang = Date.now();
        if (sekarang - suaraTerakhir < 700) return;
        suaraTerakhir = sekarang;
        var nada = jenis === 'catatan' ? [523, 659] : [659, 880];
        var mulai = ctx.currentTime;
        nada.forEach(function (freq, i) {
            try {
                var os = ctx.createOscillator();
                var gain = ctx.createGain();
                var t = mulai + i * 0.13;
                os.type = 'sine';
                os.frequency.value = freq;
                gain.gain.setValueAtTime(0.0001, t);
                gain.gain.exponentialRampToValueAtTime(0.09, t + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.16);
                os.connect(gain); gain.connect(ctx.destination);
                os.start(t); os.stop(t + 0.18);
            } catch (e) { /* audio tidak wajib */ }
        });
    }

    function bip() { bunyiNotifikasi('chat'); }

    function perbaruiTombolSuara() {
        var b = $('skChatSuara');
        if (!b) return;
        b.setAttribute('aria-pressed', suaraAktif ? 'true' : 'false');
        b.title = suaraAktif ? 'Matikan suara notifikasi' : 'Aktifkan suara notifikasi';
        b.setAttribute('aria-label', b.title);
        var on = b.querySelector('.sk-suara-on');
        var off = b.querySelector('.sk-suara-off');
        if (on) on.style.display = suaraAktif ? '' : 'none';
        if (off) off.style.display = suaraAktif ? 'none' : '';
    }
    perbaruiTombolSuara();

    /* ---------------- NOTIFIKASI ----------------
       Notice "kalau ada chat masuk" saat tidak membuka aplikasi:
       - judul tab + badge taskbar (Badging API) menampilkan angka belum dibaca;
       - notifikasi browser (OS) muncul kalau tab tidak fokus; hilang saat dibaca;
       - polling tetap berjalan di background agar angka tetap update.
       Lihat setBadge() + kabari(). */

    var judulAsli = '';
    var notifAktif = [];

    function setAppBadge(n) {
        try {
            if (!navigator) return;
            if (n > 0 && typeof navigator.setAppBadge === 'function') navigator.setAppBadge(n);
            else if (navigator.clearAppBadge && typeof navigator.clearAppBadge === 'function') navigator.clearAppBadge();
        } catch (e) { /* Badging API tidak wajib */ }
    }

    function perbaruiJudul(n) {
        try {
            var asli = judulAsli || document.title;
            document.title = n > 0 ? '(' + (n > 99 ? '99+' : n) + ') Chat Tim - ' + asli : asli;
        } catch (e) {}
    }

    function tutupNotifAktif() {
        notifAktif.forEach(function (n) { try { n.close(); } catch (e) {} });
        notifAktif = [];
    }

    function kabari(judul, isi) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        if (document.visibilityState === 'visible') return;
        try {
            var n = new Notification(judul, { body: isi || '', tag: 'orion-chat-sticky', renotify: true });
            n.onclick = function () { try { window.focus(); } catch (e) {} bukaChat(); try { n.close(); } catch (e) {} };
            notifAktif.push(n);
        } catch (e) { /* abaikan */ }
    }

    /* ---------------- CHAT ---------------- */
    var chatId = 0;
    var chatSiap = false;
    var chatBuka = false;
    var chatBelum = 0;
    var chatGagal = false;
    var sudahRender = {};
    var petaPesan = {};
    var stickyBuka = false;
    var pemicuTerakhir = null;

    function formatUkuran(n) {
        n = Number(n) || 0;
        if (n >= 1048576) return (n / 1048576).toFixed(1).replace('.', ',') + ' MB';
        if (n >= 1024) return Math.round(n / 1024) + ' KB';
        return n + ' B';
    }

    function setBadge(n) {
        chatBelum = n;
        ['skChatBadge', 'skChatFabBadge'].forEach(function (id) {
            var el = $(id);
            if (!el) return;
            el.textContent = n > 99 ? '99+' : String(n);
            el.hidden = n <= 0;
        });
        perbaruiJudul(n);
        setAppBadge(n);
        if (n <= 0) tutupNotifAktif();
    }

    function pasangAvatar(ava, p) {
        ava.textContent = '';
        if (!p.foto) {
            ava.textContent = p.inisial || '?';
            return;
        }
        var im = document.createElement('img');
        im.alt = '';
        im.loading = 'lazy';
        im.decoding = 'async';
        im.referrerPolicy = 'no-referrer';
        // UI chat memakai endpoint scoped, bukan URL /storage/profil langsung.
        // Kalau berkas hilang, inisial muncul daripada ikon gambar rusak.
        im.addEventListener('error', function () {
            if (im.parentNode) im.parentNode.removeChild(im);
            ava.textContent = p.inisial || '?';
        });
        im.src = p.foto;
        ava.appendChild(im);
    }

    function aksiPesan(baris, p) {
        var aksi = document.createElement('div');
        aksi.className = 'sk-aksi-pesan';
        var data = petaPesan[p.id] || p;

        if (data.bisa_ubah) {
            var ubah = document.createElement('button');
            ubah.type = 'button';
            ubah.className = 'sk-mini';
            ubah.textContent = 'Ubah';
            ubah.setAttribute('aria-label', 'Ubah pesan');
            ubah.addEventListener('click', function () { bukaUbahPesan(baris, p.id); });
            aksi.appendChild(ubah);
        }
        if (data.bisa_hapus) {
            var hapus = document.createElement('button');
            hapus.type = 'button';
            hapus.className = 'sk-mini sk-hapus';
            hapus.textContent = 'Hapus';
            hapus.setAttribute('aria-label', 'Hapus pesan');
            hapus.addEventListener('click', function () { hapusPesan(p.id); });
            aksi.appendChild(hapus);
        }

        return aksi;
    }

    function sampahPesan(p) {
        var baris = document.createElement('div');
        baris.className = 'sk-msg' + (p.saya ? ' sk-mine' : '');
        baris.dataset.id = p.id;

        var ava = document.createElement('div');
        ava.className = 'sk-ava';
        pasangAvatar(ava, p);

        var wrap = document.createElement('div');
        wrap.className = 'sk-bubble-wrap';

        if (!p.saya) {
            var nama = document.createElement('div');
            nama.className = 'sk-nama';
            nama.textContent = p.nama || 'Pengguna';
            wrap.appendChild(nama);
        }
        if (p.tujuan && p.tujuan !== 'Semua tim') {
            var target = document.createElement('div');
            target.className = 'sk-waktu';
            target.textContent = '→ ' + p.tujuan;
            wrap.appendChild(target);
        }

        var bubble = document.createElement('div');
        bubble.className = 'sk-bubble';
        if (p.isi) {
            var teks = document.createElement('span');
            teks.textContent = p.isi;
            bubble.appendChild(teks);
        }
        if (p.gambar) {
            var g = document.createElement('img');
            g.src = p.gambar;
            g.alt = 'Gambar dari ' + (p.nama || 'pengguna');
            g.loading = 'lazy';
            g.addEventListener('click', function () { window.open(p.gambar, '_blank', 'noopener'); });
            bubble.appendChild(g);
        }
        if (p.berkas) {
            var tautan = document.createElement('a');
            tautan.className = 'sk-file';
            tautan.href = p.berkas.url;
            tautan.rel = 'noopener';
            tautan.setAttribute('download', '');
            tautan.title = 'Unduh ' + p.berkas.nama;
            tautan.textContent = p.berkas.nama;
            var ukuran = document.createElement('span');
            ukuran.className = 'sk-file-ukuran';
            ukuran.textContent = formatUkuran(p.berkas.ukuran);
            bubble.appendChild(tautan);
            bubble.appendChild(ukuran);
        }

        var waktu = document.createElement('div');
        waktu.className = 'sk-waktu';
        try {
            waktu.textContent = new Date(p.waktu).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        } catch (e) { waktu.textContent = ''; }

        wrap.appendChild(bubble);
        wrap.appendChild(waktu);
        if (p.saya) {
            var baca = document.createElement('div');
            baca.className = 'sk-baca' + (p.sudah_dibaca ? ' sk-baca-semua' : '');
            baca.textContent = labelBaca(p);
            wrap.appendChild(baca);
        }
        var aksi = aksiPesan(baris, p);
        if (aksi.childNodes.length) wrap.appendChild(aksi);
        baris.appendChild(ava);
        baris.appendChild(wrap);

        return baris;
    }

    function labelBaca(p) {
        var total = Number(p.dibaca_total) || 0;
        var dibaca = Number(p.dibaca) || 0;
        if (total <= 0) return 'Terkirim';
        if (total === 1) return p.sudah_dibaca ? '✓ Dibaca' : '✓ Terkirim';
        return p.sudah_dibaca ? '✓✓ Dibaca semua' : '✓✓ Dibaca ' + dibaca + '/' + total;
    }

    function dekatBawah(el) {
        return (el.scrollHeight - el.scrollTop - el.clientHeight) < 80;
    }

    function renderPesan(p, diam) {
        if (sudahRender[p.id]) return false;
        sudahRender[p.id] = true;
        petaPesan[p.id] = p;
        var list = $('skChatList');
        if (!list) return false;
        var dekat = dekatBawah(list);
        bersihkanKeadaan(list);
        list.appendChild(sampahPesan(p));
        if (dekat || !diam) list.scrollTop = list.scrollHeight;
        return true;
    }

    function nodePesan(id) {
        var aman = String(id).replace(/[^0-9]/g, '');
        return document.querySelector('#skChatList .sk-msg[data-id="' + aman + '"]');
    }

    function gantiPesanDiData(p) {
        petaPesan[p.id] = p;
        var lama = nodePesan(p.id);
        if (!lama) return;
        lama.replaceWith(sampahPesan(p));
    }

    function hapusPesan(id) {
        if (!window.confirm('Hapus pesan ini?')) return;
        api(SUMBER.hapus.replace('__id__', id), { method: 'DELETE' }).then(function () {
            delete petaPesan[id];
            delete sudahRender[id];
            var baris = nodePesan(id);
            if (baris) baris.remove();
            var list = $('skChatList');
            if (list && !list.querySelector('.sk-msg')) {
                keadaan(list, 'Belum ada pesan. Tulis pesan pertama untuk tim.');
            }
            toast('Pesan dihapus.');
        }).catch(function (e) { toast('Gagal menghapus pesan: ' + e.message); });
    }

    function bukaUbahPesan(baris, id) {
        if (!baris || baris.querySelector('.sk-edit-pesan')) return;
        var p = petaPesan[id];
        if (!p || !p.bisa_ubah) return;
        if (!p.isi) { toast('Pesan ini hanya berisi gambar.'); return; }

        var wrap = baris.querySelector('.sk-bubble-wrap');
        var bubble = baris.querySelector('.sk-bubble');
        if (!wrap || !bubble) return;

        var edit = document.createElement('div');
        edit.className = 'sk-edit-pesan';
        var ta = document.createElement('textarea');
        ta.className = 'sk-textarea';
        ta.rows = 2;
        ta.maxLength = 2000;
        ta.value = p.isi;
        ta.setAttribute('aria-label', 'Ubah isi pesan');
        ta.setAttribute('data-typography-preserve', '');

        var barisTombol = document.createElement('div');
        barisTombol.className = 'sk-aksi-pesan';
        var simpan = document.createElement('button');
        simpan.type = 'button';
        simpan.className = 'sk-mini sk-utama';
        simpan.textContent = 'Simpan';
        var batal = document.createElement('button');
        batal.type = 'button';
        batal.className = 'sk-mini';
        batal.textContent = 'Batal';
        barisTombol.appendChild(simpan);
        barisTombol.appendChild(batal);

        edit.appendChild(ta);
        edit.appendChild(barisTombol);
        bubble.hidden = true;
        wrap.insertBefore(edit, bubble.nextSibling);
        ta.focus();
        try { ta.setSelectionRange(ta.value.length, ta.value.length); } catch (e) { /* abaikan */ }

        ta.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); batal.click(); }
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); simpan.click(); }
        });
        batal.addEventListener('click', function () {
            edit.remove();
            bubble.hidden = false;
        });
        simpan.addEventListener('click', function () {
            var isi = (ta.value || '').trim();
            if (!isi) { toast('Isi pesan tidak boleh kosong.'); ta.focus(); return; }
            simpan.disabled = true;
            api(SUMBER.ubah.replace('__id__', id), {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ isi: isi })
            }).then(function (j) {
                gantiPesanDiData(j.pesan);
                toast('Pesan diperbarui.');
            }).catch(function (e) {
                toast('Gagal mengubah pesan: ' + e.message);
                simpan.disabled = false;
            });
        });
    }

    function muatChat() {
        // Sengaja tetap jalan saat tab tersembunyi (app tidak dibuka) supaya
        // badge + notifikasi tetap update; mark-as-read hanya saat terlihat.
        var idLama = chatId;
        api(SUMBER.chat).then(function (j) {
            var daftar = j.pesan || [];
            var terlihat = {};
            var idTerkecil = 0;
            chatGagal = false;
            var pertama = !chatSiap;
            if (!chatSiap) {
                chatSiap = true;
                if (!daftar.length) keadaan($('skChatList'), 'Belum ada pesan. Tulis pesan pertama untuk tim.');
            }

            daftar.forEach(function (p) {
                var id = Number(p.id) || 0;
                terlihat[String(id)] = true;
                idTerkecil = idTerkecil ? Math.min(idTerkecil, id) : id;
                var lama = petaPesan[id];
                if (lama) {
                    if (JSON.stringify(lama) !== JSON.stringify(p)) gantiPesanDiData(p);
                } else {
                    var baru = renderPesan(p, true);
                    var aktif = document.visibilityState === 'visible' && chatBuka;
                    // pesan baru yang bukan milik sendiri + bukan saat initial load
                    if (baru && !pertama && !p.saya && id > idLama && !aktif) {
                        tampilGelembung(p);
                        kabari('Pesan dari ' + (p.nama || 'Tim'), p.isi || (p.berkas ? 'Mengirim file' : 'Mengirim gambar'));
                        bip();
                    }
                }
                chatId = Math.max(chatId, id);
            });

            Object.keys(petaPesan).forEach(function (k) {
                if (terlihat[k] || (idTerkecil && Number(k) < idTerkecil)) return;
                delete petaPesan[k];
                delete sudahRender[k];
                var baris = nodePesan(k);
                if (baris) baris.remove();
            });

            if (!daftar.length && chatSiap) {
                var listKosong = $('skChatList');
                if (listKosong && !listKosong.querySelector('.sk-msg')) {
                    keadaan(listKosong, 'Belum ada pesan. Tulis pesan pertama untuk tim.');
                }
            }

            // Badge selalu dari hitungan server "belum dibaca". Reset hanya
            // kalau user benar-benar melihat chat (tab fokus + panel terbuka).
            var __cp = $('skChat');
            var aktifTerlihat = document.visibilityState === 'visible' && chatBuka && !!(__cp && __cp.classList.contains('sk-open'));
            if (aktifTerlihat) {
                setBadge(0);
                if (chatId > 0) tandaiBaca();
                var list = $('skChatList');
                if (list) list.scrollTop = list.scrollHeight;
            } else if (typeof j.belum === 'number') {
                setBadge(j.belum);
            }
        }).catch(function (e) {
            if (!chatSiap) {
                keadaan($('skChatList'), 'Pesan gagal dimuat: ' + e.message + '. Coba muat ulang halaman.', true);
            } else if (!chatGagal) {
                chatGagal = true;
                toast('Chat tidak dapat memuat pesan: ' + e.message);
            }
        });
    }

    var bacaTimer = null;
    function tandaiBaca() {
        clearTimeout(bacaTimer);
        bacaTimer = setTimeout(function () {
            if (!chatId) return;
            // Jangan tandai dibaca kalau user tidak melihat chat.
            var __c = $('skChat');
            if (!chatBuka || !(__c && __c.classList.contains('sk-open')) || document.visibilityState !== 'visible') return;
            api(SUMBER.baca, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id_terakhir: chatId })
            }).catch(function () { /* penandaan gagal tidak mengganggu chat */ });
        }, 400);
    }

    var gelembungAktif = null;
    function tutupGelembung() {
        if (gelembungAktif) gelembungAktif.remove();
        gelembungAktif = null;
    }

    function tampilGelembung(p) {
        tutupGelembung();
        var g = document.createElement('button');
        g.type = 'button';
        g.className = 'sk-gelembung';
        var kuat = document.createElement('strong');
        kuat.textContent = p.nama || 'Pesan baru';
        var isi = document.createElement('span');
        isi.textContent = p.isi || (p.berkas ? 'Mengirim file' : 'Mengirim gambar');
        g.appendChild(kuat); g.appendChild(isi);
        g.addEventListener('click', function () { tutupGelembung(); bukaChat(); });
        document.body.appendChild(g);
        gelembungAktif = g;
        setTimeout(function () { if (gelembungAktif === g) tutupGelembung(); }, 7000);
    }

    function bukaChat() {
        var c = $('skChat');
        if (!c) return;
        pemicuTerakhir = document.activeElement;
        tutupGelembung();
        c.inert = false;
        c.classList.remove('sk-closing');
        if (c.__closeTimer) { clearTimeout(c.__closeTimer); c.__closeTimer = null; }
        c.classList.add('sk-open');
        c.setAttribute('aria-hidden', 'false');
        chatBuka = true;
        setBadge(0);
        tandaiBaca();
        var list = $('skChatList');
        if (list) list.scrollTop = list.scrollHeight;
        setTimeout(function () { var i = $('skChatIsi'); if (i) i.focus(); }, 80);
    }

    function tutupChat() {
        var c = $('skChat');
        if (!c) return;
        chatBuka = false;
        clearTimeout(bacaTimer);
        c.setAttribute('aria-hidden', 'true');
        // Animasi tutup: kelas sementara, setelah transisi lepas sk-open & inert.
        c.classList.add('sk-closing');
        var selesai = function () {
            c.classList.remove('sk-open');
            c.classList.remove('sk-closing');
            c.inert = true;
            if (c.__closeTimer) { clearTimeout(c.__closeTimer); c.__closeTimer = null; }
        };
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduced) { selesai(); }
        else { c.__closeTimer = setTimeout(selesai, 240); }
        if (pemicuTerakhir && typeof pemicuTerakhir.focus === 'function') pemicuTerakhir.focus();
    }

    /* ---------------- CATATAN ---------------- */
    var catatanData = [];
    var petaKonsumen = {};
    var petaPesanan = {};
    var konsumenId = null;
    var pesananId = null;
    var cariTimer = null;
    var cariPesananTimer = null;

    function kosongkanKonsumen() {
        konsumenId = null;
        var input = $('skKonsumen');
        if (input) input.value = '';
        var bantu = $('skKonsumenBantu');
        if (bantu) bantu.textContent = '';
        var list = $('skKonsumenList');
        if (list) list.textContent = '';
        petaKonsumen = {};
    }

    function kosongkanPesanan() {
        pesananId = null;
        var input = $('skPesanan');
        if (input) input.value = '';
        var bantu = $('skPesananBantu');
        if (bantu) bantu.textContent = '';
        var list = $('skPesananList');
        if (list) list.textContent = '';
        petaPesanan = {};
    }

    function terapkanPesanan(teks) {
        var p = petaPesanan[teks] || null;
        pesananId = p ? p.id : null;
        var bantu = $('skPesananBantu');
        if (bantu) bantu.textContent = p ? ('Terpilih: ' + p.label) : '';
        if (p && p.id_konsumen && !konsumenId) {
            konsumenId = p.id_konsumen;
            var ki = $('skKonsumen');
            if (ki) ki.value = p.konsumen || '';
            var kb = $('skKonsumenBantu');
            if (kb) kb.textContent = p.konsumen ? ('Dari pesanan: ' + p.konsumen) : '';
        }
    }

    function terapkanKonsumen(teks) {
        var p = petaKonsumen[teks] || null;
        konsumenId = p ? p.id : null;
        var bantu = $('skKonsumenBantu');
        if (bantu) bantu.textContent = p ? ('Terpilih: ' + p.label) : '';
    }

    function isiDatalist(list, rows, peta, kunci, label) {
        if (!list) return;
        list.textContent = '';
        peta = {};
        rows.forEach(function (row) {
            var k = kunci(row);
            var opt = document.createElement('option');
            opt.value = k;
            opt.label = label(row);
            list.appendChild(opt);
            peta[k] = row;
        });
        return peta;
    }

    function cariKonsumen(teks) {
        clearTimeout(cariTimer);
        var list = $('skKonsumenList');
        if (!list) return;
        if (teks.trim().length < 2) { list.textContent = ''; return; }
        cariTimer = setTimeout(function () {
            api(SUMBER.konsumen + '?q=' + encodeURIComponent(teks.trim())).then(function (j) {
                petaKonsumen = isiDatalist(
                    list,
                    j.hasil || [],
                    {},
                    function (k) { return k.label || (k.nama + ' — ' + (k.telepon || '')); },
                    function (k) { return k.nama; }
                );
            }).catch(function (e) {
                var bantu = $('skKonsumenBantu');
                if (bantu) bantu.textContent = 'Pencarian gagal: ' + e.message;
            });
        }, 320);
    }

    function cariPesanan(teks) {
        clearTimeout(cariPesananTimer);
        var list = $('skPesananList');
        if (!list) return;
        if (teks.trim().length < 2) { list.textContent = ''; return; }
        cariPesananTimer = setTimeout(function () {
            api(SUMBER.pesanan + '?q=' + encodeURIComponent(teks.trim())).then(function (j) {
                petaPesanan = isiDatalist(
                    list,
                    j.hasil || [],
                    {},
                    function (k) { return k.label || (k.nota + ' — ' + (k.konsumen || '')); },
                    function (k) { return k.nota; }
                );
            }).catch(function (e) {
                var bantu = $('skPesananBantu');
                if (bantu) bantu.textContent = 'Pencarian nota gagal: ' + e.message;
            });
        }, 320);
    }

    function terlambat(n) {
        return !n.selesai && n.ingatkan_pada && new Date(n.ingatkan_pada).getTime() <= Date.now();
    }

    function waktuRingkas(iso) {
        if (!iso) return '';
        try {
            return new Date(iso).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
        } catch (e) { return ''; }
    }

    function bukaWa(tautan) {
        if (!tautan) return;
        // Dipanggil di dalam user gesture agar popup blocker tidak menolak.
        var a = document.createElement('a');
        a.href = tautan;
        a.target = '_blank';
        a.rel = 'noopener';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    function kartuCatatan(n) {
        var kartu = document.createElement('div');
        kartu.className = 'sk-card' + (n.selesai ? ' sk-selesai' : '') + (terlambat(n) ? ' sk-terlambat' : '');
        kartu.dataset.warna = n.warna || 'kuning';
        kartu.dataset.id = n.id;

        var atas = document.createElement('div');
        atas.className = 'sk-card-top';

        var cek = document.createElement('button');
        cek.type = 'button';
        cek.className = 'sk-cek' + (n.selesai ? ' sk-on' : '');
        cek.title = n.selesai ? 'Tandai belum selesai' : 'Tandai selesai';
        cek.setAttribute('aria-label', cek.title);
        if (n.selesai) {
            cek.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
        }
        cek.addEventListener('click', function () { ubahCatatan(n.id, { selesai: !n.selesai }).catch(function () {}); });

        var judul = document.createElement('div');
        judul.className = 'sk-card-judul';
        judul.textContent = n.judul || '(tanpa judul)';

        atas.appendChild(cek);
        atas.appendChild(judul);
        kartu.appendChild(atas);

        if (n.isi) {
            var isi = document.createElement('div');
            isi.className = 'sk-card-isi';
            isi.textContent = n.isi;
            kartu.appendChild(isi);
        }

        var meta = document.createElement('div');
        meta.className = 'sk-card-meta';
        if (n.konsumen) {
            var chip = document.createElement('span');
            chip.className = 'sk-chip';
            chip.textContent = n.konsumen;
            meta.appendChild(chip);
        }
        if (n.telepon) {
            var tel = document.createElement('span');
            tel.className = 'sk-chip';
            tel.textContent = n.telepon;
            meta.appendChild(tel);
        }
        if (n.nota) {
            var notaChip = document.createElement('span');
            notaChip.className = 'sk-chip';
            notaChip.textContent = n.nota;
            meta.appendChild(notaChip);
        }
        if (n.ingatkan_pada) {
            var waktu = document.createElement('span');
            waktu.className = 'sk-chip' + (terlambat(n) ? ' sk-lewat' : '');
            waktu.textContent = (terlambat(n) ? 'Terlambat · ' : 'Ingat · ') + waktuRingkas(n.ingatkan_pada);
            meta.appendChild(waktu);
        }
        if (n.sticky) {
            var pin = document.createElement('span');
            pin.className = 'sk-chip';
            pin.textContent = 'Sticky';
            meta.appendChild(pin);
        }
        if (meta.childNodes.length) kartu.appendChild(meta);

        var aksi = document.createElement('div');
        aksi.className = 'sk-card-aksi';
        if (n.wa) {
            var wa = document.createElement('a');
            wa.className = 'sk-mini sk-utama';
            wa.href = n.wa;
            wa.target = '_blank';
            wa.rel = 'noopener';
            wa.textContent = 'WhatsApp';
            aksi.appendChild(wa);
        }
        if (n.wa_selesai && !n.selesai) {
            var cepat = document.createElement('button');
            cepat.type = 'button';
            cepat.className = 'sk-mini sk-utama';
            cepat.textContent = 'Selesai & WA';
            cepat.title = 'Tandai selesai lalu buka WhatsApp dengan pesan siap kirim';
            cepat.addEventListener('click', function () {
                bukaWa(n.wa_selesai);
                ubahCatatan(n.id, { selesai: true }).catch(function () {});
            });
            aksi.appendChild(cepat);
        }
        var pinBtn = document.createElement('button');
        pinBtn.type = 'button';
        pinBtn.className = 'sk-mini' + (n.sticky ? ' sk-utama' : '');
        pinBtn.textContent = n.sticky ? 'Lepas Sticky' : 'Jadikan Sticky';
        pinBtn.addEventListener('click', function () { ubahCatatan(n.id, { is_sticky: !n.sticky }).catch(function () {}); });
        aksi.appendChild(pinBtn);

        var hapus = document.createElement('button');
        hapus.type = 'button';
        hapus.className = 'sk-mini sk-hapus';
        hapus.textContent = 'Hapus';
        hapus.addEventListener('click', function () {
            if (!window.confirm('Hapus catatan "' + (n.judul || '') + '"?')) return;
            hapusCatatan(n.id);
        });
        aksi.appendChild(hapus);
        kartu.appendChild(aksi);

        return kartu;
    }

    var WARNA_STICKY = { kuning: '#F2B565', hijau: '#0B7A5F', biru: '#04727E', merah: '#A5501D', ungu: '#3F4F47' };

    function setStickyBuka(buka) {
        stickyBuka = !!buka;
        var wadah = $('skStickyFloat');
        if (wadah) wadah.classList.toggle('sk-buka', stickyBuka);
        var tombol = $('skStickyIsland');
        if (tombol) tombol.setAttribute('aria-expanded', stickyBuka ? 'true' : 'false');
    }

    function renderStickyFloat() {
        var wadah = $('skStickyFloat');
        if (!wadah) return;
        wadah.textContent = '';
        wadah.hidden = true;
        var sticky = catatanData.filter(function (n) { return !!n.sticky && !n.selesai; });
        if (!sticky.length) { setStickyBuka(false); return; }
        wadah.hidden = false;

        var isi = document.createElement('div');
        isi.id = 'skStickyIsi';
        isi.className = 'sk-sticky-island-isi';

        var tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.id = 'skStickyIsland';
        tombol.className = 'sk-sticky-island';
        tombol.setAttribute('aria-controls', 'skStickyIsi');
        tombol.setAttribute('aria-expanded', stickyBuka ? 'true' : 'false');
        tombol.setAttribute('aria-label', 'Catatan dipin: ' + sticky.length + '. Ketuk untuk membuka.');

        var titik = document.createElement('span');
        titik.className = 'sk-sticky-island-titik';
        titik.style.setProperty('--sk-warna', WARNA_STICKY[sticky[0].warna] || WARNA_STICKY.kuning);
        var teks = document.createElement('span');
        teks.className = 'sk-sticky-island-teks';
        teks.textContent = sticky[0].judul || '(tanpa judul)';
        var label = document.createElement('span');
        label.className = 'sk-sticky-island-label';
        label.textContent = sticky.length + ' dipin';
        tombol.appendChild(titik);
        tombol.appendChild(teks);
        tombol.appendChild(label);
        tombol.addEventListener('click', function () { setStickyBuka(!stickyBuka); });

        wadah.appendChild(tombol);
        wadah.appendChild(isi);
        if (stickyBuka) wadah.classList.add('sk-buka');

        sticky.forEach(function (n) {
            var card = document.createElement('div');
            card.className = 'sk-sticky-card';
            card.dataset.id = n.id;
            var warna = WARNA_STICKY[n.warna] || WARNA_STICKY.kuning;
            card.style.setProperty('--sk-warna', warna);

            var judul = document.createElement('div');
            judul.className = 'sk-sticky-judul';
            judul.textContent = n.judul || '(tanpa judul)';
            card.appendChild(judul);

            if (n.terlambat) {
                var telat = document.createElement('span');
                telat.className = 'sk-chip sk-lewat';
                telat.textContent = 'Terlambat';
                card.appendChild(telat);
            }
            if (n.isi) {
                var isiCatatan = document.createElement('div');
                isiCatatan.className = 'sk-sticky-isi';
                isiCatatan.textContent = n.isi;
                card.appendChild(isiCatatan);
            }
            if (n.nota) {
                var nota = document.createElement('div');
                nota.className = 'sk-sticky-isi';
                nota.textContent = 'Nota: ' + n.nota;
                card.appendChild(nota);
            }
            if (n.konsumen || n.telepon) {
                var meta = document.createElement('div');
                meta.className = 'sk-sticky-isi';
                meta.textContent = [n.konsumen, n.telepon].filter(Boolean).join(' · ');
                card.appendChild(meta);
            }

            var aksi = document.createElement('div');
            aksi.className = 'sk-sticky-aksi';
            if (n.wa_selesai) {
                var wa = document.createElement('button');
                wa.type = 'button';
                wa.className = 'sk-mini sk-utama';
                wa.textContent = 'Selesai & WA';
                wa.addEventListener('click', function () {
                    bukaWa(n.wa_selesai);
                    ubahCatatan(n.id, { selesai: true }).catch(function () {});
                });
                aksi.appendChild(wa);
            }
            var lepas = document.createElement('button');
            lepas.type = 'button';
            lepas.className = 'sk-mini';
            lepas.textContent = 'Lepas Sticky';
            lepas.addEventListener('click', function () { ubahCatatan(n.id, { is_sticky: false }).catch(function () {}); });
            aksi.appendChild(lepas);

            var selesai = document.createElement('button');
            selesai.type = 'button';
            selesai.className = 'sk-mini';
            selesai.textContent = 'Tandai selesai';
            selesai.addEventListener('click', function () { ubahCatatan(n.id, { selesai: true }).catch(function () {}); });
            aksi.appendChild(selesai);
            card.appendChild(aksi);
            isi.appendChild(card);
        });
    }

    function renderCatatan() {
        var wadah = $('skNoteList');
        if (!wadah) return;
        wadah.textContent = '';
        renderStickyFloat();
        if (!catatanData.length) {
            keadaan(wadah, 'Belum ada catatan. Tekan + untuk menambah pengingat konsumen.');
            return;
        }
        catatanData.forEach(function (n) { wadah.appendChild(kartuCatatan(n)); });
    }

    function muatCatatan() {
        if (document.visibilityState !== 'visible') return;
        api(SUMBER.catatan).then(function (j) {
            catatanData = j.catatan || [];
            renderCatatan();
            cekPengingat();
        }).catch(function (e) {
            keadaan($('skNoteList'), 'Catatan gagal dimuat: ' + e.message + '. Coba muat ulang halaman.', true);
        });
    }

    function cekPengingat() {
        var kunci = 'orion_sk_ingat';
        var sudah = [];
        try { sudah = JSON.parse(localStorage.getItem(kunci) || '[]'); } catch (e) { sudah = []; }
        if (!Array.isArray(sudah)) sudah = [];
        var berubah = false;

        catatanData.forEach(function (n) {
            if (!terlambat(n)) return;
            if (sudah.indexOf(n.id) >= 0) return;
            sudah.push(n.id);
            berubah = true;
            var konsumenTeks = n.konsumen
                ? ('Konsumen: ' + n.konsumen + (n.telepon ? ' · ' + n.telepon : ''))
                : (n.isi || '');
            toast('Pengingat: ' + (n.judul || 'Catatan') + (n.telepon ? ' · ' + n.telepon : ''));
            kabari('Pengingat: ' + (n.judul || 'Catatan'), konsumenTeks);
            bunyiNotifikasi('catatan');
        });

        if (berubah) {
            try { localStorage.setItem(kunci, JSON.stringify(sudah.slice(-200))); } catch (e) {}
        }

        var ada = catatanData.some(terlambat);
        ['skNoteDot', 'skNoteFabDot'].forEach(function (id) {
            var el = $(id);
            if (el) el.hidden = !ada;
        });
    }

    function gantiCatatanDiData(n) {
        for (var i = 0; i < catatanData.length; i++) {
            if (catatanData[i].id === n.id) { catatanData[i] = n; return; }
        }
        catatanData.unshift(n);
    }

    function ubahCatatan(id, data) {
        return api(SUMBER.catatan + '/' + id, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        }).then(function (j) {
            gantiCatatanDiData(j.catatan);
            renderCatatan();
            cekPengingat();
            return j;
        }).catch(function (e) {
            toast('Gagal memperbarui catatan: ' + e.message);
            throw e;
        });
    }

    function hapusCatatan(id) {
        api(SUMBER.catatan + '/' + id, { method: 'DELETE' }).then(function () {
            catatanData = catatanData.filter(function (n) { return n.id !== id; });
            renderCatatan();
            cekPengingat();
        }).catch(function (e) { toast('Gagal menghapus catatan: ' + e.message); });
    }

    function bukaCatatan() {
        var p = $('skPanel');
        if (!p) return;
        pemicuTerakhir = document.activeElement;
        p.inert = false;
        p.classList.add('sk-open');
        p.setAttribute('aria-hidden', 'false');
        muatCatatan();
        setTimeout(function () { var j = $('skJudul'); if (j && !$('skNoteForm').hidden) j.focus(); }, 80);
    }

    function tutupCatatan() {
        var p = $('skPanel');
        if (!p) return;
        p.classList.remove('sk-open');
        p.setAttribute('aria-hidden', 'true');
        p.inert = true;
        if (pemicuTerakhir && typeof pemicuTerakhir.focus === 'function') pemicuTerakhir.focus();
    }

    /* ---------------- INISIALISASI ---------------- */
    function siapkan() {
        judulAsli = document.title;
        var pasang = function (id, fn) { var el = $(id); if (el) el.addEventListener('click', fn); };
        pasang('skRailNote', bukaCatatan);
        pasang('skFabNote', bukaCatatan);
        pasang('skRailChat', bukaChat);
        pasang('skFabChat', bukaChat);
        pasang('skPanelTutup', tutupCatatan);
        pasang('skChatTutup', tutupChat);

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (chatBuka) { tutupChat(); return; }
            var p = $('skPanel');
            if (p && p.classList.contains('sk-open')) { tutupCatatan(); return; }
            if (stickyBuka) setStickyBuka(false);
        });

        var form = $('skNoteForm');
        var baru = $('skNoteBaru');
        var batal = $('skNoteBatal');
        if (baru && form) baru.addEventListener('click', function () {
            form.hidden = !form.hidden;
            if (!form.hidden) { var j = $('skJudul'); if (j) j.focus(); }
        });
        if (batal && form) batal.addEventListener('click', function () {
            form.hidden = true;
            form.reset();
            kosongkanKonsumen();
            kosongkanPesanan();
        });

        var inputKonsumen = $('skKonsumen');
        if (inputKonsumen) {
            inputKonsumen.addEventListener('input', function () {
                terapkanKonsumen(inputKonsumen.value);
                cariKonsumen(inputKonsumen.value);
            });
            inputKonsumen.addEventListener('change', function () { terapkanKonsumen(inputKonsumen.value); });
        }

        var inputPesanan = $('skPesanan');
        if (inputPesanan) {
            inputPesanan.addEventListener('input', function () {
                terapkanPesanan(inputPesanan.value);
                cariPesanan(inputPesanan.value);
            });
            inputPesanan.addEventListener('change', function () { terapkanPesanan(inputPesanan.value); });
        }

        if (form) form.addEventListener('submit', function (e) {
            e.preventDefault();
            var judulEl = $('skJudul');
            var tombol = $('skNoteSimpan');
            if (!judulEl || !tombol) return;
            var judul = (judulEl.value || '').trim();
            if (!judul) { judulEl.focus(); return; }

            var ingat = (($('skIngatkan') && $('skIngatkan').value) || '').trim();
            if (ingat) ingat = ingat.replace('T', ' ');
            if (ingat && ingat.length === 16) ingat += ':00';

            tombol.disabled = true;
            api(SUMBER.tambahCatatan, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    judul: judul,
                    isi: (($('skIsi') && $('skIsi').value) || '').trim() || null,
                    warna: ($('skWarna') && $('skWarna').value) || 'kuning',
                    id_konsumen: konsumenId,
                    id_transaksi: pesananId,
                    ingatkan_pada: ingat || null,
                    is_sticky: !!($('skSticky') && $('skSticky').checked)
                })
            }).then(function (j) {
                catatanData.unshift(j.catatan);
                renderCatatan();
                cekPengingat();
                form.reset();
                kosongkanKonsumen();
                kosongkanPesanan();
                form.hidden = true;
                toast('Catatan disimpan.');
            }).catch(function (err) { toast('Gagal menyimpan catatan: ' + err.message); })
              .then(function () { tombol.disabled = false; });
        });

        var chatForm = $('skChatForm');
        var chatIsi = $('skChatIsi');
        var chatGambar = $('skChatGambar'); // null bila GD tidak aktif
        var preview = $('skChatPreview');
        var previewImg = $('skChatPreviewImg');
        var chatBerkas = $('skChatBerkas');
        var previewBerkas = $('skChatPreviewBerkas');
        var previewBerkasNama = $('skChatPreviewBerkasNama');
        var previewBerkasUkuran = $('skChatPreviewBerkasUkuran');
        var BERKAS_SAH = /\.(pdf|docx|xlsx|pptx|txt|jpe?g|png|webp)$/i;
        var GAMBAR_SAH = /^image\/(jpeg|png|webp)$/i;
        var BATAS_GAMBAR = 4 * 1024 * 1024;
        var chatPanel = $('skChat');

        function terapkanGambarTempel(file) {
            if (!chatGambar || !previewImg) {
                toast('Lampiran gambar tidak aktif di server ini.');
                return;
            }
            if (!GAMBAR_SAH.test(file.type || '')) {
                toast('Gambar yang ditempel harus JPG, PNG, atau WebP.');
                return;
            }
            if (file.size > BATAS_GAMBAR) {
                toast('Ukuran gambar maksimal 4 MB.');
                return;
            }
            var ekstensi = file.type === 'image/png' ? 'png' : (file.type === 'image/webp' ? 'webp' : 'jpg');
            var nama = 'tempelan-' + Date.now() + '.' + ekstensi;
            var gambar = file;
            try {
                gambar = new File([file], nama, { type: file.type, lastModified: Date.now() });
                var dt = new DataTransfer();
                dt.items.add(gambar);
                chatGambar.files = dt.files;
            } catch (e) {
                toast('Browser ini belum mendukung tempel gambar ke lampiran. Simpan gambar lalu pilih berkasnya.');
                return;
            }
            kosongkanBerkas();
            try { previewImg.src = URL.createObjectURL(gambar); } catch (e) {}
            preview.hidden = false;
            toast('Gambar ditempel. Klik Kirim untuk mengirim.');
        }

        if (chatPanel) chatPanel.addEventListener('paste', function (e) {
            var dt = e.clipboardData || (e.originalEvent && e.originalEvent.clipboardData);
            if (!dt) return;
            var items = dt.items || [];
            for (var i = 0; i < items.length; i++) {
                var item = items[i];
                if (item.kind === 'file' && /^image\//i.test(item.type || '')) {
                    var file = item.getAsFile ? item.getAsFile() : null;
                    if (!file) continue;
                    e.preventDefault();
                    terapkanGambarTempel(file);
                    return;
                }
            }
            var files = dt.files || [];
            if (files.length && /^image\//i.test(files[0].type || '')) {
                e.preventDefault();
                terapkanGambarTempel(files[0]);
            }
        });

        function kosongkanGambar() {
            if (chatGambar) chatGambar.value = '';
            if (previewImg) previewImg.src = '';
            if (preview) preview.hidden = true;
        }

        function kosongkanBerkas() {
            if (chatBerkas) chatBerkas.value = '';
            if (previewBerkasNama) previewBerkasNama.textContent = '';
            if (previewBerkasUkuran) previewBerkasUkuran.textContent = '';
            if (previewBerkas) previewBerkas.hidden = true;
        }

        if (chatGambar && previewImg) chatGambar.addEventListener('change', function () {
            var f = chatGambar.files && chatGambar.files[0];
            if (!f) { if (preview) preview.hidden = true; return; }
            kosongkanBerkas();
            try { previewImg.src = URL.createObjectURL(f); } catch (e) {}
            preview.hidden = false;
        });

        if (chatBerkas) chatBerkas.addEventListener('change', function () {
            var f = chatBerkas.files && chatBerkas.files[0];
            if (!f) { if (previewBerkas) previewBerkas.hidden = true; return; }
            if (!BERKAS_SAH.test(f.name || '')) {
                kosongkanBerkas();
                toast('Jenis berkas tidak diizinkan. Gunakan PDF, DOCX, XLSX, PPTX, TXT, JPG, PNG, atau WebP.');
                return;
            }
            if (f.size > 10 * 1024 * 1024) {
                kosongkanBerkas();
                toast('Ukuran berkas maksimal 10 MB.');
                return;
            }
            kosongkanGambar();
            if (previewBerkasNama) previewBerkasNama.textContent = f.name;
            if (previewBerkasUkuran) previewBerkasUkuran.textContent = formatUkuran(f.size);
            if (previewBerkas) previewBerkas.hidden = false;
        });

        var previewBatal = $('skChatPreviewBatal');
        if (previewBatal) previewBatal.addEventListener('click', kosongkanGambar);

        var previewBerkasBatal = $('skChatPreviewBerkasBatal');
        if (previewBerkasBatal) previewBerkasBatal.addEventListener('click', kosongkanBerkas);

        var BATAS_TINGGI_CHAT = 112;
        function ukurChat() {
            if (!chatIsi) return;
            chatIsi.style.height = 'auto';
            var penuh = chatIsi.scrollHeight + 2;
            chatIsi.style.height = Math.min(penuh, BATAS_TINGGI_CHAT) + 'px';
            chatIsi.style.overflowY = penuh > BATAS_TINGGI_CHAT ? 'auto' : 'hidden';
        }

        if (chatIsi) {
            chatIsi.addEventListener('input', ukurChat);
            chatIsi.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (chatForm) chatForm.requestSubmit(); }
            });
            ukurChat();
        }

        if (chatForm && chatIsi) chatForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var isi = (chatIsi.value || '').trim();
            var f = chatGambar && chatGambar.files ? chatGambar.files[0] : null;
            var bf = chatBerkas && chatBerkas.files ? chatBerkas.files[0] : null;
            if (!isi && !f && !bf) return;

            var fd = new FormData();
            if (isi) fd.append('isi', isi);
            if (f) fd.append('gambar', f);
            if (bf) fd.append('berkas', bf);
            var tujuanSelect = $('skChatTujuan');
            var tujuan = (tujuanSelect && tujuanSelect.value) || 'all';
            if (tujuan.indexOf('role:') === 0) fd.append('id_role_target', tujuan.slice(5));
            else if (tujuan.indexOf('user:') === 0) fd.append('id_penerima', tujuan.slice(5));

            var tombol = $('skChatKirim');
            tombol.disabled = true;
            api(SUMBER.kirim, { method: 'POST', body: fd }).then(function (j) {
                renderPesan(j.pesan, false);
                chatId = Math.max(chatId, Number(j.pesan.id) || 0);
                chatIsi.value = '';
                ukurChat();
                kosongkanGambar();
                kosongkanBerkas();
                setBadge(0);
                tandaiBaca();
            }).catch(function (err) { toast('Gagal mengirim pesan: ' + err.message); })
              .then(function () { tombol.disabled = false; });
        });

        var notifBtn = $('skChatNotif');
        if (notifBtn) {
            if (!('Notification' in window)) {
                notifBtn.hidden = true;
            } else if (Notification.permission === 'default') {
                notifBtn.hidden = false;
                notifBtn.addEventListener('click', function () {
                    try {
                        Notification.requestPermission().then(function (p) {
                            if (p === 'granted') { notifBtn.hidden = true; toast('Notifikasi browser aktif.'); }
                            else { toast('Izin notifikasi ditolak.'); }
                        });
                    } catch (e) { toast('Browser ini tidak mendukung notifikasi.'); }
                });
            } else {
                notifBtn.hidden = true;
            }
        }

        var suaraBtn = $('skChatSuara');
        if (suaraBtn) suaraBtn.addEventListener('click', function () {
            suaraAktif = !suaraAktif;
            try { localStorage.setItem('sk_suara_notifikasi', suaraAktif ? '1' : '0'); } catch (e) {}
            perbaruiTombolSuara();
            if (suaraAktif) bunyiNotifikasi('chat');
            toast(suaraAktif ? 'Suara notifikasi aktif.' : 'Suara notifikasi dimatikan.');
        });

        var notifMini = $('skChatNotifMini');
        if (notifMini) notifMini.addEventListener('click', function () {
            notifMini.hidden = true;
            bukaChat();
        });

        var selTujuan = $('skChatTujuan');
        if (selTujuan) {
            api(SUMBER.tujuan).then(function (j) {
                selTujuan.textContent = '';
                (j.tujuan || []).forEach(function (t) {
                    var o = document.createElement('option');
                    o.value = t.tipe === 'role' ? ('role:' + t.id) : (t.tipe === 'user' ? ('user:' + t.id) : 'all');
                    o.textContent = t.label;
                    selTujuan.appendChild(o);
                });
            }).catch(function (e) {
                var o = document.createElement('option');
                o.value = 'all';
                o.textContent = 'Semua tim (daftar tujuan gagal dimuat)';
                selTujuan.appendChild(o);
                toast('Daftar tujuan chat gagal dimuat: ' + e.message);
            });
        }

        muatChat();
        muatCatatan();
        setInterval(muatChat, 6000);
        setInterval(muatCatatan, 30000);

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') { muatChat(); muatCatatan(); }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', siapkan);
    } else {
        siapkan();
    }
})();
</script>
@endauth
