<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use SoftDeletes;

    protected $table = 'users_roles';

    protected $fillable = [
        'name',
        'description',
        'super_user_role',
        'user_access_menu_pages',
        'active_status',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    protected $casts = [
        'super_user_role' => 'boolean',
        'active_status' => 'boolean',
        'user_access_menu_pages' => 'array',
    ];

    public function users()
    {
        return $this->hasMany(User::class, 'role_id');
    }

    public function isProtectedSystemRole(): bool
    {
        return str_replace(' ', '_', strtolower($this->name ?? '')) === 'super_user';
    }
}
