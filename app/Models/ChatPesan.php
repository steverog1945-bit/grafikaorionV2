<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pesan chat internal. Teks disimpan apa adanya; render aman dilakukan di
 * klien memakai textContent, bukan innerHTML.
 */
class ChatPesan extends Model
{
    protected $table = 'chat_pesan';

    protected $primaryKey = 'id_pesan';

    public $timestamps = false;

    protected $fillable = [
        'id_pengirim', 'id_penerima', 'id_role_target', 'isi', 'gambar',
        'berkas', 'berkas_nama', 'berkas_mime', 'berkas_ukuran', 'berkas_hash',
    ];

    protected $casts = [
        'dibuat_pada' => 'datetime',
    ];

    public function pengirim()
    {
        return $this->belongsTo(User::class, 'id_pengirim', 'id_user');
    }

    public function penerima()
    {
        return $this->belongsTo(User::class, 'id_penerima', 'id_user');
    }

    public function roleTarget()
    {
        return $this->belongsTo(Role::class, 'id_role_target', 'id_role');
    }
}
