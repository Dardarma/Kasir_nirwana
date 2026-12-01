<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Stok_keluar extends Model
{
    use SoftDeletes;

    protected $table = 'stok_keluar';

    protected $guarded = ['id'];
    
    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }

    public function transaksiDetail()
    {
        return $this->belongsTo(Transaksi_detail::class);
    }

    
}
