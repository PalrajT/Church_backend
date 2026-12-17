<?php

namespace App\Models\Settings;

use App\Traits\BelongsToChurch;
use App\Traits\GodModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class PolicyTermsTemplate extends Model
{
    use BelongsToChurch, GodModelTrait, HasFactory, SoftDeletes;

    protected $fillable = [
        'churches_id',
        'category',
        'template_type',
        'name',
        'description',
        'content',
        'version',
        'is_default',
        'status',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'version' => 'integer',
    ];

    public static $fields = [
        'policy_terms_templates.id',
        'policy_terms_templates.churches_id',
        'policy_terms_templates.category',
        'policy_terms_templates.template_type',
        'policy_terms_templates.name',
        'policy_terms_templates.description',
        'policy_terms_templates.content',
        'policy_terms_templates.version',
        'policy_terms_templates.is_default',
        'policy_terms_templates.status',
        'policy_terms_templates.created_at',
        'policy_terms_templates.updated_at',
    ];

    public static $search_fields = [
        'name' => 'policy_terms_templates.name',
        'category' => 'policy_terms_templates.category',
        'template_type' => 'policy_terms_templates.template_type',
    ];

    public static $orderable_columns = [
        'id', 'category', 'template_type', 'name', 'version', 'is_default', 'status', 'created_at',
    ];

    public static function formData($request): array
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;

        return [
            'data' => $record,
            'categories' => [
                ['value' => 'policy', 'label' => 'Policy Form'],
                ['value' => 'terms', 'label' => 'Terms & Conditions'],
            ],
            'template_types' => [
                ['value' => 'page_content', 'label' => 'Page Content', 'category' => 'policy'],
                ['value' => 'pdf', 'label' => 'PDF', 'category' => 'policy'],
                ['value' => 'terms_conditions', 'label' => 'Terms & Conditions', 'category' => 'terms'],
                ['value' => 'photo', 'label' => 'Photo Consent', 'category' => 'terms'],
                ['value' => 'code_of_conduct', 'label' => 'Code of Conduct', 'category' => 'terms'],
            ],
            'statuses' => ['active', 'inactive'],
        ];
    }

    public static function store($request)
    {
        return DB::transaction(function () use ($request) {
            $id = $request->input('id');
            $userId = $request->user()?->id;
            $record = $id ? static::findOrFail($id) : new static();

            $newContent = (string) $request->input('content');
            $contentChanged = $record->exists && $record->content !== $newContent;

            $record->fill([
                'category' => $request->input('category', $record->category ?? 'policy'),
                'template_type' => $request->input('template_type', $record->template_type ?? 'page_content'),
                'name' => $request->input('name', $record->name),
                'description' => $request->input('description', $record->description),
                'content' => $newContent,
                'is_default' => (bool) $request->input('is_default', $record->is_default ?? false),
                'status' => $request->input('status', $record->status ?? 'active'),
            ]);

            if (! $record->exists) {
                $record->version = 1;
                $record->created_user_id = $userId;
            } else {
                if ($contentChanged) {
                    $record->version = ((int) $record->version) + 1;
                }
                $record->updated_user_id = $userId;
            }

            if ($record->is_default) {
                static::where('category', $record->category)
                    ->when($record->exists, fn ($q) => $q->where('id', '!=', $record->id))
                    ->update(['is_default' => false]);
            }

            $record->save();

            return $record->fresh();
        });
    }

    public static function archive($request)
    {
        $record = static::findOrFail($request->input('id'));
        $record->status = $record->status === 'active' ? 'inactive' : 'active';
        $record->updated_user_id = $request->user()?->id;
        $record->save();

        return $record;
    }

    public static function deleteRecord($request): array
    {
        $record = static::findOrFail($request->input('id'));
        $record->deleted_user_id = $request->user()?->id;
        $record->save();
        $record->delete();

        return ['id' => $record->id, 'deleted' => true];
    }

    public static function publicActive(?string $category = null, ?int $churchId = null)
    {
        return static::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($churchId, fn ($q) => $q->where(fn ($sq) => $sq->where('churches_id', $churchId)->orWhereNull('churches_id')))
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'category', 'template_type', 'name', 'description', 'content', 'version', 'is_default']);
    }
}
