<?php

namespace App\Models\Settings;

use App\Enums\SacramentType;
use App\Helpers\Common;
use App\Models\System\Church;
use App\Models\User\User;
use App\Traits\GodModelTrait;
use App\Traits\UsesTenantDb;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OwenIt\Auditing\Contracts\Auditable;

class FormOptionMaster extends Model implements Auditable
{
    use GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes, UsesTenantDb;

    protected $table = 'teacher_school_mapping';

    protected $casts = [
        'sacrament' => 'integer',
        'teacher_list_id' => 'array',
    ];

    protected $fillable = [
        'churches_id',
        'school_list_id',
        'sacrament',
        'teacher_list_id',
        'status',
        'sort_order',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    protected $appends = ['church_id', 'sacrament_name'];

    public function getChurchIdAttribute()
    {
        return $this->churches_id;
    }

    public function getSacramentNameAttribute(): string
    {
        return SacramentType::resolveName($this->sacrament, (string) ($this->sacrament ?? ''));
    }

    public function setSacramentAttribute($value): void
    {
        $this->attributes['sacrament'] = SacramentType::resolveId($value) ?? (is_numeric($value) ? (int) $value : 1);
    }

    public static $fields = [
        'teacher_school_mapping.id',
        'teacher_school_mapping.churches_id',
        'teacher_school_mapping.school_list_id',
        'teacher_school_mapping.sacrament',
        'teacher_school_mapping.teacher_list_id',
        'teacher_school_mapping.status',
        'teacher_school_mapping.sort_order',
        'teacher_school_mapping.created_at',
    ];

    public static $search_fields = [
        'sacrament' => 'teacher_school_mapping.sacrament',
    ];

    public static $orderable_columns = [
        'id', 'churches_id', 'school_list_id', 'sacrament', 'status', 'sort_order', 'created_at',
    ];

    public function getChurchAttribute(): ?Church
    {
        return Church::findConfig($this->churches_id);
    }

    public function schoolList()
    {
        return $this->belongsTo(SchoolList::class, 'school_list_id');
    }

    public static function index(object $request)
    {
        try {
            $qry = static::select(self::$fields)
                ->with(['schoolList']);

            if ($request->churches_id ?? null) {
                $qry->where('teacher_school_mapping.churches_id', $request->churches_id);
            }
            if ($request->school_list_id ?? null) {
                $qry->where('teacher_school_mapping.school_list_id', $request->school_list_id);
            }

            $qry = Common::searchIndex($qry, $request, self::$search_fields);
            $qry = Common::orderIndex($request, $qry, self::$orderable_columns);

            return Common::paginateWithDefaults($qry, $request);
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function first(object $request)
    {
        try {
            $id = ($request instanceof \Illuminate\Database\Eloquent\Model)
                ? $request->id
                : ($request->id ?? null);

            if (! $id) {
                return null;
            }

            return static::select(self::$fields)
                ->with(['schoolList'])
                ->where('teacher_school_mapping.id', '=', $id)
                ->first();
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function store($request)
    {
        try {
            return DB::transaction(function () use ($request) {
                if ($request->id ?? null) {
                    $model = static::find($request->id);
                    if (! $model) {
                        return null;
                    }
                    $model->updated_at = now()->format('Y-m-d H:i:s');
                    $model->updated_user_id = $request->user?->id ?? null;
                } else {
                    $model = new static;
                    $model->created_user_id = $request->user?->id ?? null;
                }

                $user = $request instanceof \Illuminate\Http\Request ? $request->user() : ($request->user ?? null);
                $isSuper = $user && method_exists($user, 'isSuperUser') && $user->isSuperUser();

                if ($request instanceof \Illuminate\Http\Request) {
                    if ($isSuper) {
                        if ($request->has('churches_id') || $request->has('church_id')) {
                            $model->churches_id = ($request->churches_id ?? $request->church_id) ?: null;
                        }
                    } else {
                        $model->churches_id = $request->attributes->get('churches_id') ?? $model->churches_id ?? ($user?->churches_id ?? null);
                    }
                    if ($request->has('school_list_id')) {
                        $model->school_list_id = $request->school_list_id ?: null;
                    }
                } else {
                    if (property_exists($request, 'churches_id') || isset($request->churches_id)) {
                        $model->churches_id = $request->churches_id ?: null;
                    }
                    if (property_exists($request, 'school_list_id') || isset($request->school_list_id)) {
                        $model->school_list_id = $request->school_list_id ?: null;
                    }
                }
                if ($request->sacrament !== null) {
                    $model->sacrament = SacramentType::resolveId($request->sacrament) ?? (int) $request->sacrament;
                }
                if ($request->status !== null) {
                    $model->status = $request->status;
                }
                if ($request->sort_order !== null) {
                    $model->sort_order = $request->sort_order;
                }

                $rawTeacherIds = null;
                if ($request instanceof \Illuminate\Http\Request) {
                    if ($request->has('teacher_list_id')) {
                        $rawTeacherIds = is_array($request->teacher_list_id) ? $request->teacher_list_id : [];
                    }
                } elseif (property_exists($request, 'teacher_list_id') || isset($request->teacher_list_id)) {
                    $rawTeacherIds = is_array($request->teacher_list_id) ? $request->teacher_list_id : [];
                }

                if ($rawTeacherIds !== null) {
                    $seen = [];
                    $normalized = [];
                    foreach ($rawTeacherIds as $rawId) {
                        $intId = $rawId !== null && $rawId !== '' ? (int) $rawId : 0;
                        if ($intId <= 0) {
                            $normalized[] = null;
                            continue;
                        }
                        if (! isset($seen[$intId])) {
                            $seen[$intId] = true;
                            $normalized[] = $intId;
                        }
                    }
                    $model->teacher_list_id = $normalized;
                }

                $model->save();

                return static::first($model);
            });
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function formData($request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $user = $request instanceof \Illuminate\Http\Request ? $request->user() : ($request->user ?? null);
        $isSuper = $user && method_exists($user, 'isSuperUser') && $user->isSuperUser();

        $churches = ($user && ! $isSuper && method_exists($user, 'accessibleChurches'))
            ? $user->accessibleChurches()->sortBy('name')->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()
            : Church::activeFromConfig()->sortBy('name')->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values();

        return [
            'data' => $id ? static::first($request) : null,
            'statuses' => ['active', 'inactive', 'archived'],
            'sacraments' => SacramentType::options(),
            'schools' => SchoolList::select('id', 'name')->where('status', 'active')->orderBy('name')->get(),
            'teachers' => TeacherList::select('id', 'title', 'name', 'school')->where('status', 'active')->orderBy('name')->get(),
            'churches' => $churches,
        ];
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
