<?php

namespace App\Models\Settings;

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

class BaptismChurchList extends Model implements Auditable
{
    use GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes, UsesTenantDb {
        GodModelTrait::store as protected traitStore;
    }

    protected $table = 'baptism_church_lists';

    public static $withRelations = [];

    public static $fields = [
        'baptism_church_lists.id', 'baptism_church_lists.churches_id',
        'baptism_church_lists.church_name',
        'baptism_church_lists.status', 'baptism_church_lists.sort_order',
        'baptism_church_lists.created_at',
    ];

    public static $search_fields = [
        'church_name' => 'baptism_church_lists.church_name',
        'churches_id' => 'baptism_church_lists.churches_id',
    ];

    public static $orderable_columns = [
        'id', 'church_name', 'status', 'sort_order', 'created_at',
    ];

    protected $fillable = [
        'churches_id',
        'church_name',
        'status',
        'sort_order',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    public function parentChurch()
    {
        return $this->belongsTo(BaptismChurchList::class, 'parent_church_id');
    }

    public function getChurchAttribute(): ?Church
    {
        return Church::findConfig($this->churches_id);
    }

    public function childChurches()
    {
        return $this->hasMany(BaptismChurchList::class, 'parent_church_id');
    }

    protected $appends = [
        'churches',
        'churches_names',
    ];

    /**
     * Normalize churches_id input ([2, 3, 4] or "2,3,4") into unique positive ints.
     */
    public static function parseChurchesIds(mixed $input): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        $raw = is_array($input)
            ? $input
            : explode(',', trim((string) $input, "[] \t\n\r\0\x0B"));
        $ids = [];
        foreach ($raw as $item) {
            $id = (int) trim((string) $item);
            if ($id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public static function store($request)
    {
        $hasChurchesId = ($request instanceof \Illuminate\Http\Request && $request->has('churches_id'))
            || property_exists($request, 'churches_id')
            || isset($request->churches_id);

        if ($hasChurchesId) {
            $ids = static::parseChurchesIds($request->churches_id);
            $csv = ! empty($ids) ? implode(',', $ids) : null;
            if ($request instanceof \Illuminate\Http\Request) {
                $request->merge(['churches_id' => $csv]);
            } else {
                $request->churches_id = $csv;
            }
        }

        return static::traitStore($request);
    }

    public function getChurchesAttribute(): array
    {
        $ids = static::parseChurchesIds($this->attributes['churches_id'] ?? null);
        if (empty($ids)) {
            return [];
        }

        return Church::allFromConfig()
            ->filter(fn (Church $c) => in_array((int) $c->id, $ids, true))
            ->sortBy('id')
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => str_replace('Parish', 'Church', $c->name),
            ])
            ->values()
            ->all();
    }

    public function getChurchesNamesAttribute(): string
    {
        return implode(', ', array_column($this->churches, 'name'));
    }

    public function setChurchAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['church'] = implode(', ', array_filter($value));
        } else {
            $this->attributes['church'] = ($value !== '' && $value !== null) ? $value : null;
        }
    }

    public function getChurchNameAttribute()
    {
        if (!empty($this->attributes['church_name'])) {
            return str_replace('Parish', 'Church', $this->attributes['church_name']);
        }
        if (!empty($this->churches_names)) {
            return $this->churches_names;
        }
        return null;
    }

    public function getParentChurchNameAttribute()
    {
        return $this->getChurchNameAttribute();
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