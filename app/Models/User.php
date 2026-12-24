<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password', 'bahasa', 'perusahaan_terakhir_id'];

    protected $hidden = ['password', 'remember_token', 'rahasia_2fa'];

    protected $casts = ['email_verified_at' => 'datetime', 'password' => 'hashed', 'aktif' => 'boolean', 'admin_sistem' => 'boolean', 'pakai_2fa' => 'boolean', 'rahasia_2fa' => 'encrypted'];

    public function keanggotaan(): HasMany
    {
        return $this->hasMany(Anggota::class);
    }
}
