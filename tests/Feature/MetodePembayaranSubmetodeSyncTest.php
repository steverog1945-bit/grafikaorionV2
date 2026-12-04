<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regresi Q3: pilih Transfer/QRIS lewat submetode-btn harus benar-benar
 * memilih radio `metode-transfer` (`metode-label`, getMetodePembayaran(),
 * proses-bayar memakai :checked). Bug lama: `submetode-btn` adalah <button>
 * di dalam <label>, konten interaktif tidak mengaktifkan kontrol yang
 * dilabeli; `pilihSubMetode` hanya mengganti `.value`, bukan `.checked`, dan
 * hanya memanggil calculateInvoice. Akibatnya `metode-tunai` (checked awal)
 * tetap terpilih: metode-label menampilkan "Tunai" & pembayaran tercatat
 * Tunai padahal kasir memilih Transfer. "tidak ada hubungannya dengan
 * koreksi metode."
 */
class MetodePembayaranSubmetodeSyncTest extends TestCase
{
    public function test_pilih_submetode_memilih_radio_metode_transfer_dan_sinkron(): void
    {
        $blade = file_get_contents(base_path('resources/views/kasir/form_pembayaran.blade.php'));
        $this->assertNotFalse($blade);

        // Ambil tubuh function pilihSubMetode.
        $mulai = strpos($blade, 'function pilihSubMetode(mode) {');
        $this->assertNotFalse($mulai, 'pilihSubMetode hilang.');
        $akhir = strpos($blade, 'function toggleBankField', $mulai);
        $body = substr($blade, $mulai, $akhir - $mulai);

        // Nilai dinamis tetap ada.
        $this->assertStringContainsString("radio.value = mode === 'qris' ? 'QRIS BRI' : 'Transfer';", $body);

        // Root cause: radio harus dicentang eksplisit.
        $this->assertStringContainsString('radio.checked = true;', $body);

        // `.checked=true` tidak memicu `change`; sinkron lewat fungsi yang sudah ada.
        $this->assertStringContainsString('onMetodePembayaranChange();', $body);

        // Rekalkulasi langsung tanpa sinkron pill/wrapper-bank dihilangkan.
        $this->assertStringNotContainsString('setTimeout(calculateInvoice, 0);', $body);

        // Tidak ada hubungan dengan koreksi metode di fungsi ini.
        $this->assertStringNotContainsString('koreksi', strtolower($body));
    }

    public function test_metode_label_dibaca_dari_checked_dan_getMetodePembayaran_dari_checked(): void
    {
        $blade = file_get_contents(base_path('resources/views/kasir/form_pembayaran.blade.php'));
        $this->assertNotFalse($blade);

        // metode-label mengikuti kontrol yang :checked.
        $this->assertStringContainsString("document.querySelectorAll('[name=\"metode_pembayaran\"]:checked", $blade);
        // Submit/kembalian membaca radio yang tercentang, bukan teks label.
        $this->assertStringContainsString("document.querySelector('input[name=\"metode_pembayaran\"]:checked')", $blade);
    }
}
