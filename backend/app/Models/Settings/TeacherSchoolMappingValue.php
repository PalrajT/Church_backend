<?php

namespace App\Models\Settings;

use App\Models\User\User;
use App\Traits\UsesTenantDb;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Contracts\Auditable;

class TeacherSchoolMappingValue extends Model implements Auditable
{
    use HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes, UsesTenantDb;

    protected $table = 'teacher_school_mapping_values';

    protected $casts = [
        'teacher_school_mapping_id' => 'integer',
        'school_list_id' => 'integer',
        'teacher_list_id' => 'integer',
        'baptism_church_list_id' => 'integer',
        'sort_order' => 'integer',
        'is_other_option' => 'boolean',
        'is_child_home_schooled' => 'boolean',
    ];

    protected $fillable = [
        'teacher_school_mapping_id',
        'value',
        'school_list_id',
        'teacher_list_id',
        'baptism_church_list_id',
        'sort_order',
        'is_other_option',
        'is_child_home_schooled',
        'status',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    public function mapping()
    {
        return $this->belongsTo(FormOptionMaster::class, 'teacher_school_mapping_id');
    }

    public function schoolList()
    {
        return $this->belongsTo(SchoolList::class, 'school_list_id');
    }

    public function teacherList()
    {
        return $this->belongsTo(TeacherList::class, 'teacher_list_id');
    }

    public function baptismChurchList()
    {
        return $this->belongsTo(BaptismChurchList::class, 'baptism_church_list_id');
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
