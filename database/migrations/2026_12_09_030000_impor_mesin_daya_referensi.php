<?php

use App\Services\ReferensiDayaMesin;
use Illuminate\Database\Migrations\Migration;

/**
 * IMPOR MESIN + DAYA REFERENSI (idempoten, tidak menimpa isian operator)
 *
 * Menambahkan mesin yang disebut owner tetapi belum ada di master, dan
 * melengkapi daya mesin yang sudah ada HANYA bila kolomnya masih 0.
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
