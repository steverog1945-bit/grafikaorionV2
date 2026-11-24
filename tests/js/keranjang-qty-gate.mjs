/**
 * Gate tampilan Qty di kartu keranjang Input Pesanan (sisi peramban).
 *
 * Masalah yang dikunci: kartu hanya menampilkan qty_hitung. Untuk produk
 * 'ukuran' angka itu adalah luas (p x l / 10000 x qty, satuan m2), bukan
 * jumlah barang. Jumlah barang (pcs) hanya muncul setelah nota masuk ke
 * halaman pembayaran, jadi kasir tidak bisa mengeceknya saat menyusun order.
 *
 * Fungsi yang diuji diekstrak LANGSUNG dari create.blade.php, bukan salinan.
 * Jalankan: node tests/js/keranjang-qty-gate.mjs
 */
import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';

const BLADE = path.resolve(process.env.BLADE || 'resources/views/penjualan/create.blade.php');
const src = fs.readFileSync(BLADE, 'utf8');

function ambilFungsi(nama) {
    const m = src.match(new RegExp(`(?:async\\s+)?function\\s+${nama}\\s*\\(`));
    if (!m) throw new Error(`Fungsi ${nama} tidak ditemukan di ${BLADE}.`);
    const mulai = src.indexOf('{', m.index + m[0].length - 1);
    let dalam = 0;
    for (let i = mulai; i < src.length; i++) {
        if (src[i] === '{') dalam++;
        else if (src[i] === '}') {
            dalam--;
            if (dalam === 0) return src.slice(m.index, i + 1);
        }
    }
    throw new Error(`Kurung kurawal fungsi ${nama} tidak seimbang.`);
}

const angkaId = (nilai, maksDesimal) => {
    const n = parseFloat(nilai);
    if (isNaN(n)) return '0';
    return new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: maksDesimal === undefined ? 2 : maksDesimal,
    }).format(n);
};

const labelQty = new Function('angkaId', `
    ${ambilFungsi('labelQtyKeranjang')}
    return labelQtyKeranjang;
`)(angkaId);

const gagal = [];
function cek(label, syarat, detail = '') {
    if (syarat) {
        console.log('OK   ' + label);
    } else {
        console.log('GAGAL ' + label + (detail ? ' :: ' + detail : ''));
        gagal.push(label);
    }
}

// --- 1. Produk 'ukuran': m2 DAN pcs harus sama-sama tampil --------------
{
    const hasil = labelQty({ metode_hitung: 'ukuran', qty_hitung: 2, qty_input: 5 });
    cek(
        'produk ukuran menampilkan m2 dan pcs',
        hasil === 'Qty 2 m&sup2; &middot; 5 pcs',
        hasil
    );
}

// --- 2. Produk per lembar: pcs sudah jadi satuan hitung, jangan dobel ---
{
    const hasil = labelQty({ metode_hitung: 'quantity', qty_hitung: 55, qty_input: 55 });
    cek('produk per lembar menampilkan pcs sekali', hasil === 'Qty 55 pcs', hasil);
}

// --- 3. Jasa tidak diberi label pcs -------------------------------------
{
    const hasil = labelQty({ is_jasa: true, qty_hitung: 3, qty_input: 3 });
    cek('jasa memakai satuan Jasa', hasil === 'Qty 3 Jasa', hasil);
}

// --- 4. Desimal tetap terbaca, tidak dibulatkan diam-diam ---------------
{
    const hasil = labelQty({ metode_hitung: 'ukuran', qty_hitung: 1.25, qty_input: 2.5 });
    cek(
        'desimal m2 dan pcs tidak dibulatkan',
        hasil === 'Qty 1,25 m&sup2; &middot; 2,5 pcs',
        hasil
    );
}

// --- 5. Item lama tanpa qty_input tidak menampilkan "0 pcs" -------------
{
    const hasil = labelQty({ metode_hitung: 'ukuran', qty_hitung: 2 });
    cek('qty_input kosong tidak mengarang angka pcs', hasil === 'Qty 2 m&sup2;', hasil);
}

// --- 6. Kartu benar-benar memakai helper, bukan angka lama --------------
cek(
    'renderCart memanggil labelQtyKeranjang(item)',
    src.includes('${labelQtyKeranjang(item)}'),
    'pemanggilan helper tidak ditemukan di renderCart'
);
cek(
    'tidak ada lagi label Qty lama tanpa satuan',
    !src.includes('Qty ${angkaId(item.qty_hitung, 2)}'),
    'label lama masih dipakai'
);

console.log('');
if (gagal.length) {
    console.log(`HASIL: FAIL (${gagal.length})`);
    process.exit(1);
}
console.log('HASIL: PASS');
