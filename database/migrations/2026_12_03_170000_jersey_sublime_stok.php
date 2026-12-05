<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive; tidak mengubah logic `JerseyStokService` kain.
 *
 * Pemakaian Sublime Paper + Tinta Sublime untuk order jersey + snapshot
 * pengeluaran/potongan stok per order. Tanpa baris `jersey_sublime_usage`
 * tidak terjadi apa-apa pada order/stock existing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jersey_sublime_usage')) {
            Schema::create('jersey_sublime_usage', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jersey_order_id')->index();
                $table->unsignedBigInteger('id_bahan')->index();
                // Qty dalam SATUAN STOK bahan (roll / liter / ...), bukan kg kain.
                // SUBLIME PAPER: roll (1 roll = 1,6 m x 100 m = 160 m2).
                // TINTA SUBLIME: liter. Konversi produksi -> stok memakai
                // nilai_konversi master bahan.
                $table->decimal('qty', 15, 4);
                $table->decimal('qty_estimasi', 15, 4)->nullable();
                $table->boolean('is_aktual')->default(true);
                $table->string('sumber')->nullable(); // 'produksi' / 'desain' / ...
                $table->string('catatan')->nullable();
                $table->unsignedBigInteger('id_user')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('jersey_sublime_potong_stok')) {
            Schema::create('jersey_sublime_potong_stok', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jersey_order_id')->index();
                $table->unsignedBigInteger('id_bahan')->index();
                $table->decimal('qty', 15, 4);
                $table->decimal('biaya', 15, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jersey_sublime_potong_stok');
        Schema::dropIfExists('jersey_sublime_usage');
    }
};
