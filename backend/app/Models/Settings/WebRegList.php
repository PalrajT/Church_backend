<?php

namespace App\Models\Settings;

use App\Models\User\User;
use App\Traits\BelongsToChurch;
use App\Traits\GodModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class WebRegList extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'uuid', 'church_name', 'form_link', 'sort_order',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static $identifierColumn = 'uuid';

    public static $fields = [
        'web_reg_lists.id', 'web_reg_lists.uuid', 'web_reg_lists.church_name',
        'web_reg_lists.form_link', 'web_reg_lists.sort_order', 'web_reg_lists.created_at',
    ];

    public static $search_fields = [
        'church_name' => 'web_reg_lists.church_name',
    ];

    public static $orderable_columns = [
        'id', 'uuid', 'church_name', 'sort_order', 'created_at',
    ];

    public static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
        });
    }

    public function transformAudit(array $data): array
    {
        $user = null;
        if ($this->created_user_id ?? null) {
            $user = User::find($this->created_user_id);
        }
        if ($this->updated_user_id ?? null) {
            $user = User::find($this->updated_user_id);
        }
        if ($this->deleted_user_id ?? null) {
            $user = User::find($this->deleted_user_id);
        }
        if ($user ?? null) {
            Arr::set($data, 'user_type', User::class);
            Arr::set($data, 'user_id', $user->id);
        }

        return $data;
    }
}