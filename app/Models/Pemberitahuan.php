<?php

namespace App\Models;

class Pemberitahuan extends Dasar
{
    protected $table = 'pemberitahuan';

    protected bool $audit = false;

    protected $casts = ['dibaca_pada' => 'datetime'];
}
