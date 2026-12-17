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

class SacramentLocation extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $table = 'sacrament_locations';

    public static $fields = [
        'sacrament_locations.id', 'sacrament_locations.churches_id', 'sacrament_locations.name',
        'sacrament_locations.status', 'sacrament_locations.sort_order', 'sacrament_locations.created_at',
    ];

    public static $search_fields = [
        'name' => 'sacrament_locations.name',
    ];

    public static $orderable_columns = [
        'id', 'name', 'status', 'sort_order', 'created_at',
    ];

    protected $fillable = [
        'churches_id',
        'name',
        'status',
        'sort_order',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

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