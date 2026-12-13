import { expect, test } from '@playwright/test';

/**
 * Smoke test alur kritis di staging (data sintetis).
 *
 * Fokus: halaman berat JavaScript (POS dan Monitoring Kasir) benar-benar
 * memuat pustaka JS-nya dan tidak melempar error konsol, bukan sekadar
 * membalas HTTP 200 dari PHP.
 */

let kesalahanKonsol = [];

test.beforeEach(async ({ page }) => {
    kesalahanKonsol = [];
    page.on('pageerror', (err) => kesalahanKonsol.push('pageerror: ' + err.message));
    page.on('console', (msg) => {
        if (msg.type() !== 'error') return;
        const teks = msg.text();
        // 429 bisa muncul saat banyak request beruntun ke staging; bukan bug UI.
        if (teks.includes('429')) return;
        kesalahanKonsol.push(teks);
    });
});

async function masuk(page) {
    await page.goto('/masuk');
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');
    await Promise.all([
        page.waitForURL('**/dashboard'),
        page.locator('form button[type="submit"], form [type="submit"]').first().click(),
    ]);
    await expect(page).toHaveURL(/\/dashboard$/);
}

test('halaman masuk tampil dengan form username dan password', async ({ page }) => {
    await page.goto('/masuk');
    await expect(page.locator('input[name="username"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
    expect(kesalahanKonsol).toEqual([]);
});

test('login admin berhasil dan dashboard tampil tanpa error konsol', async ({ page }) => {
    await masuk(page);
    await expect(page.locator('body')).toContainText('Admin Utama');
    // biarkan skrip dashboard (polling KPI, grafik) berjalan sebentar
    await page.waitForTimeout(1500);
    expect(kesalahanKonsol).toEqual([]);
});

test('POS penjualan memuat jQuery, SweetAlert2, Select2 dan dropdown bisa dibuka', async ({ page }) => {
    await masuk(page);
    await page.goto('/penjualan/kasir');

    const pustaka = await page.evaluate(() => ({
        jquery: !!window.jQuery,
        swal: typeof window.Swal !== 'undefined',
        select2: !!(window.jQuery && window.jQuery.fn && window.jQuery.fn.select2),
    }));
    expect(pustaka).toEqual({ jquery: true, swal: true, select2: true });

    const terbuka = await page.evaluate(async () => {
        const sel = window.jQuery('select').first();
        if (!sel.length) return false;
        sel.select2('open');
        await new Promise((r) => setTimeout(r, 300));
        const buka = !!document.querySelector('.select2-container--open');
        sel.select2('close');
        return buka;
    });
    expect(terbuka).toBe(true);
    expect(kesalahanKonsol).toEqual([]);
});

test('monitoring kasir tampil tanpa error konsol', async ({ page }) => {
    await masuk(page);
    await page.goto('/kasir/monitoring');
    await expect(page.locator('body')).toContainText('Monitoring Kasir');
    await page.waitForTimeout(1000);
    expect(kesalahanKonsol).toEqual([]);
});
