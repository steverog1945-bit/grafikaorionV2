<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JerseyOrderItem extends Model
{
    protected $table = 'jersey_order_items';

    protected $fillable = [
        'jersey_order_line_id',
        'player_name',
        'player_number',
        'size',
        'jersey_size_id',
        'gender',
        'sleeve',
        'jersey_sleeve_type_id',
        'collar',
        'jersey_collar_type_id',
        'notes',
    ];

    public function line()
    {
        return $this->belongsTo(JerseyOrderLine::class, 'jersey_order_line_id');
    }

    // Master ukuran (mendampingi snapshot teks size) - dipakai untuk
    // mengurutkan tabel pemain sesuai sort_order master (S, M, L, XL, ...)
    // alih-alih urutan input, supaya mudah difilter/diperiksa per ukuran.
    public function jerseySize()
    {
        return $this->belongsTo(JerseySize::class, 'jersey_size_id');
    }

    /**
     * Urutan ukuran untuk daftar pemain (SPK, detail order, form edit).
     * Sumber kebenaran = sort_order Master Ukuran. Data lama yang belum
     * punya jersey_size_id memakai urutan bawaan nama, supaya tetap
     * berurutan S, M, L, XL ... bukan mengikuti urutan input.
     *
     * Relasi sengaja tidak di-lazy-load di sini: show/print sudah
     * eager-load `items.jerseySize`, jadi satu pemain tidak memicu satu
     * query tambahan hanya untuk mengurutkan.
     */
    public function getSortSizeOrderAttribute(): int
    {
        $master = $this->relationLoaded('jerseySize') ? $this->getRelation('jerseySize') : null;
        if ($master !== null && $master->sort_order !== null) {
            return (int) $master->sort_order;
        }

        return static::urutanUkuranBawaan((string) ($this->size ?? ''));
    }

    /** Urutan fallback untuk data lama tanpa tautan master ukuran. */
    public static function urutanUkuranBawaan(string $nama): int
    {
        $nama = strtoupper(trim($nama));
        $peta = [
            'XXS' => 1, 'XS' => 2, 'S' => 3, 'M' => 4, 'L' => 5, 'XL' => 6,
            '2XL' => 7, 'XXL' => 7, '3XL' => 8, '4XL' => 9, '5XL' => 10, '6XL' => 11,
        ];

        if (isset($peta[$nama])) {
            return $peta[$nama];
        }
        if (preg_match('/\d+/', $nama, $cocok)) {
            return 100 + (int) $cocok[0];
        }

        return 9999;
    }

    public function sleeveType()
    {
        return $this->belongsTo(JerseySleeveType::class, 'jersey_sleeve_type_id');
    }

    public function collarType()
    {
        return $this->belongsTo(JerseyCollarType::class, 'jersey_collar_type_id');
    }
}
