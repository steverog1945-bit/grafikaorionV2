<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Finishing extends Model
{
    use Auditable;
    protected $table = 'finishing';
    protected $primaryKey = 'id_finishing';

    /**
     * Satu-satunya daftar metode hitung finishing yang sah.
     *
     * Controller, form, filter, dan label membaca dari sini supaya tidak ada
     * daftar yang berbeda-beda di tiap tempat (dulu 'sisi' ada di perhitungan
     * checkout tetapi tidak di validasi/form, sehingga baris slobokan tidak
     * bisa diperbaiki lewat halaman master).
     */
    public const METODE_HITUNG = [
        'luas',
        'keliling',
        'sisi',
        'quantity',
        'LINEAR_GRID',
        'KEPING_ROLL',
    ];

    /** Label panjang untuk pilihan form/filter. */
    public const METODE_HITUNG_LABEL = [
        'luas'         => 'Luas (m²)',
        'keliling'     => 'Keliling (m) - mis. jahit tepi',
        'sisi'         => 'Per Sisi (m) - slobokan/lebihan (meter sisi)',
        'quantity'     => 'Satuan (Pcs)',
        'LINEAR_GRID'  => 'Potong Manual - tarif per meter potong',
        'KEPING_ROLL'  => 'Jahit Keping (m) - keping input operator, tarif per meter jahit',
    ];

    /** Label pendek untuk badge daftar. */
    public const METODE_HITUNG_LABEL_PENDEK = [
        'luas'         => 'Luas (m²)',
        'keliling'     => 'Keliling (m)',
        'sisi'         => 'Per Sisi (m)',
        'quantity'     => 'Satuan (Pcs)',
        'LINEAR_GRID'  => 'Potong Manual (m)',
        'KEPING_ROLL'  => 'Jahit Keping (m)',
    ];

    /** Satuan qty acuan tiap metode (dipakai label rentang tier harga). */
    public const METODE_SATUAN = [
        'luas'         => 'm²',
        'keliling'     => 'm',
        'sisi'         => 'm',
        'quantity'     => 'Pcs',
        'LINEAR_GRID'  => 'meter',
        'KEPING_ROLL'  => 'm',
    ];

    protected $fillable = [
        'nama_finishing',
        'harga_default',
        // Lantai biaya finishing per item. Dipakai metode LINEAR_GRID
        // (Potong Manual). 0 = tidak ada minimum charge.
        'minimum_charge',
        'id_satuan',
        'id_kategori',
        'id_mesin',
        // Bahan baku yang dipotong finishing ini (opsional). Dipakai saat
        // checkout untuk memotong stok + menghitung HPP; finishing jasa boleh
        // kosong. Lihat migrasi 2026_11_21_100000_finishing_bahan_terpakai.
        'id_bahan',
        // Satuan STOK bahan per 1 satuan HITUNG finishing (m2/meter/pcs).
        'qty_bahan_per_satuan',
        'metode_hitung',
        'keterangan',
    ];

    public function mesin()
    {
        return $this->belongsTo(Mesin::class, 'id_mesin');
    }

    public function kategori()
    {
        return $this->belongsTo(Kategori::class, 'id_kategori');
    }
}