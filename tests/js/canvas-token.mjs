// Regresi 2026-11-24: thumbnail keranjang tampil sebagai blok hitam.
//
// Sebabnya: canvas 2D tidak mengenal `var(--token)`. Saat fillStyle diisi
// string seperti 'var(--color-slate-100)', nilainya dianggap tidak valid,
// diabaikan, dan fillStyle tetap #000000 - jadi seluruh kotak (dan teksnya)
// jadi hitam. Test ini mengekstrak fungsi placeholder dari partial lalu
// memastikan setiap fillStyle yang dipakai adalah nilai warna sungguhan.
//
// Jalankan: node tests/js/canvas-token.mjs

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const akar = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const berkas = join(akar, 'resources', 'views', 'partials', 'image-compress-script.blade.php');
const sumber = readFileSync(berkas, 'utf8');

const gagal = [];
function cek(label, syarat, detail = '') {
    if (syarat) {
        console.log('OK   ' + label);
    } else {
        console.log('GAGAL ' + label + (detail ? ' :: ' + detail : ''));
        gagal.push(label);
    }
}

// Tidak boleh ada satu pun fillStyle yang masih memakai var(--...).
// Komentar dibuang dulu supaya kalimat penjelasan di atas tidak ikut tertangkap.
const tanpaKomentar = sumber
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .split(/\r?\n/)
    .filter((baris) => !/^\s*\/\//.test(baris))
    .join('\n');
const masihVar = tanpaKomentar.match(/fillStyle\s*=\s*['"]var\(/g) || [];
cek('tidak ada fillStyle = var(--token) di partial', masihVar.length === 0, `${masihVar.length} tersisa`);

// Ekstrak fungsi dengan pencocokan kurung kurawal sederhana.
function ambilFungsi(nama) {
    const awal = sumber.indexOf('function ' + nama + '(');
    if (awal === -1) throw new Error('fungsi ' + nama + ' tidak ditemukan');
    let i = sumber.indexOf('{', awal);
    let dalam = 0;
    for (let j = i; j < sumber.length; j++) {
        if (sumber[j] === '{') dalam++;
        if (sumber[j] === '}') {
            dalam--;
            if (dalam === 0) return sumber.slice(awal, j + 1);
        }
    }
    throw new Error('kurung kurawal fungsi ' + nama + ' tidak seimbang');
}

const TOKEN = {
    '--color-white': '#ffffff',
    '--color-slate-100': '#F1F5F1',
    '--color-slate-500': '#4A5B53',
    '--color-slate-400': '#5F7167',
};

let tokenAktif = { ...TOKEN };
const rekaman = [];

globalThis.getComputedStyle = () => ({
    getPropertyValue: (nama) => tokenAktif[nama] ?? '',
});
globalThis.document = {
    documentElement: {},
    createElement: () => {
        const ctx = {
            font: '',
            textAlign: '',
            textBaseline: '',
            set fillStyle(nilai) { rekaman.push(nilai); },
            get fillStyle() { return ''; },
            fillRect() {},
            fillText() {},
            drawImage() {},
        };
        return {
            width: 0,
            height: 0,
            getContext: () => ctx,
            toBlob: (cb) => cb(new Blob([new Uint8Array([1])], { type: 'image/jpeg' })),
        };
    },
};

const kode = [ambilFungsi('warnaTokenCss'), ambilFungsi('buatThumbnailPlaceholder')].join('\n\n');
const buat = new Function(`${kode}; return buatThumbnailPlaceholder;`)();

await buat('desain.cdr', 400);

cek('warna latar memakai nilai token, bukan var()', rekaman[0] === '#F1F5F1', String(rekaman[0]));
cek('warna teks ekstensi memakai nilai token', rekaman[1] === '#4A5B53', String(rekaman[1]));
cek('warna teks keterangan memakai nilai token', rekaman[2] === '#5F7167', String(rekaman[2]));
cek('tidak ada warna hitam default yang terpakai', rekaman.every((v) => v !== '' && v !== '#000000' && v !== 'black'), JSON.stringify(rekaman));

// Token hilang (tema lama / CSS gagal dimuat): cadangan harus tetap warna sah.
rekaman.length = 0;
tokenAktif = {};
await buat('desain.ai', 400);
cek(
    'token kosong jatuh ke cadangan warna sah, bukan hitam',
    rekaman.every((v) => /^#[0-9a-f]{6}$/i.test(v)),
    JSON.stringify(rekaman)
);

console.log(gagal.length ? `\nHASIL: GAGAL (${gagal.length})` : '\nHASIL: PASS');
process.exit(gagal.length ? 1 : 0);
