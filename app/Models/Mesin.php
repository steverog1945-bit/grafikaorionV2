<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Mesin extends Model
{
    use Auditable;
    protected $table = 'mesin';
    protected $primaryKey = 'id_mesin';
    public $timestamps = false;

    protected $fillable = [
        'nama_mesin',
        'tipe_mesin',
        'tampil_divisi',
        'daya_watt',
        'faktor_beban_persen',
        'printing_daya_watt',
        'curring_daya_watt',
        'printing_faktor_beban_persen',
        'curring_faktor_beban_persen',
        'tarif_listrik_per_kwh',
    ];

    protected $casts = [
        'tampil_divisi' => 'boolean',
        'daya_watt' => 'integer',
        'faktor_beban_persen' => 'float',
        'printing_daya_watt' => 'integer',
        'curring_daya_watt' => 'integer',
        'printing_faktor_beban_persen' => 'float',
        'curring_faktor_beban_persen' => 'float',
        'tarif_listrik_per_kwh' => 'float',
    ];

    public function bahanBaku()
    {
        return $this->hasMany(BahanBaku::class, 'id_mesin', 'id_mesin');
    }

    public function finishing()
    {
        return $this->hasMany(Finishing::class, 'id_mesin', 'id_mesin');
    }

    public function karyawan()
    {
        return $this->belongsToMany(Karyawan::class, 'karyawan_mesin', 'id_mesin', 'id_karyawan');
    }
}