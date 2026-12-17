<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Master lookup for child/application lifecycle statuses (application_status_master).
 */
class ApplicationStatusMaster extends Model
{
    protected $table = 'application_status_master';

    protected $primaryKey = 'application_status_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'application_status_id',
        'application_status_name',
        'created_date',
        'created_user',
        'updated_date',
        'updated_user',
        'is_deleted',
        'deleted_date',
        'deleted_user',
    ];

    protected $casts = [
        'application_status_id' => 'integer',
        'is_deleted' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_deleted', 0);
    }

    /**
     * Return active application statuses ordered by ID for dropdowns and filters.
     */
    public static function dropdown(bool $excludeIncomplete = false): array
    {
        try {
            $query = static::active()
                ->select(['application_status_id', 'application_status_name'])
                ->orderBy('application_status_id');

            if ($excludeIncomplete) {
                $query->where('application_status_id', '!=', 1);
            }

            return $query->get()->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * List active statuses for API lookup endpoints.
     */
    public static function index(object $request): array
    {
        $excludeIncomplete = filter_var($request->exclude_incomplete ?? false, FILTER_VALIDATE_BOOLEAN);

        return static::dropdown($excludeIncomplete);
    }

    /**
     * Resolve application_status_id from an ID or status name in application_status_master.
     */
    public static function resolveId(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || ctype_digit(trim((string) $value))) {
            $id = (int) trim((string) $value);
            try {
                if (static::active()->where('application_status_id', $id)->exists()) {
                    return $id;
                }
            } catch (\Throwable) {
                return $id;
            }

            return $id;
        }

        $name = trim((string) $value);
        try {
            $match = static::active()
                ->whereRaw('LOWER(application_status_name) = ?', [strtolower($name)])
                ->value('application_status_id');
            if ($match !== null) {
                return (int) $match;
            }
        } catch (\Throwable) {
            // Fall through to enum mapping
        }

        return \App\Enums\ChildStatus::masterIdFor($name);
    }

    public static function nameFor(int $id): ?string
    {
        try {
            return static::active()
                ->where('application_status_id', $id)
                ->value('application_status_name');
        } catch (\Throwable) {
            return null;
        }
    }
};
