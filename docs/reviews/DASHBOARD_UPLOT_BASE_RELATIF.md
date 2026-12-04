# Dashboard uPlot — Base Aset Relatif (perbaikan "Sebagian sumber daya gagal dimuat")

Tanggal: 4 Desember 2026
Branch V2: `feat/fls280-finishing-v2`
Staging uji: `C:\Users\User\AppData\Local\Temp\opencode\orion-fls280-staging`
Status: **SELESAI (scoped)** — bug aset chunk dinamis diperbaiki dan dibuktikan di browser pada dua bentuk URL (akar domain dan sub-direktori). Logika bisnis, pembukuan, stok, laporan, route, dan DB tidak disentuh.

## 1. Gejala

Di dashboard muncul banner:

> Sebagian sumber daya aplikasi gagal dimuat. Muat ulang halaman (Ctrl+F5); bila berulang, hubungi administrator.

Bersamaan dengan itu chart **Order 7 Hari Terakhir** dan **Kas Masuk 7 Hari Terakhir** (uPlot) tidak tampil — area chart kosong, tanpa `<canvas>`. Dashboard Eksekutif (`/eksekutif`) mengalami hal yang sama untuk chart uPlot-nya.

Banner berasal dari penjaga di `resources/views/layouts/app.blade.php`, yang sengaja memunculkan peringatan saat elemen `SCRIPT`/`LINK` gagal dimuat (404).

## 2. Akar masalah

`vite.config.js` memakai `base` bawaan Vite, yaitu `/`. Untuk halaman statis, `@vite` di Laravel memakai `asset()` sehingga URL benar walau aplikasi dilayani dari sub-direktori (mis. `http://localhost/grafikaorionV2/public`).

Masalahnya ada pada **chunk dinamis** (`dashboard_tren.js`, `dashboard_eksekutif.js`) yang di-`import()` dari `app.js`. Helper preload bawaan Vite menulis URL absolut dari `base`:

```js
// build lama (base "/")
const sa = function (t) { return "/build/" + t };
```

Akibatnya, saat aplikasi dibuka lewat sub-direktori:

| Berkas | URL yang diminta | Hasil |
|---|---|---|
| `app.js`, `app.css` | `/grafikaorionV2/public/build/assets/...` | 200 (benar, dari `asset()`) |
| `dashboard_tren-*.js` | `/build/assets/dashboard_tren-*.js` | **404** |
| `uPlot.min-*.js` | `/build/assets/uPlot.min-*.js` | **404** |
| `uPlot-*.css` | `/build/assets/uPlot-*.css` | **404** |

Tiga preload yang 404 itulah yang memicu tiga banner dan membuat `import()` gagal, sehingga uPlot tidak pernah dirender. Di akar domain semua URL kebetulan sama, jadi bug tidak terlihat.

## 3. Reproduksi (sebelum perbaikan)

Staging disajikan dari sub-direktori untuk meniru kondisi nyata:
`http://127.0.0.1:8898/orion-fls280-staging/public/dashboard`
(router `serve-staging-subpath.php`, DB sintetis `percetakan_erp_finishing_testing`, port 3307).

Hasil eval DOM di browser:

```json
{
  "banners": [
    "Sebagian sumber daya aplikasi gagal dimuat. ...",
    "Sebagian sumber daya aplikasi gagal dimuat. ...",
    "Sebagian sumber daya aplikasi gagal dimuat. ..."
  ],
  "orderCanvases": 0,
  "preloads": [
    "http://127.0.0.1:8898/orion-fls280-staging/public/build/assets/app-...js",
    "http://127.0.0.1:8898/build/assets/dashboard_tren-CoUJs1bz.js",
    "http://127.0.0.1:8898/build/assets/uPlot.min-BNBJTLuE.js",
    "http://127.0.0.1:8898/build/assets/uPlot-Saz_VHki.css"
  ]
}
```

Tiga URL tanpa prefix sub-direktori adalah penyebabnya.

## 4. Perbaikan

Satu perubahan konfigurasi di `vite.config.js`:

```js
export default defineConfig({
    base: './',
    // ...
});
```

Dengan base relatif, helper preload berubah menjadi:

```js
// build baru (base "./")
const na = function (t, e) { return new URL(t, e).href };
// dipanggil: ao(() => import("./dashboard_tren-*.js"), deps, import.meta.url)
```

URL chunk kini dihitung relatif terhadap lokasi `app.js` yang sebenarnya, sehingga otomatis benar di akar domain maupun sub-direktori, tanpa mengubah `APP_URL`, route, atau kode Blade.

`public/build` di-`.gitignore` (memang begitu dari awal). Artinya setiap mesin/deploy tetap harus menjalankan `npm run build`; build lokal V2 sudah dijalankan ulang.

## 5. Hasil uji setelah perbaikan

Build ulang: `npm run build` → `✓ 484 modules transformed`, `✓ built`.

| Uji | Sebelum | Sesudah |
|---|---|---|
| `http://127.0.0.1:8899/dashboard` (akar) | chart tampil | chart tampil, 2 canvas, 0 banner |
| `http://127.0.0.1:8898/orion-fls280-staging/public/dashboard` (sub-dir) | 3 banner, 0 canvas | **0 banner, 2 canvas** |
| `http://127.0.0.1:8898/orion-fls280-staging/public/eksekutif` (sub-dir) | chart gagal | 0 banner, 1 canvas |

Preload pada sub-direktori sekarang:

```
http://127.0.0.1:8898/orion-fls280-staging/public/build/assets/dashboard_tren-*.js
http://127.0.0.1:8898/orion-fls280-staging/public/build/assets/uPlot.min-*.js
http://127.0.0.1:8898/orion-fls280-staging/public/build/assets/uPlot-*.css
```

Bukti tangkapan layar chart yang sudah dirender (staging, sub-direktori, 390 px):
`docs/reviews/assets/dashboard-uplot-subpath-fixed.png`

Verifikasi build V2 (statis): chunk dinamis di `public/build/assets/app-Dnilz8g8.js` memanggil
`import("./dashboard_tren-*.js")` dengan `import.meta.url`, dan mapDeps memakai path `./...`.

## 6. Dampak & batas

- **Desktop >=768px**: tidak berubah. Perubahan hanya cara Vite menulis URL berkas build; tidak ada CSS/Blade/logika yang disentuh.
- **Logika bisnis, stok, pembukuan, laporan, route, model, controller, RBAC, service worker**: tidak disentuh.
- **V2 runtime**: tidak dijalankan oleh agen karena aturan keselamatan melarang menjalankan aplikasi yang menyentuh DB/rahasia. Uji visual dilakukan pada staging terisolasi dengan data sintetis.
- **Belum diuji**: browser selain Edge/Chromium di mesin ini; PWA offline setelah build baru (SW cache-first tetap menyimpan per-URL, sehingga berkas hash baru akan diambil dari jaringan).
- Bila pengguna masih melihat banner setelah ini: lakukan hard reload (Ctrl+F5) sekali untuk membuang HTML lama, lalu pastikan `npm run build` dijalankan pada salinan yang dipakai.

## 7. Produksi

Tidak disentuh. Tidak ada merge/deploy. Tidak ada akses `C:\xampp\htdocs\grafikaorion`, `.env`, `oriondb`, kredensial, sertifikat, atau backup.
