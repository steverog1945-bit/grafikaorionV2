import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

/**
 * Uji total: buka SEMUA route GET tanpa parameter di staging (semua blade
 * yang bisa dicapai), dengan data uji dari StagingFixtureSeeder.
 *
 * Gagal bila ada halaman yang:
 * - membalas 5xx, atau
 * - memuat teks halaman error Laravel, atau
 * - melempar error konsol / error JS (kecuali 429 rate limit).
 *
 * Route 404 yang memang nonaktif (mis. landing page) dicatat sebagai INFO.
 */

function daftarRoute() {
    const json = execSync('php artisan route:list --json', { encoding: 'utf8' });
    return JSON.parse(json)
        .filter((r) => String(r.method).includes('GET'))
        .filter((r) => !String(r.uri).includes('{'))
        .filter((r) => !String(r.uri).includes('logout'))
        .filter((r) => !String(r.uri).endsWith('/csv'))
        .map((r) => {
            const uri = String(r.uri);
            return uri === '/' ? '/' : '/' + uri.replace(/^\/+/, '');
        })
        .filter((uri) => uri !== '/up')
        .filter((v, i, a) => a.indexOf(v) === i);
}

test('semua route GET tampil tanpa error 5xx, error konsol, atau halaman error', async ({ page }) => {
    test.setTimeout(1500000);

    await page.goto('/masuk');
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');
    await Promise.all([
        page.waitForURL('**/dashboard'),
        page.locator('form [type="submit"]').first().click(),
    ]);

    const routes = daftarRoute();
    console.log(`TOTAL_ROUTE=${routes.length}`);

    const gagal = [];
    const info404 = [];
    const infoPlaceholder = [];
    let konsol = [];
    let pageErrors = [];

    page.on('console', (msg) => {
        if (msg.type() !== 'error') return;
        const teks = msg.text();
        if (teks.includes('429')) return;
        konsol.push(teks);
    });
    page.on('pageerror', (err) => pageErrors.push(err.message));

    for (const path of routes) {
        konsol = [];
        pageErrors = [];
        let status = 0;
        try {
            const resp = await page.goto(path, { waitUntil: 'load', timeout: 30000 });
            status = resp ? resp.status() : 0;
            await page.waitForTimeout(250);
        } catch (e) {
            gagal.push({ path, status: 'NAVIGASI GAGAL', detail: String(e).slice(0, 200) });
            continue;
        }

        if (status >= 500) {
            const teks = await page.evaluate(() => (document.body ? document.body.innerText : ''));
            if (status === 503 && teks.includes('API eksternal masih dalam tahap persiapan')) {
                infoPlaceholder.push(path);
                continue;
            }
            gagal.push({ path, status, detail: 'status 5xx' });
            continue;
        }
        if (status === 404) {
            info404.push(path);
            continue;
        }

        const isi = await page.evaluate(() => (document.body ? document.body.innerText : ''));
        const errorHalaman = /Terjadi Kesalahan|Internal Server Error|Whoops|SQLSTATE|Undefined variable|Call to a member function|Class .* not found/.test(isi);
        // /log-aplikasi memang menampilkan isi laravel.log; baris log yang
        // berisi teks error (termasuk SQLSTATE dari kegagalan lama) adalah
        // isi yang diharapkan, bukan halaman error aplikasi. Status dan
        // error konsol tetap diperiksa.
        if (errorHalaman && path !== '/log-aplikasi') {
            gagal.push({ path, status, detail: 'teks halaman error' });
            continue;
        }
        if (pageErrors.length || konsol.length) {
            gagal.push({ path, status, detail: [...pageErrors, ...konsol].slice(0, 3).join(' | ').slice(0, 300) });
        }
    }

    console.log('INFO_404=' + JSON.stringify(info404));
    console.log('INFO_PLACEHOLDER=' + JSON.stringify(infoPlaceholder));
    const hasil = { total: routes.length, info404, infoPlaceholder, gagal };
    writeFileSync('test-results/sweep.json', JSON.stringify(hasil, null, 2));
    if (gagal.length) console.log('GAGAL=' + JSON.stringify(gagal, null, 2));
    expect(gagal, JSON.stringify(gagal, null, 2)).toEqual([]);
});
