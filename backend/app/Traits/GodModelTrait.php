<?php

namespace App\Traits;

use App\Helpers\Common;
use App\Models\Settings\SchoolList;
use App\Models\System\Church;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

trait GodModelTrait
{
    public static function index(object $request)
    {
        $response = null;
        try {
            $fields = property_exists(static::class, 'fields') || isset(static::$fields)
                ? static::$fields
                : ['*'];
            $qry = static::select($fields);

            if (property_exists(static::class, 'withRelations') || isset(static::$withRelations)) {
                $qry->with(static::$withRelations);
            }

            $searchFields = property_exists(static::class, 'search_fields') || isset(static::$search_fields)
                ? static::$search_fields
                : [];
            $qry = Common::searchIndex($qry, $request, $searchFields);

            $orderable = property_exists(static::class, 'orderable_columns') || isset(static::$orderable_columns)
                ? static::$orderable_columns
                : ['id', 'created_at'];

            $qry = Common::orderIndex($request, $qry, $orderable);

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
            $identifier = property_exists(static::class, 'identifierColumn') || isset(static::$identifierColumn)
                ? static::$identifierColumn
                : 'id';

            $idValue = ($request instanceof \Illuminate\Database\Eloquent\Model)
                ? $request->{$identifier}
                : ($request->{$identifier} ?? ($request->id ?? null));

            if ($idValue) {
                $fields = property_exists(static::class, 'fields') || isset(static::$fields)
                    ? static::$fields
                    : ['*'];
                $table = (new static)->getTable();
                $qry = static::select($fields)->where("{$table}.{$identifier}", '=', $idValue);

                if (property_exists(static::class, 'withRelations') || isset(static::$withRelations)) {
                    $qry->with(static::$withRelations);
                }

                $response = $qry->first();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function store($request)
    {
        $response = null;
        try {
            DB::beginTransaction();

            $id = $request->id ?? null;
            if ($id) {
                $model = static::find($id);
                if ($model) {
                    $model->updated_at = now()->format('Y-m-d H:i:s');
                    $model->updated_user_id = $request->user?->id ?? null;
                } else {
                    $model = new static;
                    $model->created_user_id = $request->user?->id ?? null;
                }
            } else {
                $model = new static;
                $model->created_user_id = $request->user?->id ?? null;
            }

            $fillable = $model->getFillable();
            foreach ($fillable as $field) {
                if (in_array($field, ['created_user_id', 'updated_user_id', 'deleted_user_id', 'created_at', 'updated_at', 'deleted_at'], true)) {
                    continue;
                }
                if ($field === 'logo' && ($request instanceof \Illuminate\Http\Request && $request->hasFile('logo'))) {
                    continue;
                }
                if (($request instanceof \Illuminate\Http\Request && $request->has($field)) || property_exists($request, $field) || isset($request->{$field})) {
                    $val = $request->{$field};
                    if (is_array($val) && ! array_filter($val, 'is_array')) {
                        $val = implode(', ', array_filter($val));
                    }
                    $model->{$field} = ($val !== '' && $val !== null) ? $val : null;
                }
            }

            if ($request instanceof \Illuminate\Http\Request && $request->hasFile('logo')) {
                $file = $request->file('logo');
                $path = $file->store('logos', 'public');
                $model->logo = Storage::url($path);
            }

            $model->save();

            DB::commit();

            $response = static::first($model);

            return $response;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error($e);

            return $response;
        }
    }

    public static function archive($request)
    {
        $response = null;
        try {
            $id = ($request instanceof \Illuminate\Http\Request ? $request->filled('id') : ! empty($request->id ?? null))
                ? $request->id
                : null;

            if ($id !== null) {
                $model = static::find($id);
            } elseif (property_exists(static::class, 'refField') && ! empty($request->ref_no ?? null)) {
                $model = static::where('ref_no', $request->ref_no)->first();
            } else {
                $model = null;
            }

            if ($model) {
                $status = $request->status ?? ($model->status === 'active' ? 'archived' : 'active');
                $model->status = $status;
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
                $model->save();
                $response = static::first($model);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function deleteRecord($request)
    {
        $response = null;
        try {
            $id = $request->id ?? null;
            $model = $id ? static::find($id) : null;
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

    public static function formData($request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;

        $data = [
            'data' => $record,
            'statuses' => ['active', 'inactive', 'archived'],
        ];

        if (static::class === \App\Models\Settings\TeacherList::class) {
            $data['titles'] = ['Principal', 'Teacher', 'Mr.', 'Ms.', 'Mrs.', 'Fr.', 'Rev.'];
            $data['schools'] = SchoolList::select('id', 'name')->where('status', 'active')->orderBy('name')->get();
            $data['churches'] = Church::allFromConfig()
                ->sortBy('name')
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
                ->values();
        }

        if (static::class === \App\Models\Settings\FormOptionMaster::class) {
            $data['sacraments'] = ['First Holy Communion', 'Confirmation'];
            $data['question_types'] = ['School', 'Church', 'Teacher'];
            $data['churches'] = Church::allFromConfig()
                ->sortBy('name')
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
                ->values();
        }

        if (static::class === \App\Models\Settings\BaptismChurchList::class) {
            $churchesList = Church::allFromConfig()->sortBy('id')->map(function ($c) {
                return [
                    'id' => $c->id,
                    'name' => str_replace('Parish', 'Church', $c->name),
                    'db_name' => $c->name,
                ];
            })->values();
            $data['parent_churches'] = $churchesList;
            $data['churches'] = $churchesList;
        }

        return $data;
    }
}
