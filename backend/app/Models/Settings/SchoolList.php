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

class SchoolList extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $table = 'school_lists';

    public static $fields = [
        'school_lists.id', 'school_lists.churches_id', 'school_lists.name',
        'school_lists.type', 'school_lists.registration_fees', 'school_lists.meeting_location',
        'school_lists.status', 'school_lists.sort_order', 'school_lists.created_at',
    ];

    public static $search_fields = [
        'name' => 'school_lists.name',
        'type' => 'school_lists.type',
    ];

    public static $orderable_columns = [
        'id', 'name', 'type', 'status', 'sort_order', 'created_at',
    ];

    protected $fillable = [
        'churches_id',
        'name',
        'type',
        'registration_fees',
        'meeting_location',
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

    /**
     * Registration fee for a school name, or null when it cannot be resolved.
     */
    public static function resolveFee(?string $schoolName, ?int $churchId = null): ?float
    {
        $school = static::resolveSchool($schoolName, $churchId);

        return $school && $school->registration_fees !== null ? (float) $school->registration_fees : null;
    }

    /**
     * First school fee found for any school-ish key in a child_data payload.
     */
    public static function resolveFeeFromData(array $data, ?int $churchId = null): ?float
    {
        foreach (['school_name', 'school', 'child_school', 'church'] as $key) {
            if (! is_string($data[$key] ?? null) || $data[$key] === '') {
                continue;
            }
            $fee = static::resolveFee($data[$key], $churchId);
            if ($fee !== null) {
                return $fee;
            }
        }

        return null;
    }

    /**
     * Resolve a SchoolList record by name and optional churches_id.
     * Handles exact, normalized, and punctuation-varied names (e.g. curly apostrophes).
     */
    public static function resolveSchool(?string $schoolName, ?int $churchId = null): ?self
    {
        if (empty($schoolName)) {
            return null;
        }

        $clean = trim($schoolName);

        $query = static::withoutGlobalScopes()->where('status', 'active');
        if ($churchId) {
            $query->where(function ($q) use ($churchId) {
                $q->where('churches_id', $churchId)->orWhereNull('churches_id');
            });
        }
        $schools = $query->get();

        if ($schools->isEmpty() && $churchId) {
            $schools = static::withoutGlobalScopes()->where('status', 'active')->get();
        }

        // 1. Exact match (case-insensitive)
        foreach ($schools as $school) {
            if (strcasecmp($school->name, $clean) === 0) {
                return $school;
            }
        }

        // 2. Normalized alphanumeric match
        $norm = preg_replace('/[^a-z0-9]/i', '', strtolower($clean));
        foreach ($schools as $school) {
            $schoolNorm = preg_replace('/[^a-z0-9]/i', '', strtolower($school->name));
            if ($norm === $schoolNorm) {
                return $school;
            }
        }

        // 3. Normalized without trailing "school"
        $normNoSchool = preg_replace('/school$/i', '', $norm);
        foreach ($schools as $school) {
            $schoolNorm = preg_replace('/[^a-z0-9]/i', '', strtolower($school->name));
            $schoolNormNoSchool = preg_replace('/school$/i', '', $schoolNorm);
            if ($normNoSchool !== '' && $normNoSchool === $schoolNormNoSchool) {
                return $school;
            }
        }

        return null;
    }
}
