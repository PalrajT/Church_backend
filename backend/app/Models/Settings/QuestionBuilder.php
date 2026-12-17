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

class QuestionBuilder extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'name', 'name_in_irish', 'status', 'questionnaires',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static $fields = [
        'question_builders.id', 'question_builders.name', 'question_builders.name_in_irish',
        'question_builders.status', 'question_builders.questionnaires', 'question_builders.created_at',
    ];

    public static $search_fields = [
        'name' => 'question_builders.name',
    ];

    public static $orderable_columns = [
        'id', 'name', 'status', 'created_at',
    ];

    public static function preview(object $request)
    {
        if (! ($request->id ?? null)) {
            return null;
        }

        $model = static::find($request->id);

        return ($model && $model->questionnaires) ? $model->questionnaires : null;
    }

    protected $casts = ['questionnaires' => 'array'];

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