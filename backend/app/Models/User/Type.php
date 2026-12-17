<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;

class Type extends Model
{
    protected $table = 'users_types';

    protected $fillable = ['name'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
