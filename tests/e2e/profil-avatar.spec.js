import { expect, test } from '@playwright/test';

/**
 * Regresi foto profil: avatar di header harus benar-benar termuat.
 *
 * Latar belakang: 2026-12-13 foto profil terarsip keluar repo sehingga
 * <img> tetap dirender (users.foto_profil terisi) tetapi berkasnya hilang -
 * tampil ikon rusak tanpa error 500. Tes ini menangkap kondisi itu dengan
 * tiga lapis: URL mengarah ke /storage/profil/, berkas dibalas HTTP 200,
 * dan gambar selesai dimuat (naturalWidth > 0).
 *
 * Dilewati (skip) hanya bila user yang login memang belum punya foto.
 */

async function masuk(page) {
    await page.goto('/masuk');
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');
    await Promise.all([
        page.waitForURL('**/dashboard'),
        page.locator('form button[type="submit"], form [type="submit"]').first().click(),
    ]);
}

test('foto profil di header benar-benar tampil, bukan ikon rusak', async ({ page, request }) => {
    await masuk(page);

    const avatar = page.locator('#profil-pill-avatar');
    if ((await avatar.count()) === 0) {
        test.skip(true, 'User tanpa foto_profil - tidak ada avatar untuk diuji.');
    }

    await expect(avatar).toBeVisible();

    const src = await avatar.getAttribute('src');
    expect(src).toContain('/storage/profil/');

    const berkas = await request.get(src);
    expect(berkas.status(), `berkas avatar ${src} harus ada`).toBe(200);
    expect((await berkas.body()).length).toBeGreaterThan(0);

    const dimuat = await avatar.evaluate(
        (el) => el.complete && el.naturalWidth > 0 && el.naturalHeight > 0,
    );
    expect(dimuat, 'gambar avatar selesai dimuat (naturalWidth > 0)').toBe(true);
});
