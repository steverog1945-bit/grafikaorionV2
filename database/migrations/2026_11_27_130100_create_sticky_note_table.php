<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan/pengingat pribadi untuk panel kanan.
 *
 * Kolom is_sticky dan id_transaksi sengaja dibuat langsung di sini, bukan
 * migrasi terpisah dengan early-return. Setiap kolom tetap dicek satu per
 * satu supaya instalasi sebagian pun bisa diperbaiki tanpa drop tabel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sticky_note')) {
            Schema::create('sticky_note', function (Blueprint $table) {
                $table->id('id_note');
                $table->unsignedBigInteger('id_user');
                $table->unsignedBigInteger('id_konsumen')->nullable();
                $table->unsignedBigInteger('id_transaksi')->nullable();
                $table->string('judul', 120);
                $table->text('isi')->nullable();
                $table->string('warna', 20)->default('kuning');
                $table->timestamp('ingatkan_pada')->nullable();
                $table->boolean('selesai')->default(false);
                $table->boolean('is_sticky')->default(false);
                $table->timestamps();

                $table->index(['id_user', 'selesai']);
                $table->index(['id_user', 'is_sticky']);
                $table->index('ingatkan_pada');

                $table->foreign('id_user')->references('id_user')->on('users')->cascadeOnDelete();
                $table->foreign('id_konsumen')->references('id_konsumen')->on('konsumen')->nullOnDelete();
                $table->foreign('id_transaksi')->references('id_transaksi')->on('transaksi')->nullOnDelete();
            });

            return;
        }

        if (! Schema::hasColumn('sticky_note', 'id_transaksi')) {
            Schema::table('sticky_note', function (Blueprint $table) {
                $table->unsignedBigInteger('id_transaksi')->nullable()->after('id_konsumen');
                $table->foreign('id_transaksi')->references('id_transaksi')->on('transaksi')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('sticky_note', 'is_sticky')) {
            Schema::table('sticky_note', function (Blueprint $table) {
                $table->boolean('is_sticky')->default(false)->after('selesai');
                $table->index(['id_user', 'is_sticky']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sticky_note');
    }
};
