<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengingat pribadi milik satu pengguna. Setiap kueri wajib dibatasi
 * id_user pemilik supaya catatan orang lain tidak bisa dibaca atau diubah.
 */
class StickyNote extends Model
{
    protected $table = 'sticky_note';

    protected $primaryKey = 'id_note';

    protected $fillable = [
        'id_user', 'id_konsumen', 'id_transaksi', 'judul', 'isi', 'warna',
        'ingatkan_pada', 'selesai', 'is_sticky',
    ];

    protected $casts = [
        'ingatkan_pada' => 'datetime',
        'selesai' => 'boolean',
        'is_sticky' => 'boolean',
    ];

    public function konsumen()
    {
        return $this->belongsTo(Konsumen::class, 'id_konsumen', 'id_konsumen');
    }

    public function transaksi()
    {
        return $this->belongsTo(Transaksi::class, 'id_transaksi', 'id_transaksi');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}
