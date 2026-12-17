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

class TeacherList extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $table = 'teacher_lists';

    public static $fields = [
        'teacher_lists.id', 'teacher_lists.churches_id', 'teacher_lists.title',
        'teacher_lists.name', 'teacher_lists.class', 'teacher_lists.school', 'teacher_lists.email',
        'teacher_lists.status', 'teacher_lists.sort_order',
        'teacher_lists.created_at',
    ];

    public static $search_fields = [
        'name' => 'teacher_lists.name',
        'title' => 'teacher_lists.title',
        'class' => 'teacher_lists.class',
        'school' => 'teacher_lists.school',
        'email' => 'teacher_lists.email',
    ];

    public static $orderable_columns = [
        'id', 'title', 'name', 'class', 'school', 'status', 'sort_order', 'created_at',
    ];

    protected $fillable = [
        'churches_id',
        'title',
        'name',
        'class',
        'school',
        'email',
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