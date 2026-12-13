import { expect, test } from '@playwright/test';

/**
 * Uji input pesanan ujung-ke-ujung lewat POS (/penjualan/kasir):
 * pilih konsumen -> pilih produk -> isi ukuran -> unggah berkas ->
 * tambah ke keranjang -> simpan nota.
 *
 * Butuh staging dengan data uji: StagingFixtureSeeder (admin/admin123),
 * minimal satu konsumen, satu produk aktif yang punya BOM, dan baris
 * setting_harga untuk golongan konsumen itu. Bila data belum ada, tes
 * dilewati dengan pesan jelas - bukan gagal palsu.
 */

test('input pesanan dari POS tersimpan sebagai nota', async ({ page }) => {
    test.setTimeout(180000);

    const errorKonsol = [];
    page.on('pageerror', (e) => errorKonsol.push('pageerror: ' + e.message));
    page.on('console', (m) => {
        if (m.type() !== 'error') return;
        if (m.text().includes('429')) return;
        errorKonsol.push(m.text());
    });

    await page.goto('/masuk');
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');
    await Promise.all([
        page.waitForURL('**/dashboard'),
        page.locator('form [type="submit"]').first().click(),
    ]);

    await page.goto('/penjualan/kasir');
    await page.waitForTimeout(1500);

    // Pilih konsumen pertama lewat kotak cari Select2 (sama seperti pengguna).
    await page.evaluate(() => window.jQuery('#id_konsumen').select2('open'));
    await page.waitForTimeout(1200);
    const opsiKonsumen = page.locator('.select2-results__option');
    test.skip((await opsiKonsumen.count()) === 0, 'Data uji: belum ada konsumen di staging.');
    await opsiKonsumen.first().click();
    await page.waitForTimeout(600);

    const konsumen = await page.evaluate(() => window.jQuery('#id_konsumen').val());
    test.skip(!konsumen, 'Data uji: konsumen tidak terpilih.');

    // Pastikan golongan (tipe harga) terisi dari konsumen; kalau tidak, jangan
    // memaksa - lewati supaya perilaku aplikasi tidak disamarkan.
    const golongan = await page.evaluate(() => {
        const el = document.getElementById('id_golongan_hidden') || document.getElementById('id_golongan');
        return el ? el.value : '';
    });
    test.skip(!golongan, 'Data uji: golongan konsumen belum terisi otomatis.');

    // Pilih kategori pertama yang punya produk, lalu produk pertamanya.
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
                return { kategori: kat, id: val, nama: opsi.text().trim() };
            }
        }
        return null;
    });
    test.skip(!produk, 'Data uji: tidak ada produk aktif untuk dijual.');
    await page.waitForTimeout(1800);

    // Isi ukuran (produk ukuran) atau qty (produk quantity).
    const isian = await page.evaluate(() => {
        const w = (id) => {
            const el = document.getElementById(id);
            return el && el.offsetParent && !el.closest('.hidden');
        };
        if (w('input_p')) { document.getElementById('input_p').value = '100'; document.getElementById('input_l').value = '100'; }
        if (w('input_qty_ukuran')) document.getElementById('input_qty_ukuran').value = '1';
        if (w('input_qty')) document.getElementById('input_qty').value = '1';
        return { p: w('input_p'), qty: w('input_qty') || w('input_qty_ukuran') };
    });
    expect(isian.p || isian.qty).toBeTruthy();

    // Unggah berkas acuan (syarat keranjang). PNG 1x1 piksel.
    await page.setInputFiles('#input_thumbnail', {
        name: 'uji.png',
        mimeType: 'image/png',
        buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'),
    });
    await page.waitForFunction(() => typeof currentThumbnail !== 'undefined' && !!currentThumbnail, null, { timeout: 20000 });

    await page.locator('button[onclick="tambahKeKeranjang()"]').click();
    await expect
        .poll(async () => page.evaluate(() => (typeof cart !== 'undefined' ? cart.length : 0)), { timeout: 15000 })
        .toBeGreaterThan(0);

    const respon = page.waitForResponse(
        (r) => r.request().method() === 'POST' && r.url().includes('/penjualan/store'),
        { timeout: 60000 },
    );
    await page.locator('button[onclick="simpanTransaksi(this)"]').click();
    const resp = await respon;
    expect(resp.status()).toBe(200);
    const hasil = await resp.json();
    expect(hasil.status).toBe('success');
    expect(hasil.nomor_nota).toBeTruthy();

    await expect(page.locator('.swal2-title')).toContainText('Berhasil');
    expect(errorKonsol).toEqual([]);
});
