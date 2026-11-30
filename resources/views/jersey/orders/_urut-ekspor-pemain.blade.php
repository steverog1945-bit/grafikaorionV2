{{-- Urutkan pemain di form menurut Master Ukuran + Export CSV dari form.
     Di-include sekali per halaman, bersebelahan dengan _csv-pemain-tools. --}}
<script>
// Urutan option ukuran = urutan sort_order Master Ukuran (formData() mengambil
// jersey_sizes ORDER BY sort_order). Memakai indeks option berarti perubahan
// master langsung tercermin tanpa hard-code daftar ukuran di JS.
function urutkanPemainPerUkuran(btn) {
    const card = btn.closest('.jersey-line-card');
    if (!card) return;
    const tbody = card.querySelector('.tbody-pemain');
    const baris = tbody ? [...tbody.querySelectorAll('.baris-pemain')] : [];
    if (baris.length < 2) return;

    const contoh = baris.find(tr => tr.querySelector('select[name$="[size]"]'));
    const peringkat = new Map();
    let urut = 0;
    contoh?.querySelectorAll('select[name$="[size]"] option').forEach(op => {
        if (!op.value || op.disabled) return;
        if (!peringkat.has(op.value)) peringkat.set(op.value, urut++);
    });

    const nilai = (tr, field) => {
        const el = tr.querySelector(`[name$="[${field}]"]`);
        return el ? String(el.value ?? '').trim() : '';
    };
    const indeksUkuran = tr => {
        const v = nilai(tr, 'size');
        return peringkat.has(v) ? peringkat.get(v) : peringkat.size + 1;
    };

    baris
        .map((tr, posisi) => ({ tr, posisi }))
        .sort((a, b) =>
            indeksUkuran(a.tr) - indeksUkuran(b.tr) ||
            nilai(a.tr, 'player_name').localeCompare(nilai(b.tr, 'player_name'), 'id', { numeric: true, sensitivity: 'base' }) ||
            a.posisi - b.posisi
        )
        // pindahkan node yang sudah ada (bukan insertHTML) supaya nilai input,
        // id, dan name tidak berubah - hanya urutan barisnya saja.
        .forEach(({ tr }) => tbody.appendChild(tr));

    if (typeof jadwalkanPreviewHarga === 'function') jadwalkanPreviewHarga();
    if (typeof jadwalkanPreviewHargaSusulan === 'function') jadwalkanPreviewHargaSusulan();
}

function csvPemainNilaiBaris(tr, field, pakaiLabel = false) {
    const el = tr.querySelector(`[name$="[${field}]"]`);
    if (!el) return '';
    if (pakaiLabel && el.tagName === 'SELECT') {
        return String(el.selectedOptions?.[0]?.textContent ?? '').trim();
    }
    return String(el.value ?? '').trim();
}

function csvPemainKuot(nilai) {
    const teks = String(nilai ?? '');
    return /[;"\r\n]/.test(teks) ? '"' + teks.replace(/"/g, '""') + '"' : teks;
}

// Export KE BALIKAN dari apa yang sedang terlihat di kartu - jadi CSV bisa
// dipakai sebagai cadangan, dipindah ke kartu lain, atau dibuka di spreadsheet.
function csvPemainUnduhData(btn) {
    const card = btn.closest('.jersey-line-card');
    if (!card) return;
    const baris = [...card.querySelectorAll('.tbody-pemain .baris-pemain')];
    if (baris.length === 0) {
        csvPemainTampilkanHasil(card, 'Tidak ada pemain di kartu ini untuk diekspor.', true, 'warn');
        return;
    }

    const kolom = baris.map(tr => [
        csvPemainNilaiBaris(tr, 'player_name'),
        csvPemainNilaiBaris(tr, 'player_number'),
        csvPemainNilaiBaris(tr, 'size', true),
        csvPemainNilaiBaris(tr, 'gender'),
        csvPemainNilaiBaris(tr, 'jersey_sleeve_type_id', true),
        csvPemainNilaiBaris(tr, 'jersey_collar_type_id', true),
    ]);
    const isi = [
        document.getElementById('csv-pemain-template-data').textContent.trim(),
        ...kolom.map(row => row.map(csvPemainKuot).join(';')),
    ].join('\r\n') + '\r\n';

    const nama = csvPemainNilaiBaris(card, 'nama_barang') || 'daftar-pemain';
    const slug = nama.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40) || 'daftar-pemain';
    const blob = new Blob(['\uFEFF' + isi], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `pemain-${slug}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(a.href);

    csvPemainTampilkanHasil(card, `CSV diekspor: ${kolom.length} pemain dari kartu ini.`, false);
}
</script>
