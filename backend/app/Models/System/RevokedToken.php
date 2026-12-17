<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;

class RevokedToken extends Model
{
    protected $fillable = ['token_hash', 'user_id', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];
}
