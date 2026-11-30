{{-- Bantuan isian qty per ukuran: total per kelompok & per barang (live), Enter = ukuran berikutnya. Diinclude sekali per halaman. --}}
<script>
(function () {
    function hitungKartu(kartu) {
        let total = 0;
        kartu.querySelectorAll('.grup-ukuran').forEach(g => {
            let sub = 0;
            g.querySelectorAll('.input-qty-ukuran').forEach(i => { sub += parseInt(i.value) || 0; });
            const el = g.querySelector('.qty-total-grup'); if (el && el.textContent !== String(sub)) el.textContent = sub;
            total += sub;
        });
        const t = kartu.querySelector('.qty-total-line'); if (t && t.textContent !== String(total)) t.textContent = total;
    }

    // Pagar SEBELUM simpan: qty ukuran wajib bilangan bulat >= 0.
    // Server tetap memakai rule `integer`; helper ini hanya memastikan error
    // terlihat di field yang salah dan form tidak jadi reload dulu.
    function tandaiQtySalah(el, salah) {
        el.classList.toggle('ring-2', salah);
        el.classList.toggle('ring-rose-400', salah);
        el.classList.toggle('bg-rose-50/40', salah);
    }
    window.periksaSizeQuantitiesJersey = function (form) {
        const masalah = [];
        form.querySelectorAll('.input-qty-ukuran').forEach(el => {
            tandaiQtySalah(el, false);
            if (el.disabled) return; // mode Daftar Pemain: field tidak dikirim
            const v = String(el.value == null ? '' : el.value).trim();
            if (v !== '' && !/^\d+$/.test(v)) {
                tandaiQtySalah(el, true);
                const kartu = el.closest('.jersey-line-card');
                const no = kartu && kartu.querySelector('.line-number')
                    ? kartu.querySelector('.line-number').textContent.trim()
                    : '?';
                const grup = el.closest('div');
                const label = grup && grup.querySelector('label')
                    ? grup.querySelector('label').textContent.trim()
                    : 'ukuran';
                masalah.push(`Barang #${no}, ukuran ${label}: qty harus bilangan bulat 0, 1, 2, ... (yang diketik: "${v}")`);
            }
        });
        return masalah;
    };

    document.addEventListener('input', e => {
        if (!(e.target.classList && e.target.classList.contains('input-qty-ukuran'))) return;
        const v = String(e.target.value == null ? '' : e.target.value).trim();
        tandaiQtySalah(e.target, v !== '' && !/^\d+$/.test(v));
        const kartu = e.target.closest('.jersey-line-card') || e.target.closest('form') || document;
        hitungKartu(kartu);
    });
    // Enter: pindah ke isian ukuran berikutnya (bukan kirim form).
    document.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || !(e.target.classList && e.target.classList.contains('input-qty-ukuran'))) return;
        e.preventDefault();
        var _wq = e.target.closest('.wrapper-qty-ukuran');
        const semua = [...((_wq && _wq.querySelectorAll) ? _wq.querySelectorAll('.input-qty-ukuran') : [])];
        const nx = semua[semua.indexOf(e.target) + 1];
        if (nx) { nx.focus(); nx.select(); }
    });
    // Hitung awal untuk kartu yang sudah terisi (edit) atau baru ditambahkan.
    function awal() { document.querySelectorAll('.jersey-line-card').forEach(hitungKartu); }
    window.hitungUlangQtyUkuran = awal;
    document.addEventListener('DOMContentLoaded', awal);
    new MutationObserver(awal).observe(document.body, { childList: true, subtree: true });
})();
</script>
