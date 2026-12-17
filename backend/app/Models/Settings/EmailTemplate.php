<?php

namespace App\Models\Settings;

use App\Enums\EmailTemplateRef;
use App\Traits\BelongsToChurch;
use App\Traits\GodModelTrait;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmailTemplate extends Model
{
    use BelongsToChurch, GodModelTrait, HasFactory, SoftDeletes;

    protected $fillable = [
        'ref_no', 'name', 'template_content', 'status',
        'is_manual_create', 'apply_module',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    protected $casts = [
        'is_manual_create' => 'boolean',
    ];

    public static $refField = 'ref_no';

    public static $fields = [
        'email_templates.id',
        'email_templates.ref_no',
        'email_templates.name',
        'email_templates.template_content',
        'email_templates.status',
        'email_templates.is_manual_create',
        'email_templates.apply_module',
        'email_templates.created_at',
    ];

    public static $search_fields = [
        'name' => 'email_templates.name',
        'ref_no' => 'email_templates.ref_no',
    ];

    public static $orderable_columns = [
        'id', 'ref_no', 'name', 'status', 'is_manual_create', 'created_at',
    ];

    public static function formData($request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;
        $isManual = $record ? (bool) $record->is_manual_create : true;
        $isEmptyMaster = $record && $record->ref_no === EmailTemplateRef::EmptyTemplate->value;

        $defaultContent = '';
        if (! $id) {
            $emptyTemplate = static::where('ref_no', EmailTemplateRef::EmptyTemplate->value)->first();
            $defaultContent = $emptyTemplate?->template_content ?? '';
        }

        return [
            'data' => $record,
            'statuses' => ['active', 'inactive', 'archived'],
            'default_template_content' => $defaultContent,
            'is_manual_create' => $isManual,
            'can_edit_name' => $isManual,
            'can_save' => ! $isEmptyMaster,
            'can_delete' => $record ? $isManual : false,
            'apply_modules' => [
                ['value' => '1', 'label' => 'Child / Students'],
            ],
            'placeholders' => [
                'PARENT_NAME',
                'STUDENT_FIRST_NAME',
                'STUDENT_SURNAME',
                'COURSE_NAME',
                'CENTRE_NAME',
                'COURSE_YEAR',
            ],
        ];
    }

    public static function store($request)
    {
        $id = $request->id ?? null;
        $name = trim((string) ($request->name ?? ''));
        $content = $request->template_content ?? '';
        $applyModule = $request->apply_module ?? null;
        if (is_array($applyModule)) {
            $applyModule = implode(',', array_filter($applyModule));
        }

        if ($id) {
            $model = static::find($id);
            if (! $model) {
                throw new DomainException('Email template not found.');
            }
            if ($model->ref_no === EmailTemplateRef::EmptyTemplate->value) {
                throw new DomainException('The master empty template cannot be modified.');
            }
            if ($model->is_manual_create && static::duplicateManualNameExists($name, $model->id)) {
                throw new DomainException('Template name already exists.');
            }
        } elseif (static::duplicateManualNameExists($name)) {
            throw new DomainException('Template name already exists.');
        }

        try {
            DB::beginTransaction();

            if ($id) {
                if ($model->is_manual_create) {
                    $model->name = $name;
                    $model->apply_module = $applyModule !== '' ? $applyModule : $model->apply_module;
                }
                $model->template_content = $content;
                if (isset($request->status) && $request->status !== '') {
                    $model->status = $request->status;
                }
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
            } else {
                $model = new static;
                $model->ref_no = null;
                $model->name = $name;
                $model->template_content = $content;
                $model->status = ($request->status ?? '') !== '' ? $request->status : 'active';
                $model->is_manual_create = true;
                $model->apply_module = $applyModule !== '' ? $applyModule : null;
                $model->created_user_id = $request->user?->id ?? null;
            }

            $model->save();
            DB::commit();

            return static::first($model);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error($e);

            return null;
        }
    }

    public static function archive($request)
    {
        $id = ($request instanceof \Illuminate\Http\Request ? $request->filled('id') : ! empty($request->id ?? null))
            ? $request->id
            : null;

        if ($id !== null) {
            $model = static::find($id);
        } elseif (! empty($request->ref_no ?? null)) {
            $model = static::where('ref_no', $request->ref_no)->first();
        } else {
            $model = null;
        }

        if (! $model) {
            return null;
        }

        if (! $model->is_manual_create) {
            throw new DomainException('Only user-created templates can be archived.');
        }

        try {
            $model->status = $request->status ?? ($model->status === 'active' ? 'archived' : 'active');
            $model->updated_at = now()->format('Y-m-d H:i:s');
            $model->updated_user_id = $request->user?->id ?? null;
            $model->save();

            return static::first($model);
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function deleteRecord($request)
    {
        $id = $request->id ?? null;
        $model = $id ? static::find($id) : null;

        if (! $model) {
            return null;
        }

        if (! $model->is_manual_create) {
            throw new DomainException('Only user-created templates can be deleted.');
        }

        try {
            $model->deleted_user_id = $request->user?->id ?? null;
            $model->save();

            return $model->delete();
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    private static function duplicateManualNameExists(string $name, ?int $excludeId = null): bool
    {
        return static::where('is_manual_create', true)
            ->where('name', $name)
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }

    public static function preview(object $request)
    {
        if (! ($request->id ?? null)) {
            return null;
        }

        $model = static::find($request->id);

        return $model ? $model->template_content : null;
    }
}
