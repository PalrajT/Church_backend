<?php

namespace App\Models\Child;

use App\Helpers\Common;
use App\Models\User\User;
use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use OwenIt\Auditing\Contracts\Auditable;

class Note extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'entity_type', 'entity_id', 'title', 'content',
        'content_format', 'visibility_level',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    protected static function fields(): array
    {
        return [
            'notes.id',
            'notes.entity_type',
            'notes.entity_id',
            'notes.title',
            'notes.content',
            'notes.content_format',
            'notes.visibility_level',
            'notes.created_user_id',
            'notes.created_at',
        ];
    }

    protected static function searchFields(): array
    {
        return [
            'title' => 'notes.title',
        ];
    }

    public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select(self::fields())
                ->with('createdUser:id,display_name,username')
                ->where('notes.entity_type', '=', 'child')
                ->where('notes.entity_id', '=', $request->entity_id);
            $qry = Common::searchIndex($qry, $request, self::searchFields());
            $qry = Common::orderIndex($request, $qry, ['id', 'entity_type', 'entity_id', 'title', 'visibility_level', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function childIndex(object $request)
    {
        $response = null;
        try {
            $qry = static::select(self::fields())
                ->with('createdUser:id,display_name,username')
                ->where('notes.entity_type', '=', 'child')
                ->where('notes.entity_id', '=', $request->child_id);
            $qry = Common::searchIndex($qry, $request, self::searchFields());
            $qry = Common::orderIndex($request, $qry, ['id', 'entity_type', 'entity_id', 'title', 'visibility_level', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            $id = ($request instanceof \Illuminate\Database\Eloquent\Model)
                ? $request->id
                : ($request->id ?? null);

            if ($id) {
                $response = static::select(self::fields())
                    ->with('createdUser:id,display_name,username')
                    ->where('notes.id', '=', $id)
                    ->first();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function store(object $request)
    {
        $response = null;
        try {
            $userId = (is_object($request) && method_exists($request, 'user') ? $request->user()?->id : null)
                ?? (is_object($request) && isset($request->attributes) ? $request->attributes->get('user_id') : null)
                ?? (is_object($request) && isset($request->user) ? (is_object($request->user) ? $request->user->id : null) : null)
                ?? auth()->id()
                ?? null;

            if ($request->id ?? null) {
                $model = static::find($request->id);
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $userId;
            } else {
                $model = new static;
                $model->created_user_id = $userId;
            }

            $model->entity_type = $request->entity_type ?? 'child';
            $model->entity_id = $request->entity_id ?? null;
            $model->title = $request->title ?? null;
            $model->content = $request->content ?? null;
            $model->content_format = $request->content_format ?? 'plain_text';
            $model->visibility_level = $request->visibility_level ?? 'staff_only';

            $model->save();
            $response = static::first($model);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function deleteRecord(object $request)
    {
        $response = null;
        try {
            $model = static::find($request->id ?? null);
            if ($model) {
                $model->deleted_user_id = $request->user?->id ?? null;
                $model->save();
                $response = $model->delete();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function formData(object $request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;

        return [
            'data' => $record,
            'statuses' => ['active', 'inactive'],
        ];
    }

    public static function auditIndex(object $request)
    {
        $response = null;
        try {
            $form = static::first($request);
            if ($form) {
                $response = Common::paginateWithDefaults(
                    $form->audits()->with('user'),
                    $request
                );
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public function entity()
    {
        return $this->morphTo();
    }

    public function createdUser()
    {
        return $this->belongsTo(User::class, 'created_user_id');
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
