<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdukSatuan extends Model
{
    protected $table = 'produk_satuan';

    protected $guarded = ['id'];

    public $timestamps = false;
}
