<?php

namespace App\Models;

class Webhook extends Dasar
{
    protected $table = 'webhook';

    protected $casts = ['peristiwa' => 'array', 'rahasia' => 'encrypted', 'aktif' => 'boolean', 'terakhir_pada' => 'datetime'];
}
