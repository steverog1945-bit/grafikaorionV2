<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Master Produk - API Publik (read-only).
 *
 * GET /api/produk
 * GET /api/produk/{id}
 */
class ProdukController extends Controller
{
    /**
     * Kolom produk yang boleh dikirim via API: daftar eksplisit dan aman
     * (tanpa kolom biaya/HPP dan tanpa printing/curring jam per unit yang
     * dipakai internal untuk perhitungan HPP).
     */
    private const KOLOM_PUBLIK = [
        'id_produk', 'nama_produk', 'id_mesin', 'metode_hitung', 'min_order',
        'keterangan', 'status', 'barcode', 'min_panjang', 'min_lebar',
        'min_luas_total', 'kelompok_minimum', 'spk_lengkap', 'created_at',
        'updated_at',
    ];

    public function index()
    {
        $rows = DB::table('produk')
            ->select(self::KOLOM_PUBLIK)
            ->where('status', 'Aktif')
            ->orderBy('nama_produk')
            ->get();

        return response()->json([
            'status' => 'success',
            'data'   => $rows,
        ]);
    }

    public function show($id)
    {
        $row = DB::table('produk')->where('id_produk', $id)->first(self::KOLOM_PUBLIK);

        if (!$row) {
            return response()->json(['error' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $row,
        ]);
    }
}
