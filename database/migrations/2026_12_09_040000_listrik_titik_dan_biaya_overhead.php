<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TITIK LISTRIK (3 meteran) + BIAYA OVERHEAD BULANAN + HPP OVERHEAD.
 *
 * Pemilik membayar listrik di tiga titik berbeda, jadi tarif tidak bisa
 * disamakan. Tabel `listrik_titik` menyimpan tagihan rupiah per titik dan
 * kWh rekening (0 = pakai estimasi pemakaian tercatat). `mesin.titik_listrik_id`
 * menghubungkan mesin ke titiknya; `ListrikHpp::terapkanKeMesin()` menulis
 * tarif efektif ke `mesin.tarif_listrik_per_kwh`.
 *
 * `biaya_overhead_bulanan` menyimpan biaya tetap bulanan (air PAM, gaji staf)
 * yang dialokasikan ke HPP per jam mesin. `transaksi_detail.hpp_overhead`
 * menyimpan hasil alokasinya per baris nota (additive, seperti
 * hpp_printing/hpp_curring; `hpp_snapshot` bahan tidak diubah).
 *
 * Migrasi ini hanya membuat skema. TIDAK ada angka tagihan/kWh/gaji/air yang
 * diseed atau di-hardcode; semua nilai diisi operator lewat
 * /pengaturan-tarif-listrik. Pemilik membayar listrik di tiga titik berbeda,
 * tetapi tidak ada titik/nominal yang boleh terbakar di kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('listrik_titik')) {
            Schema::create('listrik_titik', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 150);
                $table->decimal('tagihan_per_bulan', 15, 2)->default(0);
                $table->decimal('kwh_per_bulan', 15, 2)->default(0);
                $table->string('periode', 7)->default('');
                $table->string('catatan', 255)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('mesin') && ! Schema::hasColumn('mesin', 'titik_listrik_id')) {
            Schema::table('mesin', function (Blueprint $table) {
                $table->unsignedBigInteger('titik_listrik_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('biaya_overhead_bulanan')) {
            Schema::create('biaya_overhead_bulanan', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 100);
                $table->string('kategori', 30)->default('lain');
                $table->decimal('nominal', 15, 2)->default(0);
                $table->boolean('aktif')->default(true);
                $table->string('catatan', 255)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('transaksi_detail') && ! Schema::hasColumn('transaksi_detail', 'hpp_overhead')) {
            Schema::table('transaksi_detail', function (Blueprint $table) {
                $table->decimal('hpp_overhead', 15, 2)->default(0);
            });
        }

        // Sengaja TANPA seed angka. Tagihan listrik, kWh, air, gaji, dan
        // pemetaan mesin→titik hanya diisi operator lewat
        // /pengaturan-tarif-listrik dan Master Mesin. Tidak ada hardcode.
    }

    public function down(): void
    {
        if (Schema::hasTable('transaksi_detail') && Schema::hasColumn('transaksi_detail', 'hpp_overhead')) {
            Schema::table('transaksi_detail', function (Blueprint $table) {
                $table->dropColumn('hpp_overhead');
            });
        }

        if (Schema::hasTable('mesin') && Schema::hasColumn('mesin', 'titik_listrik_id')) {
            Schema::table('mesin', function (Blueprint $table) {
                $table->dropColumn('titik_listrik_id');
            });
        }

        Schema::dropIfExists('listrik_titik');
        Schema::dropIfExists('biaya_overhead_bulanan');
    }
};
