<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuPage extends Model
{
    use SoftDeletes;

    protected $table = 'system_menu_pages';

    protected $fillable = [
        'name',
        'ref_key',
        'parent_id',
        'level',
        'display_order',
        'active_status',
    ];

    protected $casts = [
        'level' => 'integer',
        'display_order' => 'integer',
        'active_status' => 'boolean',
    ];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')
            ->where('active_status', true)
            ->orderBy('display_order');
    }

    public function actions()
    {
        return $this->hasMany(MenuAction::class, 'menu_page_id')
            ->where('active_status', true)
            ->orderBy('id');
    }
}
