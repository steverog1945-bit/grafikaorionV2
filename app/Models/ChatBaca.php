<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Penanda pesan terakhir yang dibaca oleh tiap pengguna. */
class ChatBaca extends Model
{
    protected $table = 'chat_baca';

    protected $primaryKey = 'id_user';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'diperbarui_pada' => 'datetime',
    ];
}
