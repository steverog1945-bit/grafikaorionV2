import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    // Base RELATIF. Chunk dinamis (dashboard_tren / dashboard_eksekutif)
    // di-preload lewat helper Vite yang memakai base ini. Dengan base "/"
    // (default), helper menulis "/build/assets/..." - benar hanya bila
    // aplikasi dilayani dari akar domain. Saat aplikasi dibuka lewat
    // sub-direktori (mis. http://localhost/grafikaorionV2/public), ketiga
    // berkas chunk 404 sehingga banner "Sebagian sumber daya aplikasi gagal
    // dimuat" muncul dan chart uPlot tidak pernah dirender. Base "./" membuat
    // URL chunk dihitung relatif terhadap app.js, jadi benar di akar maupun
    // sub-direktori tanpa perlu mengubah APP_URL.
    base: './',
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        // Target browser lama (IE11-era) agar sintaks modern (?. ??, dsb.)
        // ditranspile ke ES5/ES2015 - konsisten dengan aturan R1.
        target: 'es2015',
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
