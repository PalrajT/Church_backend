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
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Contracts\Auditable;

class Attachment extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'entity_type', 
        'entity_id', 
        'description', 
        'original_name',
        'stored_name', 
        'disk_path', 
        'mime_type', 
        'file_size', 
        'status',
        'created_user_id', 
        'updated_user_id', 
        'deleted_user_id',
    ];

    protected static $allowedMimeTypes = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select([
                'attachments.id',
                'attachments.entity_type',
                'attachments.entity_id',
                'attachments.description',
                'attachments.original_name',
                'attachments.stored_name',
                'attachments.disk_path',
                'attachments.mime_type',
                'attachments.file_size',
                'attachments.status',
                'attachments.created_at',
            ])
                ->where('attachments.entity_type', '=', 'child')
                ->where('attachments.entity_id', '=', $request->entity_id);

            $searchFields = [
                'description' => 'attachments.description',
            ];

            $qry = Common::searchIndex($qry, $request, $searchFields);
            $qry = Common::orderIndex($request, $qry, ['id', 'entity_type', 'entity_id', 'description', 'status', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function childIndex(object $request)
    {
        $request->entity_id = $request->child_id;
        $request->entity_type = 'child';

        return static::index($request);
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            $id = ($request instanceof \Illuminate\Database\Eloquent\Model)
                ? $request->id
                : ($request->id ?? null);

            if ($id) {
                $response = static::select([
                    'attachments.id',
                    'attachments.entity_type',
                    'attachments.entity_id',
                    'attachments.description',
                    'attachments.original_name',
                    'attachments.stored_name',
                    'attachments.disk_path',
                    'attachments.mime_type',
                    'attachments.file_size',
                    'attachments.status',
                    'attachments.created_at',
                ])
                    ->where('attachments.id', '=', $id)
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
        $model = null;
        try {
            if ($request->id ?? null) {
                $model = static::find($request->id);
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
            } else {
                $model = new static;
                $model->created_user_id = $request->user?->id ?? null;
            }

            $model->entity_type = $request->entity_type ?? null;
            $model->entity_id = $request->entity_id ?? null;
            $model->description = $request->description ?? null;

            if ($request->hasFile('file')) {
                $file = $request->file('file');

                $mimeType = $file->getMimeType();
                if (! in_array($mimeType, self::$allowedMimeTypes)) {
                    throw new \RuntimeException("File type not allowed: {$mimeType}");
                }

                $originalName = $file->getClientOriginalName();
                $storedName = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();

                $model->original_name = $originalName;
                $model->stored_name = $storedName;
                $model->disk_path = "attachments/{$storedName}";
                $model->mime_type = $mimeType;
                $model->file_size = $file->getSize();
            }

            $model->status = $request->status ?? 'active';

            // Save DB record first for atomicity
            $model->save();

            // Then store file — if this fails, clean up the DB record
            if ($request->hasFile('file')) {
                try {
                    $file->storeAs('attachments', $storedName, 'public');
                } catch (\Exception $e) {
                    // File upload failed — roll back the DB record
                    $model->delete();
                    throw $e;
                }
            }

            $response = static::first($model);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function download(object $request)
    {
        try {
            $model = static::find($request->id ?? null);
            if ($model && Storage::disk('public')->exists($model->disk_path)) {
                return Storage::disk('public')->download($model->disk_path, $model->original_name);
            }

            return null;
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function archive(object $request)
    {
        $response = null;
        try {
            $model = static::find($request->id ?? null);
            if ($model) {
                $model->status = $request->status ?? 'archived';
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
                $response = $model->save();
            }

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
            'statuses' => ['active', 'archived'],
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
