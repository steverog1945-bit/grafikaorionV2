<?php

use App\Services\ReferensiDayaMesin;
use Illuminate\Database\Migrations\Migration;

/**
 * LENGKAPI DAYA MESIN YANG SUDAH ADA (idempoten, tidak menimpa isian operator)
 *
 * Hanya mencocokkan nama mesin yang sudah ada dan mengisi kolom daya yang
 * masih 0. Tidak menambah aset mesin baru: daftar mesin pemilik sudah final,
 * dan nama pabrikan (CSPMINI1200 = Century Star, Flora 512i = Flora Outdoor)
 * sudah diwakili nama internal, sehingga insert hanya akan membuat duplikat.
 *
 * Sumber: riset publik `DAYA_MESIN_CETAK_SURVEY_20261208.md` (repo erpV3),
 * bukan nameplate fisik dan bukan meter kWh.
 *
 * Sengaja dilewati saat unit test supaya data referensi tidak mengotori
 * fixture test; perilakunya diuji langsung lewat ReferensiDayaMesinTest.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        ReferensiDayaMesin::pasang();
    }

    public function down(): void
    {
        // Data referensi tidak dihapus otomatis: mesin mungkin sudah
        // dipakai produk/order. Hapus manual lewat Master Mesin.
    }
};
