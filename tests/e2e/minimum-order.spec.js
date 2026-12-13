import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';

/**
 * Regresi minimum order per dimensi (kasus EXILO 153x20, input 100x48):
 * peringatan di form HARUS muncul bila panjang/lebar di bawah minimum
 * produk — total luas yang memenuhi min_panjang x min_lebar tidak lagi
 * meniadakan peringatan (relaksasi 2026-11-12 bertabrakan dengan penolakan
 * server per-dimensi 2026-11-15; operator dulu tanpa peringatan di form,
 * baru ditolak saat simpan).
 *
 * Tes ini memasang min_panjang/min_lebar pada produk fixture pertama via
 * tinker lalu mengembalikannya.
 */

function tinkerMin(idProduk, p, l) {
    execFileSync('php', [
        'artisan', 'tinker',
        `--execute=DB::table('produk')->where('id_produk', ${Number(idProduk)})->update(['min_panjang' => ${Number(p)}, 'min_lebar' => ${Number(l)}]);`,
    ], { encoding: 'utf8' });
}

test('peringatan minimum order muncul saat panjang di bawah minimum', async ({ page }) => {
    test.setTimeout(120000);

    await page.goto('/masuk');
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');
    await Promise.all([
        page.waitForURL('**/dashboard'),
        page.locator('form [type="submit"]').first().click(),
    ]);

    await page.goto('/penjualan/kasir');
    await page.waitForTimeout(1500);

    await page.evaluate(() => window.jQuery('#id_konsumen').select2('open'));
    await page.waitForTimeout(1200);
    const opsiKonsumen = page.locator('.select2-results__option');
    test.skip((await opsiKonsumen.count()) === 0, 'Data uji: belum ada konsumen di staging.');
    await opsiKonsumen.first().click();
    await page.waitForTimeout(600);

    const produk = await page.evaluate(async () => {
        const $ = window.jQuery;
        const kategori = $('#filter_kategori option')
            .map((i, o) => o.value)
            .get()
            .filter((v) => v && v !== 'all');
        for (const kat of kategori) {
            $('#filter_kategori').val(kat).trigger('change');
            await new Promise((r) => setTimeout(r, 400));
            const opsi = $('#select_produk option').filter((i, o) => o.value).first();
            if (opsi.length) {
                const val = opsi.val();
                $('#select_produk').val(val).trigger('change');
                return { kategori: kat, id: val };
            }
        }
        return null;
    });
    test.skip(!produk, 'Data uji: tidak ada produk aktif untuk dijual.');
    await page.waitForTimeout(1800);

    const metode = await page.evaluate(() => (typeof currentProduk !== 'undefined' && currentProduk) ? currentProduk.metode_hitung : null);
    test.skip(metode !== 'ukuran', 'Data uji: produk pertama bukan metode ukuran.');

    try {
        // Pasang minimum 153x20 (pola STIKER EXILO 153 asli), muat ulang produk.
        tinkerMin(produk.id, 153, 20);
        await page.evaluate((id) => {
            const $ = window.jQuery;
            $('#select_produk').val('').trigger('change');
            $('#select_produk').val(id).trigger('change');
        }, produk.id);
        await page.waitForTimeout(1800);

        // 100x48: panjang di bawah minimum -> peringatan WAJIB tampil.
        // Cek dimensi membaca ukuran mentah dari input (paritas server T4).
        await page.evaluate(async () => {
            document.getElementById('input_p').value = '100';
            document.getElementById('input_l').value = '48';
            await cekMinOrder(100, 48, 1, 0, 0);
        });
        await expect(page.locator('#min_order_warning')).toBeVisible();
        await expect(page.locator('#min_order_warning_detail')).toContainText('panjang min 153 cm (input 100 cm)');

        // 153x48: memenuhi kedua minimum -> peringatan hilang.
        await page.evaluate(async () => {
            document.getElementById('input_p').value = '153';
            document.getElementById('input_l').value = '48';
            await cekMinOrder(153, 48, 1, 0, 0);
        });
        await expect(page.locator('#min_order_warning')).toBeHidden();
    } finally {
        tinkerMin(produk.id, 0, 0);
    }
});
