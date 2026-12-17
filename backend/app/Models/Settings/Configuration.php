<?php

namespace App\Models\Settings;

use App\Models\User\User;
use App\Traits\BelongsToChurch;
use App\Traits\GodModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Contracts\Auditable;

class Configuration extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'churches_id', 'type', 'percentage_amount', 'value', 'parent_id',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static $fields = [
        'configurations.id', 'configurations.type', 'configurations.percentage_amount',
        'configurations.value', 'configurations.parent_id', 'configurations.created_at',
    ];

    public static $search_fields = [
        'type' => 'configurations.type',
    ];

    public static $orderable_columns = [
        'id', 'type', 'percentage_amount', 'value', 'parent_id', 'created_at',
    ];

    protected static function booted()
    {
        static::saved(function ($model) {
            \Illuminate\Support\Facades\Cache::forget('service_charge_config');
            \Illuminate\Support\Facades\Cache::forget('payment_service_charge_config_default');
            if ($model->churches_id) {
                \Illuminate\Support\Facades\Cache::forget("payment_service_charge_config_{$model->churches_id}");
            }
        });
        static::deleted(function ($model) {
            \Illuminate\Support\Facades\Cache::forget('service_charge_config');
            \Illuminate\Support\Facades\Cache::forget('payment_service_charge_config_default');
            if ($model->churches_id) {
                \Illuminate\Support\Facades\Cache::forget("payment_service_charge_config_{$model->churches_id}");
            }
        });
    }

    public function practiceConfiguration()
    {
        return $this->belongsTo(PracticeConfiguration::class, 'parent_id');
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