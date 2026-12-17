<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuAction extends Model
{
    use SoftDeletes;

    protected $table = 'system_menu_actions';

    protected $fillable = [
        'menu_page_id',
        'name',
        'action_key',
        'active_status',
    ];

    protected $casts = [
        'active_status' => 'boolean',
    ];

    public function page()
    {
        return $this->belongsTo(MenuPage::class, 'menu_page_id');
    }
}
