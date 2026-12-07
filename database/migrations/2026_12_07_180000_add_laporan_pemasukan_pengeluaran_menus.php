<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu baru: Laporan Pemasukan + Laporan Pengeluaran.
 *
 * Pemasukan: pembayaran penjualan per kategori metode
 *   Cash / Transfer + QRIS / Debit.
 * Pengeluaran: HANYA pengeluaran kas tak terduga (kas_manual Keluar);
 *   setoran/pengurangan laci saat closing dikecualikan.
 * Murni membaca data yang sudah ada; tidak ada tabel/kolom baru.
 */
return new class extends Migration
{
    private const ITEMS = [
        68 => ['Laporan Pemasukan', 'laporan/pemasukan'],
        69 => ['Laporan Pengeluaran', 'laporan/pengeluaran'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('menus')) {
            return;
        }

        $adminRole = Schema::hasTable('roles')
            ? DB::table('roles')->where('nama_role', 'Administrator')->first()
            : null;

        foreach (self::ITEMS as $id => [$nama, $url]) {
            DB::table('menus')->insertOrIgnore([
                'id_menu' => $id,
                'nama_menu' => $nama,
                'url_link' => $url,
                'parent_id' => 0,
            ]);

            if ($adminRole && Schema::hasTable('role_permissions')) {
                DB::table('role_permissions')->updateOrInsert(
                    ['id_role' => $adminRole->id_role, 'id_menu' => $id],
                    ['can_view' => 1, 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0]
                );
            }
        }
    }

    public function down(): void
    {
        $ids = array_keys(self::ITEMS);
        if (Schema::hasTable('role_permissions')) {
            DB::table('role_permissions')->whereIn('id_menu', $ids)->delete();
        }
        if (Schema::hasTable('menus')) {
            DB::table('menus')->whereIn('id_menu', $ids)->delete();
        }
    }
};
