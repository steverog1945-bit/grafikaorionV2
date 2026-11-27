<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat internal antar pengguna yang login.
 *
 * Migrasi ini sengaja menggabungkan pembuatan tabel dan kolom target dari
 * referensi erpV3 menjadi dua berkas guard saja. Alasannya: kelima migrasi
 * lama memakai early-return per berkas, sehingga bila sebuah instalasi hanya
 * sempat menjalankan migrasi dasar, kolom tambahan tidak pernah ditambahkan
 * dan endpoint kembali 500. Di sini keberadaan TIAP kolom dicek terpisah.
 *
 * Gambar tidak pernah disimpan mentah: ChatController mendekode ulang dengan
 * GD lalu menulis JPEG baru, sehingga metadata/payload berkas asli hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_pesan')) {
            Schema::create('chat_pesan', function (Blueprint $table) {
                $table->id('id_pesan');
                $table->unsignedBigInteger('id_pengirim');
                $table->unsignedBigInteger('id_penerima')->nullable();
                $table->unsignedBigInteger('id_role_target')->nullable();
                $table->text('isi')->nullable();
                $table->string('gambar', 160)->nullable();
                $table->timestamp('dibuat_pada')->useCurrent();

                $table->index('dibuat_pada');
                $table->foreign('id_pengirim')->references('id_user')->on('users')->cascadeOnDelete();
                $table->foreign('id_penerima')->references('id_user')->on('users')->nullOnDelete();
                $table->foreign('id_role_target')->references('id_role')->on('roles')->nullOnDelete();
            });
        } else {
            // Instalasi sebagian: tambahkan hanya kolom yang benar-benar belum ada.
            if (! Schema::hasColumn('chat_pesan', 'id_penerima')) {
                Schema::table('chat_pesan', function (Blueprint $table) {
                    $table->unsignedBigInteger('id_penerima')->nullable()->after('id_pengirim');
                    $table->foreign('id_penerima')->references('id_user')->on('users')->nullOnDelete();
                });
            }

            if (! Schema::hasColumn('chat_pesan', 'id_role_target')) {
                Schema::table('chat_pesan', function (Blueprint $table) {
                    $table->unsignedBigInteger('id_role_target')->nullable()->after('id_penerima');
                    $table->foreign('id_role_target')->references('id_role')->on('roles')->nullOnDelete();
                });
            }
        }

        if (! Schema::hasTable('chat_baca')) {
            Schema::create('chat_baca', function (Blueprint $table) {
                $table->unsignedBigInteger('id_user')->primary();
                $table->unsignedBigInteger('id_pesan_terakhir')->default(0);
                $table->timestamp('diperbarui_pada')->useCurrent();

                $table->foreign('id_user')->references('id_user')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_baca');
        Schema::dropIfExists('chat_pesan');
    }
};
