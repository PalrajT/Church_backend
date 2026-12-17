<?php

namespace App\Models\Child;

use App\Enums\ChildStatus;
use App\Enums\ContributionStatus;
use App\Enums\EnrolmentFormStatus;
use App\Enums\SacramentType;
use App\Events\Child\ChildStatusChanged;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Models\Child\ChildMergeLog;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalForm;
use App\Models\Settings\ApplicationStatusMaster;
use App\Models\Settings\SchoolList;
use App\Models\System\Church;
use App\Traits\BelongsToChurch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Contracts\Auditable;

class Child extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    /**
     * Last-resort invoice when neither child_data nor the school list has a fee.
     * Every default in the codebase must reference this constant.
     */
    public const DEFAULT_INVOICE_AMOUNT = 105.0;

    protected $fillable = [
        'churches_id', 
        'uuid', 
        'candidate_first_name',
        'candidate_last_name',
        'date_of_birth',
        'gender',
        'special_needs',
        'father_first_name',
        'father_last_name',
        'father_religion',
        'mother_first_name',
        'mother_last_name',
        'mother_maiden_name',
        'mother_religion',
        'email_address',
        'mobile_number',
        'parent_email_type',
        'street_address',
        'address_line_2',
        'city',
        'state_region',
        'county',
        'eircode',
        'country',
        'school_id',
        'school_name',
        'teacher_id',
        'teacher_name',
        'teacher_name_other',
        'baptised_catholic',
        'baptised_parish',
        'baptised_parish_other',
        'church_baptised_address',
        'baptism_church_email',
        'baptism_date',
        'baptism_certificate_file',
        'baptism_certificate',
        'godfather_name',
        'godfather_dob',
        'godmother_name',
        'godmother_dob',
        'registration_type',
        'parish',
        'church_name',
        'registration_form_id',
        'course_id',
        'registration_fees',
        'invoice_amount',
        'payment_choice',
        'parents_group',
        'voluntary_contribution',
        'share_contact_consent',
        'is_privacy_agreed',
        'commitment_agreed',
        'signature',
        'child_data', 
        'extra_attributes',
        'status',
        'application_status_id',
        'email_type', 
        'metadata',
        'sent_at', 
        'approved_at', 
        'completed_at', 
        'is_archived',
        'created_user_id', 
        'updated_user_id', 
        'deleted_user_id',
        'sacrament_type', 
        'sacrament_date', 
        'sacrament_location', 
        'sacrament_notes',
        'is_request_own_cert', 
        'is_request_child_cert',
        'baptism_cert_verify_status', 
        'baptism_cert_verified_at', 
        'baptism_cert_verified_by',
        'idempotency_key', 
        'enrolment_form_status',
        'contribution_status',
        'payment_deadline_at',
    ];

    protected $casts = [
        'child_data' => 'array',
        'extra_attributes' => 'array',
        'metadata' => 'array',
        'is_archived' => 'boolean',
        'is_privacy_agreed' => 'boolean',
        'commitment_agreed' => 'boolean',
        'is_request_own_cert' => 'boolean',
        'is_request_child_cert' => 'boolean',
        'date_of_birth' => 'date',
        'sacrament_date' => 'date',
        'baptism_date' => 'date',
        'godfather_dob' => 'date',
        'godmother_dob' => 'date',
        'registration_fees' => 'decimal:2',
        'invoice_amount' => 'decimal:2',
        'application_status_id' => 'integer',
    ];

    public function applicationStatus()
    {
        return $this->belongsTo(ApplicationStatusMaster::class, 'application_status_id', 'application_status_id');
    }

    protected $appends = [
        'child_name',
        'child_data',
    ];

    public static $fields = [
        'children.id',
        'children.uuid',
        'children.churches_id',
        'children.candidate_first_name',
        'children.candidate_last_name',
        'children.date_of_birth',
        'children.father_first_name',
        'children.father_last_name',
        'children.mother_first_name',
        'children.mother_last_name',
        'children.email_address',
        'children.mobile_number',
        'children.school_id',
        'children.school_name',
        'children.teacher_id',
        'children.teacher_name',
        'children.sacrament_type',
        'children.parish',
        'children.baptised_parish',
        'children.baptised_parish_other',
        'children.status',
        'children.application_status_id',
        'children.contribution_status',
        'children.enrolment_form_status',
        'children.registration_fees',
        'children.invoice_amount',
        'children.parents_group',
        'children.payment_choice',
        'children.is_archived',
        'children.created_at',
        'children.updated_at',
        'children.completed_at',
        'children.sent_at',
        'children.approved_at',
        'children.child_data',
    ];

    public static $search_fields = [
        'candidate_first_name' => 'children.candidate_first_name',
        'candidate_last_name' => 'children.candidate_last_name',
        'child_name' => 'children.candidate_first_name',
        'father_name' => 'children.father_last_name',
        'mother_name' => 'children.mother_last_name',
        'email_address' => 'children.email_address',
        'mobile_number' => 'children.mobile_number',
        'school_name' => 'children.school_name',
        'teacher_name' => 'children.teacher_name',
        'parish' => 'children.parish',
        'status' => 'children.status',
        'sacrament_type' => 'children.sacrament_type',
    ];

    public static $orderable_columns = [
        'id',
        'candidate_first_name',
        'candidate_last_name',
        'date_of_birth',
        'email_address',
        'status',
        'application_status_id',
        'created_at',
    ];

public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select(static::$fields)
                ->with('applicationStatus:application_status_id,application_status_name')
                ->where('children.is_archived', false);

            if (($request->application_status_id ?? null) !== null && $request->application_status_id !== '' && $request->application_status_id !== 'all') {
                $qry->where('children.application_status_id', '=', (int) $request->application_status_id);
            }

            if (($request->status ?? null) !== null && $request->status !== '' && $request->status !== 'all') {
                $qry->where('children.status', '=', $request->status);
            }

            // ponytail: Agent (type 6) only sees children they registered
            $user = method_exists($request, 'user') ? $request->user() : ($request->user ?? null);
            if ($user && ($user->type_id === 6 || strtolower($user->type?->name ?? '') === 'agent')) {
                $qry->where('children.created_user_id', $user->id);
            }

            if (($request->search ?? null)) {
                $search = $request->search;
                $field = is_array($search) ? ($search['field'] ?? null) : null;
                $text = is_array($search) ? ($search['text'] ?? null) : (is_string($search) ? $search : null);

                if ($text) {
                    $escapedText = addcslashes($text, '%_\\');
                    $like = '%'.$escapedText.'%';

                    if ($field === 'father_surname' || $field === 'father_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.father_last_name', 'LIKE', $like)
                                ->orWhere('children.father_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_last_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'candidate_first_name' || $field === 'child_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.candidate_first_name', 'LIKE', $like)
                                ->orWhere('children.candidate_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_surname') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'mother_surname' || $field === 'mother_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.mother_last_name', 'LIKE', $like)
                                ->orWhere('children.mother_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_last_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'email_address' || $field === 'email') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.email_address', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.email_address') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.email') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'mobile') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.mobile_number', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.contact_mobile') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mobile') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.phone') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'school') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.school_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'parish') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.parish', 'LIKE', $like)
                                ->orWhere('children.church_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.parish') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.church') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'status') {
                        $qry->where('children.status', 'LIKE', $like);
                    } else {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.candidate_first_name', 'LIKE', $like)
                                ->orWhere('children.candidate_last_name', 'LIKE', $like)
                                ->orWhere('children.father_last_name', 'LIKE', $like)
                                ->orWhere('children.mother_last_name', 'LIKE', $like)
                                ->orWhere('children.email_address', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.email_address') LIKE ?", [$like]);
                        });
                    }
                }
            }

            $qry = Common::filterChildData($qry, $request);
            $qry = Common::orderIndex($request, $qry, ['id', 'status', 'application_status_id', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function first(object $request)
    {
        return static::findByIdentifier($request, false);
    }

    protected static function findByIdentifier(object $request, bool $withTrashed = false)
    {
        $response = null;
        try {
            $id = $request->id ?? ($request->child_id ?? null);
            $uuid = $request->uuid ?? null;

            if ($id || $uuid) {
                $qry = static::select(static::$fields)
                    ->with('applicationStatus:application_status_id,application_status_name');

                if ($withTrashed) {
                    $qry->withTrashed();
                }

                if ($id && (! is_string($id) || ! Str::isUuid($id))) {
                    $qry->where('children.id', '=', $id);
                } else {
                    $qry->where('children.uuid', '=', $uuid ?: $id);
                }

                // ponytail: Agent (type 6) only accesses their own child record
                $user = method_exists($request, 'user') ? $request->user() : ($request->user ?? auth()->user());
                if ($user && ($user->type_id === 6 || strtolower($user->type?->name ?? '') === 'agent')) {
                    $qry->where('children.created_user_id', $user->id);
                }

                $response = $qry->first();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function formData(object $request)
    {
        $response = null;
        try {
            $id = is_object($request)
                ? ($request->id ?? ($request->uuid ?? (method_exists($request, 'input') ? ($request->input('id') ?? $request->input('uuid')) : null)))
                : ($request['id'] ?? ($request['uuid'] ?? null));

            $record = $id ? static::first($request) : null;

            $response = [
                'data' => $record,
                'statuses' => array_column(ChildStatus::cases(), 'value'),
                'application_statuses' => ApplicationStatusMaster::dropdown(),
                'sacraments' => SacramentType::names(),
                'sacrament_types' => SacramentType::options(),
            ];

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function findDuplicate(array $data, ?int $excludeId = null): ?Child
    {
        $firstName = trim($data['candidate_first_name'] ?? $data['first_name'] ?? $data['child_firstname'] ?? '');
        $surname = trim($data['candidate_surname'] ?? $data['surname'] ?? $data['last_name'] ?? $data['candidate_last_name'] ?? $data['child_surname'] ?? '');
        $fullName = trim($data['child_name'] ?? '');
        $combinedName = trim("{$firstName} {$surname}");
        $sacrament = trim($data['sacrament_type'] ?? $data['sacrament'] ?? '');
        $dob = trim($data['date_of_birth'] ?? $data['dob'] ?? $data['child_dob'] ?? '');
        $email = trim($data['email_address'] ?? $data['email'] ?? $data['parent_email'] ?? '');

        if (empty($firstName) && empty($combinedName) && empty($fullName)) {
            return null;
        }

        // Fast path: direct indexed database search on concrete columns
        $colQuery = static::query()->where('is_archived', false)->whereNull('deleted_at');
        if ($excludeId) {
            $colQuery->where('id', '!=', $excludeId);
        }

        if (! empty($firstName) && ! empty($surname)) {
            $colQuery->where(function ($q) use ($firstName, $surname) {
                $q->where(function ($nq) use ($firstName, $surname) {
                    $nq->where('candidate_first_name', $firstName)
                       ->where('candidate_last_name', $surname);
                });
            });
        } elseif (! empty($fullName)) {
            $parts = explode(' ', $fullName, 2);
            $colQuery->where('candidate_first_name', $parts[0]);
            if (isset($parts[1])) {
                $colQuery->where('candidate_last_name', $parts[1]);
            }
        } elseif (! empty($combinedName)) {
            $parts = explode(' ', $combinedName, 2);
            $colQuery->where('candidate_first_name', $parts[0]);
            if (isset($parts[1])) {
                $colQuery->where('candidate_last_name', $parts[1]);
            }
        }

        if (! empty($sacrament)) {
            $colQuery->where(function ($sq) use ($sacrament) {
                $sq->whereNull('sacrament_type')
                   ->orWhere('sacrament_type', '')
                   ->orWhere('sacrament_type', $sacrament);
            });
        }

        $directMatch = $colQuery->first();
        if ($directMatch) {
            return $directMatch;
        }

        // Fallback for unmigrated legacy JSON records where concrete columns are not populated
        $query = static::query()->where('is_archived', false)->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('candidate_first_name')
                  ->orWhere('candidate_first_name', '');
            });
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $candidates = $query->get();

        foreach ($candidates as $existing) {
            $exData = is_array($existing->child_data) ? $existing->child_data : [];
            $exFirst = trim($exData['candidate_first_name'] ?? $exData['first_name'] ?? $exData['child_firstname'] ?? '');
            $exSurname = trim($exData['candidate_surname'] ?? $exData['surname'] ?? $exData['last_name'] ?? $exData['candidate_last_name'] ?? $exData['child_surname'] ?? '');
            $exFullName = trim($exData['child_name'] ?? '');
            $exCombinedName = trim("{$exFirst} {$exSurname}");
            $exSacrament = trim($exData['sacrament_type'] ?? $exData['sacrament'] ?? '');
            $exDob = trim($exData['date_of_birth'] ?? $exData['dob'] ?? $exData['child_dob'] ?? '');
            $exEmail = trim($exData['email_address'] ?? $exData['email'] ?? $exData['parent_email'] ?? '');

            // Name match (case-insensitive)
            if (! empty($firstName) && ! empty($surname) && ! empty($exFirst) && ! empty($exSurname)) {
                $nameMatches = (strcasecmp($firstName, $exFirst) === 0 && strcasecmp($surname, $exSurname) === 0);
            } elseif (! empty($combinedName) && ! empty($exCombinedName)) {
                $nameMatches = (strcasecmp($combinedName, $exCombinedName) === 0);
            } elseif (! empty($fullName) && ! empty($exFullName)) {
                $nameMatches = (strcasecmp($fullName, $exFullName) === 0);
            } else {
                $nameMatches = false;
            }

            if (! $nameMatches) {
                continue;
            }

            // If both specify a sacrament and they differ, they are not duplicates (e.g. First Holy Communion vs Confirmation)
            if (! empty($sacrament) && ! empty($exSacrament) && strcasecmp($sacrament, $exSacrament) !== 0) {
                continue;
            }

            // Same sacrament match
            if (! empty($sacrament) && ! empty($exSacrament) && strcasecmp($sacrament, $exSacrament) === 0) {
                return $existing;
            }

            // Same DOB match
            if (! empty($dob) && ! empty($exDob) && $dob === $exDob) {
                return $existing;
            }

            // Same email match
            if (! empty($email) && ! empty($exEmail) && strcasecmp($email, $exEmail) === 0) {
                return $existing;
            }

            // If neither has differing sacrament/dob, it matches as duplicate
            if (empty($sacrament) || empty($exSacrament) || strcasecmp($sacrament, $exSacrament) === 0) {
                return $existing;
            }
        }

        return null;
    }

    public static function checkDuplicate(object $request)
    {
        $data = $request->child_data ?? [];
        $excludeId = $request->id ?? null;
        $duplicate = static::findDuplicate($data, $excludeId);

        if ($duplicate) {
            $dupData = is_array($duplicate->child_data) ? $duplicate->child_data : [];
            $dupFirst = $dupData['candidate_first_name'] ?? $dupData['first_name'] ?? '';
            $dupSurname = $dupData['candidate_surname'] ?? $dupData['surname'] ?? '';
            $dupName = trim("{$dupFirst} {$dupSurname}") ?: ($dupData['child_name'] ?? "ID #{$duplicate->id}");
            $dupSacrament = $dupData['sacrament_type'] ?? '';

            return [
                'is_duplicate' => true,
                'duplicate_child_id' => $duplicate->id,
                'duplicate_child_name' => $dupName,
                'sacrament_type' => $dupSacrament,
                'message' => "A record for child '{$dupName}' already exists".($dupSacrament ? " under sacrament '{$dupSacrament}'" : '')." (Record ID #{$duplicate->id}).",
            ];
        }

        return [
            'is_duplicate' => false,
            'message' => 'No duplicate found.',
        ];
    }

    public static function store(object $request)
    {
        $response = null;
        try {
            $data = $request->child_data ?? [];
            $excludeId = $request->id ?? null;

            // Generate idempotency key for duplicate prevention
            $churchId = $request->churches_id ?? ($data['churches_id'] ?? null);
            $firstName = strtolower(trim($data['candidate_first_name'] ?? $data['first_name'] ?? ''));
            $surname = strtolower(trim($data['candidate_surname'] ?? $data['surname'] ?? $data['candidate_last_name'] ?? ''));
            $sacramentType = strtolower(trim($data['sacrament_type'] ?? ''));
            $dob = strtolower(trim($data['date_of_birth'] ?? ''));

            $idempotencyKey = null;
            if ($firstName && $surname) {
                $idempotencyKey = hash('sha256', implode('|', [
                    $churchId ?? '',
                    $firstName,
                    $surname,
                    $sacramentType,
                    $dob,
                ]));

                // Check for existing child with same idempotency key (unless creating/updating specific ID)
                if (! $excludeId) {
                    $existing = static::where('idempotency_key', $idempotencyKey)
                        ->whereNull('deleted_at')
                        ->first();

                    if ($existing) {
                        $dupData = is_array($existing->child_data) ? $existing->child_data : [];
                        $dupFirst = $dupData['candidate_first_name'] ?? $dupData['first_name'] ?? '';
                        $dupSurname = $dupData['candidate_surname'] ?? $dupData['surname'] ?? '';
                        $dupName = trim("{$dupFirst} {$dupSurname}") ?: "ID #{$existing->id}";

                        throw ValidationException::withMessages([
                            'child_data' => ["Duplicate entry: Child '{$dupName}' is already registered (Record ID #{$existing->id})."],
                        ]);
                    }
                }
            }

            // Prevent duplicate child registration unless explicit override flag is set
            if (empty($request->force_duplicate) && empty($request->allow_duplicate)) {
                $duplicate = static::findDuplicate($data, $excludeId);
                if ($duplicate) {
                    $dupData = is_array($duplicate->child_data) ? $duplicate->child_data : [];
                    $dupFirst = $dupData['candidate_first_name'] ?? $dupData['first_name'] ?? '';
                    $dupSurname = $dupData['candidate_surname'] ?? $dupData['surname'] ?? '';
                    $dupName = trim("{$dupFirst} {$dupSurname}") ?: ($dupData['child_name'] ?? "ID #{$duplicate->id}");
                    $dupSacrament = $dupData['sacrament_type'] ?? '';

                    $msg = "Duplicate entry: Child '{$dupName}' is already registered".($dupSacrament ? " for {$dupSacrament}" : '')." (Record ID #{$duplicate->id}).";

                    throw ValidationException::withMessages([
                        'child_data' => [$msg],
                    ]);
                }
            }

            DB::beginTransaction();

            try {
                if ($request->id ?? null) {
                    $child = static::find($request->id);
                    $child->updated_at = now()->format('Y-m-d H:i:s');
                    $child->updated_user_id = $request->user?->id ?? null;
                } else {
                    $child = new static;
                    $child->created_user_id = $request->user?->id ?? null;
                    if ($request->ref_no ?? null) {
                        $data['ref_no'] = $request->ref_no;
                    }
                }
                $existingData = is_array($child->child_data) ? $child->child_data : (is_string($child->child_data) ? json_decode($child->child_data, true) : []) ?? [];
                $child->child_data = array_merge($existingData, $data);

                // Stamp the invoice from child data or school list so payments never
                // depend on the hardcoded fallback fee.
                $feeData = $child->child_data;
                if (! isset($feeData['invoice_amount'])) {
                    $fee = is_numeric($feeData['registration_fees'] ?? null)
                        ? (float) $feeData['registration_fees']
                        : SchoolList::resolveFeeFromData($feeData, $child->churches_id ?? $churchId);
                    if ($fee !== null) {
                        $feeData['invoice_amount'] = $fee;
                        if (! is_numeric($feeData['registration_fees'] ?? null)) {
                            $feeData['registration_fees'] = $fee;
                        }
                        $child->child_data = $feeData;
                    } else {
                        Log::warning('No invoice amount resolvable; default fee applies', [
                            'child_id' => $child->id,
                            'school' => $feeData['school_name'] ?? $feeData['school'] ?? null,
                        ]);
                    }
                }

                if (($request->application_status_id ?? null) !== null && $request->application_status_id !== '') {
                    $masterId = \App\Models\Settings\ApplicationStatusMaster::resolveId($request->application_status_id)
                        ?? (int) $request->application_status_id;
                    $child->application_status_id = $masterId;
                    $mappedStatus = ChildStatus::fromMasterId($masterId);
                    if ($mappedStatus) {
                        $child->status = $mappedStatus->value;
                    } elseif ($masterId === 1) {
                        $child->status = 'INCOMPLETE';
                    }
                } elseif (($request->status ?? null) !== null && $request->status !== '') {
                    $child->status = $request->status;
                    $child->application_status_id = ChildStatus::masterIdFor($request->status);
                } elseif (! ($request->id ?? null)) {
                    $child->application_status_id = ChildStatus::NotSent->masterId();
                    $child->status = ChildStatus::NotSent->value;
                }
                $child->idempotency_key = $idempotencyKey;

                $child->save();

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

            $response = static::first((object) ['id' => $child->id]);

            return $response;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error($e);

            throw $e;
        }
    }

    public static function deleteRecord(object $request)
    {
        $response = null;
        try {
            $child = static::find($request->id);
            if ($child) {
                $child->deleted_user_id = $request->user?->id ?? null;
                $child->save();
                $response = $child->delete();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function snapshot(object $request)
    {
        $response = null;
        try {
            $childId = $request->child_id;
            if (! $childId) {
                return $response;
            }

            $child = static::find($childId);
            if (! $child) {
                return $response;
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $query = ExternalForm::where('child_id', $childId);
            if (! empty($childData['registration_uuid'])) {
                $query->orWhereJsonContains('form_data->registration_uuid', $childData['registration_uuid']);
            }
            $record = $query->latest('created_at')->first();

            if ($record) {
                $response = [
                    'id' => $record->id,
                    'child_id' => $childId,
                    'external_form_id' => $record->id,
                    'original_data' => $record->form_data,
                    'status' => $record->status,
                    'created_at' => $record->created_at,
                ];
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function auditIndex(object $request)
    {
        $response = null;
        try {
            $record = static::findByIdentifier($request, true);
            if ($record) {
                $response = Common::paginateWithDefaults(
                    $record->audits()->with('user'),
                    $request
                );
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function findDuplicateEntries(object $request)
    {
        $response = null;
        try {
            $qry = static::select([
                'children.id', 'children.child_data',
                'children.status', 'children.email_type',
                'children.sacrament_type', 'children.created_at',
            ])->where('children.is_archived', false)
                ->whereNull('deleted_at');
            Common::filterChildData($qry, $request);
            $children = $qry->get();

            $groups = [];
            foreach ($children as $child) {
                $data = is_array($child->child_data) ? $child->child_data : [];
                $parentName = static::parentNameForGroup($data);
                $parentEmail = strtolower(trim(
                    $data['parent_email'] ?? $data['email_address'] ?? $data['email_id'] ?? $data['email'] ?? ''
                ));
                $sacrament = strtolower(trim($data['sacrament_type'] ?? $child->sacrament_type ?? ''));

                if (empty($parentName) && empty($parentEmail)) {
                    continue;
                }

                $key = $parentName.'|'.$parentEmail.'|'.$sacrament;
                $groups[$key][] = $child;
            }

            $duplicates = [];
            foreach ($groups as $key => $group) {
                if (count($group) < 2) {
                    continue;
                }

                $search = trim((string) ($request->search ?? ''));
                if ($search !== '') {
                    $haystack = $key;
                    foreach ($group as $member) {
                        $memberData = is_array($member->child_data) ? $member->child_data : [];
                        $haystack .= ' '.trim(
                            ($memberData['candidate_first_name'] ?? $memberData['first_name'] ?? '').' '.
                            ($memberData['candidate_surname'] ?? $memberData['surname'] ?? $memberData['last_name'] ?? '')
                        );
                    }
                    if (stripos($haystack, $search) === false) {
                        continue;
                    }
                }

                $first = is_array($group[0]->child_data) ? $group[0]->child_data : [];
                $duplicates[] = [
                    'group_key' => $key,
                    'parent_name' => static::parentNameForGroup($first),
                    'parent_email' => $first['parent_email'] ?? $first['email_address'] ?? $first['email_id'] ?? $first['email'] ?? '',
                    'sacrament_type' => $first['sacrament_type'] ?? $group[0]->sacrament_type ?? '',
                    'duplicate_cnt' => count($group),
                    'members' => is_array($group) ? array_values($group) : $group->values(),
                ];
            }

            usort($duplicates, fn ($a, $b) => $b['duplicate_cnt'] <=> $a['duplicate_cnt']);

            $page = (int) $request->input('page', 1);
            $limit = min((int) $request->input('limit', 15), 100);
            $total = count($duplicates);
            $lastPage = max(1, (int) ceil($total / $limit));
            $offset = ($page - 1) * $limit;

            $response = [
                'data' => array_slice($duplicates, $offset, $limit),
                'total' => $total,
                'per_page' => $limit,
                'current_page' => $page,
                'last_page' => $lastPage,
            ];

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    private static function parentNameForGroup(array $data): string
    {
        $father = trim(($data['father_firstname'] ?? $data['father_first_name'] ?? '').' '.($data['father_surname'] ?? ''));
        $mother = trim(($data['mother_firstname'] ?? $data['mother_first_name'] ?? '').' '.($data['mother_surname'] ?? ''));
        $parent = trim($data['parent_name'] ?? $data['parent_full_name'] ?? '');

        $name = trim($parent ?: trim("{$father} | {$mother}", ' |'));

        return strtolower($name);
    }

    public static function mergeDuplicates(object $request)
    {
        $response = null;
        try {
            $keepId = (int) $request->keep_child_id;
            $removeIds = array_values(array_unique(array_map('intval', (array) $request->remove_child_ids)));

            if (empty($removeIds)) {
                throw ValidationException::withMessages([
                    'remove_child_ids' => 'Select at least one duplicate to merge.'],
                );
            }

            if (in_array($keepId, $removeIds, true)) {
                throw ValidationException::withMessages([
                    'remove_child_ids' => 'The record to keep cannot be included in the records to remove.'],
                );
            }

            $allIds = array_merge([$keepId], $removeIds);
            $found = static::whereIn('id', $allIds)->whereNull('deleted_at')->pluck('id')->all();
            $missing = array_diff($allIds, $found);
            if (! empty($missing)) {
                throw ValidationException::withMessages([
                    'remove_child_ids' => 'One or more selected records no longer exist: #'.implode(', #', $missing)],
                );
            }

            // Server-side guard: a group can never be emptied (the kept record always remains).
            if (! in_array($keepId, $found, true)) {
                throw ValidationException::withMessages([
                    'keep_child_id' => 'The record to keep must remain in the group.'],
                );
            }

            DB::transaction(function () use ($keepId, $removeIds, $request) {
                static::repointChildReferences($removeIds, $keepId);

                ChildMergeLog::create([
                    'churches_id' => optional(static::find($keepId))->churches_id,
                    'keep_child_id' => $keepId,
                    'removed_child_ids' => $removeIds,
                    'created_user_id' => $request->user?->id ?? null,
                ]);

                static::whereIn('id', $removeIds)->get()->each(function ($child) use ($request) {
                    $child->deleted_user_id = $request->user?->id ?? null;
                    $child->save();
                    $child->delete();
                });
            });

            $response = [
                'keep_child_id' => $keepId,
                'removed_child_ids' => $removeIds,
            ];

            return $response;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error($e);

            throw $e;
        }
    }

    private static function repointChildReferences(array $fromIds, int $toId): void
    {
        $mainTables = [
            'receipts',
            'email_logs',
            'payment_intents',
            'payment_errors',
            'payment_verifications',
        ];
        foreach ($mainTables as $table) {
            DB::connection('mysql_main')
                ->table($table)
                ->whereIn('child_id', $fromIds)
                ->update(['child_id' => $toId]);
        }

        foreach (['notes', 'attachments'] as $table) {
            DB::connection('mysql_main')
                ->table($table)
                ->where('entity_type', 'child')
                ->whereIn('entity_id', $fromIds)
                ->update(['entity_id' => $toId]);
        }

        $externalTables = [
            'assigned_forms',
            'external_forms',
            'external_form_tokens',
            'external_form_submissions',
        ];
        foreach ($externalTables as $table) {
            DB::connection('mysql_external')
                ->table($table)
                ->whereIn('child_id', $fromIds)
                ->update(['child_id' => $toId]);
        }
    }

    public static function archivedChildren(object $request)
    {
        $response = null;
        try {
            $qry = static::select(array_merge(static::$fields, ['children.email_type']))
                ->where('children.is_archived', true)
                ->whereNull('deleted_at');

            $searchFields = [
                'father_name' => 'children.child_data',
                'child_name' => 'children.child_data',
                'mother_name' => 'children.child_data',
                'email_type' => 'children.email_type',
                'status' => 'children.status',
            ];

            if (($request->search ?? null) && is_array($request->search)) {
                $field = $request->search['field'] ?? null;
                $text = $request->search['text'] ?? null;

                if ($field && $text && isset($searchFields[$field])) {
                    $escapedText = addcslashes($text, '%_\\');
                    $like = '%'.$escapedText.'%';

                    if ($field === 'father_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.father_first_name', 'LIKE', $like)
                                ->orWhere('children.father_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_first_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'child_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.candidate_first_name', 'LIKE', $like)
                                ->orWhere('children.candidate_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_surname') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'mother_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.mother_first_name', 'LIKE', $like)
                                ->orWhere('children.mother_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_first_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'email_type') {
                        $qry->where('children.email_type', 'LIKE', $like);
                    } elseif ($field === 'status') {
                        $qry->where('children.status', 'LIKE', $like);
                    }
                }
            }

            $qry = Common::filterChildData($qry, $request);
            $qry = Common::orderIndex($request, $qry, ['id', 'status', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function restoreChild(object $request)
    {
        $response = null;
        try {
            $child = static::find($request->id);
            if ($child) {
                $child->is_archived = false;
                $child->save();
                $response = static::first((object) ['id' => $child->id]);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function retrySync(object $request)
    {
        $response = null;
        try {
            $request->validate([
                'external_form_id' => 'required|integer|exists:mysql_external.external_forms,id',
            ]);

            $externalForm = ExternalForm::find($request->external_form_id);
            if (! $externalForm) {
                throw ValidationException::withMessages([
                    'external_form_id' => 'External form not found.',
                ]);
            }

            $formData = is_array($externalForm->form_data) ? $externalForm->form_data : [];

            // Extract metadata prefixed with _
            $registrationUuid = $formData['_registration_uuid'] ?? null;
            $churchId = $formData['_church_id'] ?? null;
            $sacramentType = $formData['_sacrament_type'] ?? 'First Holy Communion';

            // Check if child already exists
            $child = null;
            if ($registrationUuid) {
                $child = static::where('uuid', $registrationUuid)->first();
            }

            if (! $child) {
                // Create new child record
                $child = new static;
                $child->uuid = $registrationUuid ?? (string) Str::uuid();
                $child->child_data = $formData;
                $child->sacrament_type = $sacramentType;
                $child->email_type = strtolower($sacramentType);
                $child->churches_id = $churchId;
                $child->status = ChildStatus::NotSent->value;
                $child->save();
            } else {
                // Merge data into existing child
                $currentData = is_array($child->child_data) ? $child->child_data : [];
                $child->child_data = array_merge($currentData, $formData);
                $child->save();
            }

            $response = static::first((object) ['id' => $child->id]);

            return $response;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error($e);

            throw $e;
        }
    }

    public static function childDemographics(object $request)
    {
        $response = null;
        try {
            $child = static::find($request->child_id);
            if ($child) {
                $data = $child->child_data ?? [];
                $response = $data['demographics'] ?? [];
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function updateChildDemographics(object $request)
    {
        $response = null;
        try {
            $child = static::find($request->child_id);
            if ($child) {
                $data = $child->child_data ?? [];
                $data['demographics'] = [
                    'ethnicity' => $request->ethnicity ?? null,
                    'nationality' => $request->nationality ?? null,
                    'language' => $request->language ?? null,
                ];
                $child->child_data = $data;
                $child->save();
                $response = $data['demographics'];
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function storeBaptismRegistration(array $childData, ?string $uuid = null, ?string $continuationToken = null): array
    {
        try {
            if ($uuid || $continuationToken) {
                $verifiedUuid = Token::verifyContinuation($continuationToken, $uuid);
                if (! $verifiedUuid) {
                    return [
                        'success' => false,
                        'status_code' => 401,
                        'message' => 'Invalid or expired continuation token.',
                    ];
                }

                $existingChild = static::where('uuid', $verifiedUuid)->first();
                if (! $existingChild) {
                    return [
                        'success' => false,
                        'status_code' => 404,
                        'message' => 'Registration not found.',
                    ];
                }

                $updated = static::updateBaptismRegistration($existingChild, $childData);
                $updated['status_code'] = $updated['success'] ? 200 : 400;

                return $updated;
            }

            $duplicate = static::findBaptismDuplicate($childData);
            if ($duplicate) {
                return [
                    'success' => false,
                    'duplicate' => true,
                    'status_code' => 409,
                    'message' => 'A baptism registration for this child already exists. Please use your continuation link to update it.',
                ];
            }

            $firstName = strtolower(trim($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? ''));
            $surname = strtolower(trim($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
            $dob = strtolower(trim($childData['date_of_birth'] ?? $childData['child_dob'] ?? ''));
            $churchId = $childData['churches_id'] ?? null;

            $idempotencyKey = null;
            if ($firstName && $surname) {
                $idempotencyKey = hash('sha256', implode('|', [
                    $churchId ?? '',
                    $firstName,
                    $surname,
                    SacramentType::Baptism->value,
                    $dob,
                ]));

                $existing = static::where('idempotency_key', $idempotencyKey)
                    ->whereNull('deleted_at')
                    ->first();

                if ($existing) {
                    return [
                        'success' => false,
                        'duplicate' => true,
                        'status_code' => 409,
                        'message' => 'A baptism registration for this child already exists. Please use your continuation link to update it.',
                    ];
                }
            }

            return DB::transaction(function () use ($childData, $idempotencyKey) {
                $child = new static;
                $child->child_data = $childData;
                $child->sacrament_type = SacramentType::Baptism->value;
                $child->email_type = SacramentType::Baptism->emailType();
                $child->idempotency_key = $idempotencyKey;

                static::setBaptismFields($child, $childData);

                $church = Church::resolveChurch(
                    $childData['churches_id'] ?? null,
                    $childData['parish'] ?? null,
                    $childData['baptised_parish'] ?? null,
                    $childData['church'] ?? null
                );
                if ($church) {
                    $child->churches_id = $church->id;
                }

                $targetStatus = ChildStatus::resolveSubmissionStatus($childData, $child->churches_id, SacramentType::Baptism->value);
                $isCompleted = ! empty($childData['commitment_agreed']) || ! empty($childData['parent_signature']);
                if ($targetStatus === ChildStatus::Approved->value || $isCompleted) {
                    $child->application_status_id = ChildStatus::masterIdFor($targetStatus);
                    $child->status = $targetStatus;
                    if ($targetStatus === ChildStatus::Approved->value) {
                        $child->approved_at = now();
                    }
                } else {
                    $child->application_status_id = ChildStatus::NotSent->masterId();
                    $child->status = ChildStatus::NotSent->value;
                }

                $child->completed_at = now();

                $paymentChoice = $childData['payment_choice'] ?? $childData['volunter_contribute'] ?? $childData['voluntary_contribute'] ?? '';
                $paymentChoiceLower = strtolower(trim((string) $paymentChoice));
                if (in_array($paymentChoiceLower, ['now', 'pay now'])) {
                    $child->contribution_status = ContributionStatus::Pending->value;
                } elseif (in_array($paymentChoiceLower, ['later', 'pay later', 'no'])) {
                    $child->contribution_status = ContributionStatus::Scheduled->value;
                    $child->enrolment_form_status = EnrolmentFormStatus::NotSent->value;
                } else {
                    $child->contribution_status = ContributionStatus::Skipped->value;
                }

                $child->save();
                static::syncCertificatesFromPayload($child, $childData);

                return [
                    'success' => true,
                    'status_code' => 201,
                    'child' => $child,
                    'child_id' => $child->id,
                    'uuid' => $child->uuid,
                    'continuation_token' => Token::encodeContinuation($child->uuid),
                    'message' => 'Baptism registration submitted successfully.',
                ];
            });
        } catch (\Exception $e) {
            Log::error('Failed to store baptism registration', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Unable to submit baptism registration. Please try again.',
            ];
        }
    }

    public static function updateBaptismRegistration(Child $child, array $childData): array
    {
        try {
            return DB::transaction(function () use ($child, $childData) {
                $currentData = is_array($child->child_data) ? $child->child_data : [];
                $childData['submitted_at'] = now()->toIso8601String();
                $child->child_data = array_merge($currentData, $childData);

                static::setBaptismFields($child, $childData);

                if (! $child->churches_id) {
                    $church = Church::resolveChurch(
                        $childData['churches_id'] ?? null,
                        $childData['parish'] ?? null,
                        $childData['baptised_parish'] ?? null,
                        $childData['church'] ?? null
                    );
                    if ($church) {
                        $child->churches_id = $church->id;
                    }
                }

                $oldStatus = $child->status;
                $targetStatus = ChildStatus::resolveSubmissionStatus($child->child_data, $child->churches_id, SacramentType::Baptism->value);
                if ($oldStatus === ChildStatus::Approved->value) {
                    $targetStatus = ChildStatus::Approved->value;
                }
                $child->status = $targetStatus;
                if (! $child->completed_at) {
                    $child->completed_at = now();
                }
                if ($targetStatus === ChildStatus::Approved->value && ! $child->approved_at) {
                    $child->approved_at = now();
                }

                $paymentChoice = $childData['payment_choice'] ?? $childData['volunter_contribute'] ?? $childData['voluntary_contribute'] ?? '';
                $paymentChoiceLower = strtolower(trim((string) $paymentChoice));
                if (in_array($paymentChoiceLower, ['now', 'pay now'])) {
                    $child->contribution_status = ContributionStatus::Pending->value;
                } elseif (in_array($paymentChoiceLower, ['later', 'pay later', 'no'])) {
                    $child->contribution_status = ContributionStatus::Scheduled->value;
                    if ($child->enrolment_form_status === null) {
                        $child->enrolment_form_status = EnrolmentFormStatus::NotSent->value;
                    }
                }

                $child->save();

                if ($oldStatus !== $targetStatus) {
                    try {
                        event(new ChildStatusChanged($child, $oldStatus, $targetStatus));
                    } catch (\Exception $e) {
                        Log::warning('Failed to dispatch ChildStatusChanged event in Child::updateBaptismRegistration', [
                            'child_id' => $child->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                return [
                    'success' => true,
                    'status' => $child->status,
                    'child' => $child,
                    'message' => 'Baptism registration updated successfully.',
                ];
            });
        } catch (\Exception $e) {
            Log::error('Failed to update baptism registration', [
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Unable to update baptism registration. Please try again.',
            ];
        }
    }

    public static function findBaptismDuplicate(array $childData): ?Child
    {
        $firstName = $childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '';
        $lastName = $childData['candidate_last_name'] ?? $childData['candidate_surname'] ?? $childData['child_surname'] ?? '';
        $dob = static::normalizeDateValue($childData['date_of_birth'] ?? $childData['child_dob'] ?? null);

        if (empty($firstName) || empty($lastName) || empty($dob)) {
            return null;
        }

        return static::withoutGlobalScopes()
            ->where('is_archived', false)
            ->where(function ($q) {
                $q->where('sacrament_type', SacramentType::Baptism->value)
                  ->orWhere('sacrament_type', 'baptism');
            })
            ->where(function ($sq) use ($firstName, $lastName, $dob) {
                $sq->where('candidate_first_name', $firstName)
                   ->where('candidate_last_name', $lastName)
                   ->whereDate('date_of_birth', $dob);
            })
            ->first();
    }

    public static function setBaptismFields(Child $child, array $data): void
    {
        $child->godfather_name = $data['godfather_fullname'] ?? $data['godfather_name'] ?? null;
        $child->godfather_dob = static::normalizeDateValue($data['godfather_dob'] ?? null);
        $child->godmother_name = $data['godmother_fullname'] ?? $data['godmother_name'] ?? null;
        $child->godmother_dob = static::normalizeDateValue($data['godmother_dob'] ?? null);
        $child->father_religion = $data['father_religion'] ?? null;
        $child->mother_religion = $data['mother_religion'] ?? null;
        $child->mother_maiden_name = $data['mother_maiden_name'] ?? null;
        $child->is_request_own_cert = ! empty($data['is_request_my_baptism_cert']) || ! empty($data['is_request_own_cert']);
        $child->is_request_child_cert = ! empty($data['is_request_child_baptism_cert']) || ! empty($data['is_request_child_cert']);
    }

    public const MAX_CERT_FILE_SIZE = 5242880; // 5MB

    public const ALLOWED_CERT_EXTENSIONS = ['png', 'jpeg', 'jpg', 'pdf'];

    public const ALLOWED_CERT_MIME_MAP = [
        'png' => 'image/png',
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'pdf' => 'application/pdf',
    ];

    /**
     * Resolve the folder key for a child's disk storage (UUID preferred, ID fallback).
     */
    public static function certFolderKey(Child $child): string
    {
        if (! empty($child->uuid)) {
            return (string) $child->uuid;
        }

        $uuid = (string) Str::uuid();
        $child->uuid = $uuid;

        return $uuid;
    }

    /**
     * Upload baptism certificate files for Communion / Confirmation (Church_michael uploadChildBaptismRefFiles).
     * Stores under baptism-certs/{uuid}/first_holy_child/ and archives prior files to archive/.
     */
    public static function uploadChildBaptismRefFiles(Child $child, mixed $files, bool $persist = true): array
    {
        $items = static::normalizeCertificateInputs($files);
        if (empty($items)) {
            return [];
        }

        $folderKey = static::certFolderKey($child);
        $baseDir = "baptism-certs/{$folderKey}/first_holy_child";
        $archiveDir = "{$baseDir}/archive";

        $uploaded = [];
        try {
            static::archiveDirectoryFiles($baseDir, $archiveDir);

            $primaryBasename = null;
            $primaryMeta = null;

            foreach ($items as $index => $item) {
                $ext = $item['ext'];
                $storedName = ($index === 0)
                    ? "{$folderKey}.{$ext}"
                    : "{$folderKey}_".($index + 1).".{$ext}";
                $path = "{$baseDir}/{$storedName}";

                static::writeCertificateToPublicDisk($path, $item);
                $uploaded[] = $path;

                if ($index === 0) {
                    $primaryBasename = $storedName;
                    $primaryMeta = [
                        'name' => $item['name'],
                        'stored_name' => $storedName,
                        'size' => $item['size'],
                        'type' => $item['mime'],
                        'path' => $path,
                    ];
                }
            }

            if (! empty($uploaded)) {
                $currentData = is_array($child->child_data) ? $child->child_data : [];
                $paths = is_array($currentData['baptism_cert_paths'] ?? null) ? $currentData['baptism_cert_paths'] : [];
                $paths['child_baptism'] = $uploaded;
                $currentData['baptism_cert_paths'] = $paths;
                $currentData['baptism_certificate_file'] = $primaryBasename;
                $currentData['baptism_certificate'] = $primaryMeta;

                $child->child_data = $currentData;
                $child->baptism_certificate_file = $primaryBasename;

                if ($persist) {
                    $child->save();
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed to upload child baptism reference files', [
                'child_id' => $child->id,
                'uuid' => $child->uuid,
                'error' => $e->getMessage(),
            ]);

            static::cleanupUploadedPaths($uploaded);

            if ($e instanceof \InvalidArgumentException) {
                throw $e;
            }

            return [];
        }

        return $uploaded;
    }

    /**
     * Upload baptism request certificate files (Church_michael uploadBaptismCertFiles).
     * Stores under baptism-certs/{uuid}/baptism_request/ with SPTSTRFLE naming and date-stamped archive.
     */
    public static function uploadBaptismCertFiles(Child $child, string $module, mixed $files, bool $persist = true): array
    {
        $allowedModules = ['my_baptism_cert', 'child_baptism_cert'];
        if (! in_array($module, $allowedModules, true)) {
            throw new \InvalidArgumentException("Invalid baptism certificate module: {$module}");
        }

        $items = static::normalizeCertificateInputs($files);
        if (empty($items)) {
            return [];
        }

        $folderKey = static::certFolderKey($child);
        $baseDir = "baptism-certs/{$folderKey}/baptism_request";
        $backupDir = "{$baseDir}/".now()->format('Y-m-d');

        $uploaded = [];
        try {
            static::archiveMatchingBaptismRequestFiles($baseDir, $backupDir, $module);

            $lastSavedFilename = null;
            $lastMeta = null;

            foreach ($items as $item) {
                $ext = $item['ext'];
                $lowerName = strtolower($item['name']);
                $suffix = ".{$ext}";
                if (str_ends_with($lowerName, $suffix)) {
                    $storedName = substr($lowerName, 0, -strlen($suffix))."SPTSTRFLE{$module}{$suffix}";
                } else {
                    $storedName = "{$lowerName}SPTSTRFLE{$module}{$suffix}";
                }

                $path = "{$baseDir}/{$storedName}";
                static::writeCertificateToPublicDisk($path, $item);
                $uploaded[] = $path;

                $lastSavedFilename = $storedName;
                $lastMeta = [
                    'name' => $item['name'],
                    'stored_name' => $storedName,
                    'size' => $item['size'],
                    'type' => $item['mime'],
                    'path' => $path,
                ];
            }

            if (! empty($uploaded)) {
                $currentData = is_array($child->child_data) ? $child->child_data : [];
                $paths = is_array($currentData['baptism_cert_paths'] ?? null) ? $currentData['baptism_cert_paths'] : [];
                $paths[$module] = $uploaded;
                $currentData['baptism_cert_paths'] = $paths;

                $pathColumn = $module === 'my_baptism_cert' ? 'my_baptism_cert_path' : 'child_baptism_cert_path';
                $metaKey = $module === 'my_baptism_cert' ? 'my_baptism_certificate' : 'child_baptism_certificate';
                $currentData[$pathColumn] = $lastSavedFilename;
                $currentData[$metaKey] = $lastMeta;

                if ($module === 'child_baptism_cert') {
                    $currentData['baptism_certificate_file'] = $lastSavedFilename;
                    $currentData['baptism_certificate'] = $lastMeta;
                    $child->baptism_certificate_file = $lastSavedFilename;
                }

                $child->child_data = $currentData;

                if ($persist) {
                    $child->save();
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed to upload baptism request certificate files', [
                'child_id' => $child->id,
                'uuid' => $child->uuid,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);

            static::cleanupUploadedPaths($uploaded);

            if ($e instanceof \InvalidArgumentException) {
                throw $e;
            }

            return [];
        }

        return $uploaded;
    }

    /**
     * Backward-compatible wrapper that routes certificate uploads by key/sacrament type.
     */
    public static function uploadCertificates(Child $child, array $files): array
    {
        $uploaded = [];

        if (! empty($files['my_baptism_cert'])) {
            $uploaded['my_baptism_cert'] = static::uploadBaptismCertFiles($child, 'my_baptism_cert', $files['my_baptism_cert']);
        }
        if (! empty($files['child_baptism_cert_req'])) {
            $uploaded['child_baptism_cert'] = static::uploadBaptismCertFiles($child, 'child_baptism_cert', $files['child_baptism_cert_req']);
        }

        $remaining = array_diff_key($files, array_flip(['my_baptism_cert', 'child_baptism_cert_req']));
        if (! empty($remaining)) {
            $uploaded['child_baptism'] = static::uploadChildBaptismRefFiles($child, array_values($remaining));
        }

        return $uploaded;
    }

    /**
     * Extract and store baptism certificates from multipart request files and/or base64 child_data fields.
     */
    public static function syncCertificatesFromPayload(Child $child, array $childData = [], ?\Illuminate\Http\Request $request = null, bool $persist = true): void
    {
        $sacramentValue = $child->sacrament_type ?? ($childData['sacrament_type'] ?? null);
        $isBaptismRequest = in_array((string) $sacramentValue, ['3', 'baptism', 'Baptism', 'Baptism Request'], true);

        if ($isBaptismRequest) {
            $myCert = $request?->file('my_baptism_cert') ?? ($childData['my_baptism_certificate'] ?? null);
            if (! empty($myCert) && static::hasUploadableContent($myCert)) {
                static::uploadBaptismCertFiles($child, 'my_baptism_cert', $myCert, false);
            }

            $childCert = $request?->file('child_baptism_cert_req')
                ?? $request?->file('child_baptism_cert')
                ?? ($childData['child_baptism_certificate'] ?? $childData['baptism_certificate'] ?? null);
            if (! empty($childCert) && static::hasUploadableContent($childCert)) {
                static::uploadBaptismCertFiles($child, 'child_baptism_cert', $childCert, false);
            }
        } else {
            $certInput = $request?->file('child_baptism_cert')
                ?? $request?->file('baptism_certificate')
                ?? ($childData['baptism_certificate'] ?? null);
            if (! empty($certInput) && static::hasUploadableContent($certInput)) {
                static::uploadChildBaptismRefFiles($child, $certInput, false);
            }
        }

        if ($persist && $child->isDirty()) {
            $child->save();
        }
    }

    protected static function hasUploadableContent(mixed $input): bool
    {
        if ($input instanceof UploadedFile) {
            return $input->isValid();
        }
        if (is_array($input)) {
            if (array_key_exists('base64', $input)) {
                return ! empty($input['base64']);
            }
            foreach ($input as $item) {
                if (static::hasUploadableContent($item)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Normalize UploadedFile(s) or base64 payload(s) into validated file descriptors.
     *
     * @return array<int, array{name:string, ext:string, mime:string, size:int, contents:?string, uploaded_file:?UploadedFile}>
     */
    protected static function normalizeCertificateInputs(mixed $input): array
    {
        if (empty($input)) {
            return [];
        }

        if ($input instanceof UploadedFile || (is_array($input) && (array_key_exists('base64', $input) || array_key_exists('name', $input)))) {
            $candidates = [$input];
        } elseif (is_array($input)) {
            $candidates = $input;
        } else {
            return [];
        }

        $normalized = [];
        foreach ($candidates as $candidate) {
            if ($candidate instanceof UploadedFile) {
                if (! $candidate->isValid()) {
                    continue;
                }
                $size = (int) $candidate->getSize();
                if ($size > static::MAX_CERT_FILE_SIZE) {
                    throw new \InvalidArgumentException('Maximum file upload size is 5MB.');
                }
                $ext = strtolower($candidate->getClientOriginalExtension() ?: $candidate->guessExtension() ?: '');
                if (! in_array($ext, static::ALLOWED_CERT_EXTENSIONS, true)) {
                    throw new \InvalidArgumentException('Invalid file type. Allowed types: png, jpeg, jpg, pdf.');
                }
                $normalized[] = [
                    'name' => $candidate->getClientOriginalName() ?: "certificate.{$ext}",
                    'ext' => $ext,
                    'mime' => $candidate->getMimeType() ?: (static::ALLOWED_CERT_MIME_MAP[$ext] ?? 'application/octet-stream'),
                    'size' => $size,
                    'contents' => null,
                    'uploaded_file' => $candidate,
                ];
            } elseif (is_array($candidate) && ! empty($candidate['base64'])) {
                $rawBase64 = (string) $candidate['base64'];
                $detectedMime = null;
                if (preg_match('/^data:([^;]+);base64,(.*)$/s', $rawBase64, $matches)) {
                    $detectedMime = strtolower(trim($matches[1]));
                    $rawBase64 = $matches[2];
                }
                $decoded = base64_decode($rawBase64, true);
                if ($decoded === false) {
                    throw new \InvalidArgumentException('Invalid base64 certificate payload.');
                }
                $size = strlen($decoded);
                if ($size > static::MAX_CERT_FILE_SIZE) {
                    throw new \InvalidArgumentException('Maximum file upload size is 5MB.');
                }
                $origName = (string) ($candidate['name'] ?? '');
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if ($ext === '' && $detectedMime) {
                    $ext = array_search($detectedMime, static::ALLOWED_CERT_MIME_MAP, true) ?: '';
                }
                if ($ext === '' && ! empty($candidate['type'])) {
                    $ext = array_search(strtolower((string) $candidate['type']), static::ALLOWED_CERT_MIME_MAP, true) ?: '';
                }
                if (! in_array($ext, static::ALLOWED_CERT_EXTENSIONS, true)) {
                    throw new \InvalidArgumentException('Invalid file type. Allowed types: png, jpeg, jpg, pdf.');
                }
                $normalized[] = [
                    'name' => $origName !== '' ? $origName : "certificate.{$ext}",
                    'ext' => $ext,
                    'mime' => $detectedMime ?: ($candidate['type'] ?? static::ALLOWED_CERT_MIME_MAP[$ext]),
                    'size' => $size,
                    'contents' => $decoded,
                    'uploaded_file' => null,
                ];
            }
        }

        return $normalized;
    }

    protected static function writeCertificateToPublicDisk(string $path, array $item): void
    {
        $disk = Storage::disk('public');
        $directory = dirname($path);
        $filename = basename($path);
        $disk->makeDirectory($directory);

        if ($item['uploaded_file'] instanceof UploadedFile) {
            $item['uploaded_file']->storeAs($directory, $filename, 'public');
        } else {
            $disk->put($path, (string) $item['contents']);
        }
    }

    protected static function archiveDirectoryFiles(string $baseDir, string $archiveDir): void
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($baseDir)) {
            return;
        }

        foreach ($disk->files($baseDir) as $filePath) {
            static::moveFileToArchive($filePath, $archiveDir);
        }
    }

    protected static function archiveMatchingBaptismRequestFiles(string $baseDir, string $backupDir, string $module): void
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($baseDir)) {
            return;
        }

        $marker = "SPTSTRFLE{$module}.";
        foreach ($disk->files($baseDir) as $filePath) {
            if (str_contains(basename($filePath), $marker)) {
                static::moveFileToArchive($filePath, $backupDir);
            }
        }
    }

    protected static function moveFileToArchive(string $filePath, string $targetDir): void
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory($targetDir);
        $basename = basename($filePath);
        $target = "{$targetDir}/{$basename}";
        if ($disk->exists($target)) {
            $info = pathinfo($basename);
            $extPart = isset($info['extension']) ? ".{$info['extension']}" : '';
            $target = "{$targetDir}/{$info['filename']}_".now()->format('His')."{$extPart}";
        }
        $disk->move($filePath, $target);
    }

    protected static function cleanupUploadedPaths(array $paths): void
    {
        $disk = Storage::disk('public');
        foreach ($paths as $path) {
            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (\Throwable $cleanupEx) {
                Log::warning('Failed to clean up uploaded certificate file', ['path' => $path]);
            }
        }
    }

    public static function acceptCertificate(Child $child, int $verifiedBy): void
    {
        try {
            $child->baptism_cert_verify_status = 'accepted';
            $child->baptism_cert_verified_at = now();
            $child->baptism_cert_verified_by = $verifiedBy;
            $child->application_status_id = ChildStatus::Approved->masterId();
            $child->status = ChildStatus::Approved->value;
            $child->approved_at = now();
            $child->save();
        } catch (\Exception $e) {
            Log::error('Failed to accept baptism certificate', [
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public static function rejectCertificate(
        Child $child,
        int $verifiedBy,
        ?string $reason = null,
        string $currentTab = 'sent'
    ): void {
        try {
            $oldStatus = $child->status;

            $newStatus = in_array($currentTab, ['sent', 'resent', 'completed'], true)
                ? ChildStatus::Resent->value
                : ChildStatus::Sent->value;

            $child->baptism_cert_verify_status = 'rejected';
            $child->baptism_cert_verified_at = now();
            $child->baptism_cert_verified_by = $verifiedBy;
            $child->application_status_id = ChildStatus::masterIdFor($newStatus);
            $child->status = $newStatus;
            $child->sent_at = now();
            if ($verifiedBy > 0) {
                $child->updated_user_id = $verifiedBy;
            }

            $currentData = is_array($child->child_data) ? $child->child_data : [];
            $currentData['baptism_cert_rejection_reason'] = $reason;
            $currentData['baptism_cert_rejected_at'] = now()->toIso8601String();
            if ($verifiedBy > 0) {
                $verifierUser = \App\Models\User\User::find($verifiedBy);
                $currentData['baptism_cert_rejected_by'] = $verifiedBy;
                $currentData['baptism_cert_rejected_by_name'] = $verifierUser?->display_name ?: ($verifierUser?->username ?: null);
            }
            $child->child_data = $currentData;

            $child->save();

            static::revertExternalForm($child);

            try {
                event(new ChildStatusChanged($child, $oldStatus, $newStatus));
            } catch (\Exception $e) {
                Log::warning('Failed to dispatch ChildStatusChanged event in rejectCertificate', [
                    'child_id' => $child->id,
                    'error' => $e->getMessage(),
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Failed to reject baptism certificate', [
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private static function revertExternalForm(Child $child): void
    {
        try {
            $externalForm = ExternalForm::where('child_id', $child->id)
                ->orderByDesc('id')
                ->first();

            if (! $externalForm) {
                $externalForm = ExternalForm::create([
                    'child_id' => $child->id,
                    'form_data' => is_array($child->child_data) ? $child->child_data : [],
                    'status' => 1,
                    'email_verified' => false,
                ]);
            } else {
                $externalForm->update([
                    'status' => 1,
                    'email_verified' => false,
                ]);
            }

            AssignedForm::where('child_id', $child->id)->update([
                'status' => 1,
                'completed_at' => null,
            ]);
        } catch (\Exception $e) {
            Log::warning('Failed to revert external form during baptism certificate rejection', [
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function getChildNameAttribute(): ?string
    {
        return trim(($this->candidate_first_name ?? '').' '.($this->candidate_last_name ?? '')) ?: ($this->attributes['child_name'] ?? null);
    }

    public function setChildNameAttribute($value): void
    {
        $this->attributes['child_name'] = $value;
        $parts = explode(' ', trim((string) $value), 2);
        if (! isset($this->attributes['candidate_first_name'])) {
            $this->attributes['candidate_first_name'] = $parts[0] ?? null;
        }
        if (! isset($this->attributes['candidate_last_name']) && isset($parts[1])) {
            $this->attributes['candidate_last_name'] = $parts[1];
        }
    }

    public function getDataAttribute(): array
    {
        return $this->getChildDataAttribute($this->attributes['child_data'] ?? null);
    }

    public function setDataAttribute($value): void
    {
        $this->setChildDataAttribute($value);
    }

    public function getChildDataAttribute($value = null): array
    {
        $existing = is_string($value) ? json_decode($value, true) : (is_array($value) ? $value : []);
        if (! is_array($existing)) {
            $existing = [];
        }

        $formatDate = static fn ($val): ?string => $val instanceof \DateTimeInterface
            ? $val->format('Y-m-d')
            : static::normalizeDateValue($val);
        $dobFormatted = $formatDate($this->date_of_birth);
        $baptismDateFormatted = $formatDate($this->baptism_date);
        $godfatherDobFormatted = $formatDate($this->godfather_dob);
        $godmotherDobFormatted = $formatDate($this->godmother_dob);

        $synthetic = [
            'candidate_first_name' => $this->candidate_first_name ?? ($existing['candidate_first_name'] ?? $existing['child_firstname'] ?? null),
            'child_firstname' => $this->candidate_first_name ?? ($existing['child_firstname'] ?? $existing['candidate_first_name'] ?? null),
            'candidate_last_name' => $this->candidate_last_name ?? ($existing['candidate_last_name'] ?? $existing['child_surname'] ?? null),
            'child_surname' => $this->candidate_last_name ?? ($existing['child_surname'] ?? $existing['candidate_last_name'] ?? null),
            'candidate_surname' => $this->candidate_last_name ?? ($existing['candidate_surname'] ?? $existing['candidate_last_name'] ?? null),
            'child_name' => $this->child_name,
            'date_of_birth' => $dobFormatted ?? ($existing['date_of_birth'] ?? $existing['child_dob'] ?? null),
            'child_dob' => $dobFormatted ?? ($existing['child_dob'] ?? $existing['date_of_birth'] ?? null),
            'gender' => $this->gender ?? ($existing['gender'] ?? null),
            'special_needs' => $this->special_needs ?? ($existing['special_needs'] ?? null),
            'father_first_name' => $this->father_first_name ?? ($existing['father_first_name'] ?? $existing['father_firstname'] ?? null),
            'father_firstname' => $this->father_first_name ?? ($existing['father_firstname'] ?? $existing['father_first_name'] ?? null),
            'father_last_name' => $this->father_last_name ?? ($existing['father_last_name'] ?? $existing['father_surname'] ?? null),
            'father_surname' => $this->father_last_name ?? ($existing['father_surname'] ?? $existing['father_last_name'] ?? null),
            'father_religion' => $this->father_religion ?? ($existing['father_religion'] ?? null),
            'mother_first_name' => $this->mother_first_name ?? ($existing['mother_first_name'] ?? $existing['mother_firstname'] ?? null),
            'mother_firstname' => $this->mother_first_name ?? ($existing['mother_firstname'] ?? $existing['mother_first_name'] ?? null),
            'mother_last_name' => $this->mother_last_name ?? ($existing['mother_last_name'] ?? $existing['mother_surname'] ?? null),
            'mother_surname' => $this->mother_last_name ?? ($existing['mother_surname'] ?? $existing['mother_last_name'] ?? null),
            'mother_maiden_name' => $this->mother_maiden_name ?? ($existing['mother_maiden_name'] ?? null),
            'mother_religion' => $this->mother_religion ?? ($existing['mother_religion'] ?? null),
            'email_address' => $this->email_address ?? ($existing['email_address'] ?? $existing['parent_email'] ?? $existing['email'] ?? null),
            'parent_email' => $this->email_address ?? ($existing['parent_email'] ?? $existing['email_address'] ?? null),
            'mobile_number' => $this->mobile_number ?? ($existing['mobile_number'] ?? $existing['parent_mobile'] ?? $existing['mobile'] ?? null),
            'parent_mobile' => $this->mobile_number ?? ($existing['parent_mobile'] ?? $existing['mobile_number'] ?? null),
            'parent_email_type' => $this->parent_email_type ?? ($existing['parent_email_type'] ?? null),
            'street_address' => $this->street_address ?? ($existing['street_address'] ?? $existing['child_address1'] ?? null),
            'child_address1' => $this->street_address ?? ($existing['child_address1'] ?? $existing['street_address'] ?? null),
            'address_line_2' => $this->address_line_2 ?? ($existing['address_line_2'] ?? $existing['child_address2'] ?? null),
            'city' => $this->city ?? ($existing['city'] ?? $existing['child_town'] ?? null),
            'state_region' => $this->state_region ?? ($existing['state_region'] ?? $existing['child_state_region'] ?? null),
            'county' => $this->county ?? ($existing['county'] ?? $existing['child_county'] ?? null),
            'eircode' => $this->eircode ?? ($existing['eircode'] ?? $existing['child_eircode'] ?? null),
            'country' => $this->country ?? ($existing['country'] ?? $existing['child_country'] ?? 'Ireland'),
            'school_id' => $this->school_id ?? ($existing['school_id'] ?? null),
            'school_name' => $this->school_name ?? ($existing['school_name'] ?? $existing['school'] ?? $existing['child_school'] ?? null),
            'school' => $this->school_name ?? ($existing['school'] ?? $existing['school_name'] ?? null),
            'child_school' => $this->school_name ?? ($existing['child_school'] ?? $existing['school_name'] ?? null),
            'teacher_id' => $this->teacher_id ?? ($existing['teacher_id'] ?? null),
            'teacher_name' => $this->teacher_name ?? ($existing['teacher_name'] ?? $existing['child_teacher'] ?? null),
            'child_teacher' => $this->teacher_name ?? ($existing['child_teacher'] ?? $existing['teacher_name'] ?? null),
            'teacher_name_other' => $this->teacher_name_other ?? ($existing['teacher_name_other'] ?? null),
            'baptised_catholic' => $this->baptised_catholic ?? ($existing['baptised_catholic'] ?? null),
            'baptised_parish' => $this->baptised_parish ?? ($existing['baptised_parish'] ?? $existing['child_daptism_place'] ?? null),
            'child_daptism_place' => $this->baptised_parish ?? ($existing['child_daptism_place'] ?? $existing['baptised_parish'] ?? null),
            'baptised_parish_other' => $this->baptised_parish_other ?? ($existing['baptised_parish_other'] ?? null),
            'church_baptised_address' => $this->church_baptised_address ?? ($existing['church_baptised_address'] ?? null),
            'baptism_church_email' => $this->baptism_church_email ?? ($existing['baptism_church_email'] ?? null),
            'baptism_date' => $baptismDateFormatted ?? ($existing['baptism_date'] ?? $existing['child_baptism_date'] ?? null),
            'child_baptism_date' => $baptismDateFormatted ?? ($existing['child_baptism_date'] ?? null),
            'godfather_name' => $this->godfather_name ?? ($existing['godfather_fullname'] ?? $existing['godfather_name'] ?? null),
            'godfather_dob' => $godfatherDobFormatted ?? ($existing['godfather_dob'] ?? null),
            'godmother_name' => $this->godmother_name ?? ($existing['godmother_fullname'] ?? $existing['godmother_name'] ?? null),
            'godmother_dob' => $godmotherDobFormatted ?? ($existing['godmother_dob'] ?? null),
            'registration_type' => $this->registration_type ?? ($existing['registration_type'] ?? null),
            'parish' => $this->parish ?? ($existing['parish'] ?? null),
            'church' => $this->church_name ?? ($existing['church'] ?? null),
            'sacrament_type' => $this->sacrament_type ?? ($existing['sacrament_type'] ?? null),
            'registration_form_id' => $this->registration_form_id ?? ($existing['registration_form_id'] ?? null),
            'course_id' => $this->course_id ?? ($existing['course_id'] ?? null),
            'registration_fees' => $this->registration_fees ?? ($existing['registration_fees'] ?? 0.00),
            'invoice_amount' => $this->invoice_amount ?? ($existing['invoice_amount'] ?? 0.00),
            'payment_choice' => $this->payment_choice ?? ($existing['payment_choice'] ?? null),
            'parents_group' => $this->parents_group ?? ($existing['parents_group'] ?? $existing['volunter_help'] ?? null),
            'volunter_help' => $this->parents_group ?? ($existing['volunter_help'] ?? $existing['parents_group'] ?? null),
            'voluntary_contribution' => $this->voluntary_contribution ?? ($existing['voluntary_contribution'] ?? $existing['volunter_contribute'] ?? null),
            'volunter_contribute' => $this->voluntary_contribution ?? ($existing['volunter_contribute'] ?? null),
            'share_contact_consent' => $this->share_contact_consent ?? ($existing['sacrament_conf_disfamily'] ?? null),
            'is_privacy_agreed' => (bool) ($this->is_privacy_agreed ?? ($existing['is_privacypolicy'] ?? false)),
            'commitment_agreed' => (bool) ($this->commitment_agreed ?? ($existing['commitment_agreed'] ?? $existing['is_parental_commit'] ?? false)),
            'signature' => $this->signature ?? ($existing['signature'] ?? null),
        ];

        return array_merge($existing, array_filter($synthetic, fn ($v) => $v !== null));
    }

    protected array $auditExclude = ['signature', 'baptism_certificate'];

    public function transformAudit(array $data): array
    {
        $sanitize = function (mixed $value) use (&$sanitize): mixed {
            if (is_string($value)) {
                if (preg_match('/^data:[^;]+;base64,/i', $value) || strlen($value) > 4096) {
                    return '[omitted]';
                }
                if (str_starts_with(trim($value), '{') || str_starts_with(trim($value), '[')) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return json_encode($sanitize($decoded));
                    }
                }
                return $value;
            }
            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    if (in_array((string) $k, ['signature', 'parent_signature', 'baptism_certificate'], true) && is_string($v) && strlen($v) > 256) {
                        $out[$k] = '[omitted]';
                    } else {
                        $out[$k] = $sanitize($v);
                    }
                }
                return $out;
            }
            return $value;
        };

        foreach (['old_values', 'new_values'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $data[$key] = $sanitize($data[$key]);
            }
        }

        return $data;
    }

    public static function normalizeDateValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return $trimmed;
        }
        if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $trimmed, $m)) {
            try {
                return Carbon::createFromFormat('d-m-Y', "{$m[1]}-{$m[2]}-{$m[3]}")->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
        try {
            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    public function setChildDataAttribute($value): void
    {
        $data = is_array($value) ? $value : (is_string($value) ? json_decode($value, true) : []);
        if (is_array($data)) {
            if (isset($data['candidate_first_name']) || isset($data['child_firstname'])) {
                $this->attributes['candidate_first_name'] = $data['candidate_first_name'] ?? $data['child_firstname'];
            }
            if (isset($data['candidate_last_name']) || isset($data['child_surname']) || isset($data['candidate_surname'])) {
                $this->attributes['candidate_last_name'] = $data['candidate_last_name'] ?? $data['child_surname'] ?? $data['candidate_surname'];
            }
            if (isset($data['date_of_birth']) || isset($data['child_dob'])) {
                $this->attributes['date_of_birth'] = static::normalizeDateValue($data['date_of_birth'] ?? $data['child_dob']);
            }
            if (isset($data['gender'])) {
                $this->attributes['gender'] = $data['gender'];
            }
            if (isset($data['special_needs']) || isset($data['special_circumstances'])) {
                $this->attributes['special_needs'] = $data['special_needs'] ?? $data['special_circumstances'];
            }
            if (isset($data['father_first_name']) || isset($data['father_firstname'])) {
                $this->attributes['father_first_name'] = $data['father_first_name'] ?? $data['father_firstname'];
            }
            if (isset($data['father_last_name']) || isset($data['father_surname'])) {
                $this->attributes['father_last_name'] = $data['father_last_name'] ?? $data['father_surname'];
            }
            if (isset($data['father_religion'])) {
                $this->attributes['father_religion'] = $data['father_religion'];
            }
            if (isset($data['mother_first_name']) || isset($data['mother_firstname'])) {
                $this->attributes['mother_first_name'] = $data['mother_first_name'] ?? $data['mother_firstname'];
            }
            if (isset($data['mother_last_name']) || isset($data['mother_surname'])) {
                $this->attributes['mother_last_name'] = $data['mother_last_name'] ?? $data['mother_surname'];
            }
            if (isset($data['mother_maiden_name'])) {
                $this->attributes['mother_maiden_name'] = $data['mother_maiden_name'];
            }
            if (isset($data['mother_religion'])) {
                $this->attributes['mother_religion'] = $data['mother_religion'];
            }
            if (isset($data['email_address']) || isset($data['parent_email']) || isset($data['email']) || isset($data['email_id'])) {
                $this->attributes['email_address'] = $data['email_address'] ?? $data['parent_email'] ?? $data['email'] ?? $data['email_id'];
            }
            if (isset($data['mobile_number']) || isset($data['parent_mobile']) || isset($data['mobile']) || isset($data['moile_no'])) {
                $this->attributes['mobile_number'] = $data['mobile_number'] ?? $data['parent_mobile'] ?? $data['mobile'] ?? $data['moile_no'];
            }
            if (isset($data['parent_email_type'])) {
                $this->attributes['parent_email_type'] = $data['parent_email_type'];
            }
            if (isset($data['street_address']) || isset($data['child_address1']) || isset($data['address'])) {
                $this->attributes['street_address'] = $data['street_address'] ?? $data['child_address1'] ?? $data['address'];
            }
            if (isset($data['address_line_2']) || isset($data['child_address2'])) {
                $this->attributes['address_line_2'] = $data['address_line_2'] ?? $data['child_address2'];
            }
            if (isset($data['city']) || isset($data['child_town'])) {
                $this->attributes['city'] = $data['city'] ?? $data['child_town'];
            }
            if (isset($data['state_region']) || isset($data['child_state_region'])) {
                $this->attributes['state_region'] = $data['state_region'] ?? $data['child_state_region'];
            }
            if (isset($data['county']) || isset($data['child_county'])) {
                $this->attributes['county'] = $data['county'] ?? $data['child_county'];
            }
            if (isset($data['eircode']) || isset($data['child_eircode'])) {
                $this->attributes['eircode'] = $data['eircode'] ?? $data['child_eircode'];
            }
            if (isset($data['country']) || isset($data['child_country'])) {
                $this->attributes['country'] = $data['country'] ?? $data['child_country'] ?? 'Ireland';
            }
            if (isset($data['school_id']) && is_numeric($data['school_id'])) {
                $this->attributes['school_id'] = (int) $data['school_id'];
            }
            if (isset($data['school_name']) || isset($data['school']) || isset($data['child_school'])) {
                $this->attributes['school_name'] = $data['school_name'] ?? $data['school'] ?? $data['child_school'];
            }
            if (isset($data['teacher_id']) && is_numeric($data['teacher_id'])) {
                $this->attributes['teacher_id'] = (int) $data['teacher_id'];
            } elseif (isset($data['teacher_list_id']) && is_numeric($data['teacher_list_id'])) {
                $this->attributes['teacher_id'] = (int) $data['teacher_list_id'];
            }
            if (isset($data['teacher_name']) || isset($data['child_teacher']) || isset($data['teacher'])) {
                $this->attributes['teacher_name'] = $data['teacher_name'] ?? $data['child_teacher'] ?? $data['teacher'];
            }
            if (isset($data['teacher_name_other'])) {
                $this->attributes['teacher_name_other'] = $data['teacher_name_other'];
            }
            if (isset($data['baptised_catholic']) || isset($data['child_catholic_school'])) {
                $this->attributes['baptised_catholic'] = $data['baptised_catholic'] ?? $data['child_catholic_school'];
            }
            if (isset($data['baptised_parish']) || isset($data['child_daptism_place']) || isset($data['baptism_church'])) {
                $this->attributes['baptised_parish'] = $data['baptised_parish'] ?? $data['child_daptism_place'] ?? $data['baptism_church'];
            }
            if (isset($data['baptised_parish_other']) || isset($data['child_baptised_other'])) {
                $this->attributes['baptised_parish_other'] = $data['baptised_parish_other'] ?? $data['child_baptised_other'];
            }
            if (isset($data['church_baptised_address'])) {
                $this->attributes['church_baptised_address'] = $data['church_baptised_address'];
            }
            if (isset($data['baptism_church_email'])) {
                $this->attributes['baptism_church_email'] = $data['baptism_church_email'];
            }
            if (isset($data['baptism_date']) || isset($data['child_baptism_date'])) {
                $this->attributes['baptism_date'] = static::normalizeDateValue($data['baptism_date'] ?? $data['child_baptism_date']);
            }
            if (isset($data['baptism_certificate_file'])) {
                $this->attributes['baptism_certificate_file'] = $data['baptism_certificate_file'];
            }
            if (isset($data['godfather_fullname']) || isset($data['godfather_name'])) {
                $this->attributes['godfather_name'] = $data['godfather_fullname'] ?? $data['godfather_name'];
            }
            if (isset($data['godfather_dob'])) {
                $this->attributes['godfather_dob'] = static::normalizeDateValue($data['godfather_dob']);
            }
            if (isset($data['godmother_fullname']) || isset($data['godmother_name'])) {
                $this->attributes['godmother_name'] = $data['godmother_fullname'] ?? $data['godmother_name'];
            }
            if (isset($data['godmother_dob'])) {
                $this->attributes['godmother_dob'] = static::normalizeDateValue($data['godmother_dob']);
            }
            if (isset($data['registration_type'])) {
                $this->attributes['registration_type'] = $data['registration_type'];
            }
            if (isset($data['parish'])) {
                $this->attributes['parish'] = $data['parish'];
            }
            if (isset($data['church'])) {
                $this->attributes['church_name'] = $data['church'];
            }
            if (isset($data['registration_form_id'])) {
                $this->attributes['registration_form_id'] = $data['registration_form_id'];
            }
            if (isset($data['course_id'])) {
                $this->attributes['course_id'] = $data['course_id'];
            }
            if (isset($data['registration_fees']) && is_numeric($data['registration_fees'])) {
                $this->attributes['registration_fees'] = (float) $data['registration_fees'];
            }
            if (isset($data['invoice_amount']) && is_numeric($data['invoice_amount'])) {
                $this->attributes['invoice_amount'] = (float) $data['invoice_amount'];
            }
            if (isset($data['payment_choice'])) {
                $this->attributes['payment_choice'] = $data['payment_choice'];
            }
            if (isset($data['parents_group']) || isset($data['volunter_help']) || isset($data['volunteer_help'])) {
                $this->attributes['parents_group'] = $data['parents_group'] ?? $data['volunter_help'] ?? $data['volunteer_help'];
            }
            if (isset($data['voluntary_contribution']) || isset($data['volunter_contribute'])) {
                $this->attributes['voluntary_contribution'] = $data['voluntary_contribution'] ?? $data['volunter_contribute'];
            }
            if (isset($data['sacrament_conf_disfamily'])) {
                $this->attributes['share_contact_consent'] = $data['sacrament_conf_disfamily'];
            }
            if (isset($data['is_privacypolicy'])) {
                $this->attributes['is_privacy_agreed'] = (bool) $data['is_privacypolicy'];
            }
            if (isset($data['is_parental_commit']) || isset($data['commitment_agreed'])) {
                $this->attributes['commitment_agreed'] = ! empty($data['is_parental_commit']) || ! empty($data['commitment_agreed']);
            }
            if (isset($data['signature'])) {
                $this->attributes['signature'] = $data['signature'];
            }
            if (isset($data['sacrament_type'])) {
                $resolvedSacrament = SacramentType::resolveName($data['sacrament_type']) ?? $data['sacrament_type'];
                $this->attributes['sacrament_type'] = $resolvedSacrament;
                $data['sacrament_type'] = $resolvedSacrament;
            }

            $this->attributes['child_data'] = json_encode($data);
        }
    }

    public function getSacramentTypeAttribute($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return SacramentType::resolveName($value, (string) $value);
    }

    public function setSacramentTypeAttribute($value): void
    {
        $this->attributes['sacrament_type'] = ($value !== null && $value !== '')
            ? (SacramentType::resolveName($value) ?? (string) $value)
            : null;
    }

    public function receipts()
    {
        return $this->hasMany(Receipt::class, 'child_id');
    }

    public function refunds()
    {
        return $this->hasMany(ChildRefund::class, 'child_id');
    }

    /**
     * Single source of truth for invoice / paid / waived / balance / status.
     * The payment list SQL, payment flow and reports all follow these rules:
     *   paid:    paid + waived >= invoice
     *   partial: paid > 0 and paid + waived < invoice
     *   not_paid: everything else
     * Balance is signed so overpayments show as credit, not 0.
     */
    public function paymentSummary(): array
    {
        $data = is_array($this->child_data) ? $this->child_data : [];

        $invoice = null;
        if (isset($data['invoice_amount']) && is_numeric($data['invoice_amount']) && (float) $data['invoice_amount'] > 0) {
            $invoice = (float) $data['invoice_amount'];
        } elseif (isset($data['registration_fees']) && is_numeric($data['registration_fees']) && (float) $data['registration_fees'] > 0) {
            $invoice = (float) $data['registration_fees'];
        } else {
            $invoice = SchoolList::resolveFeeFromData($data, $this->churches_id);
        }
        if ($invoice === null || $invoice <= 0) {
            $invoice = self::DEFAULT_INVOICE_AMOUNT;
        }

        $paid = 0.0;
        $waived = 0.0;
        foreach ($this->receipts as $receipt) {
            // Guard against an id-reused child inheriting another record's payments.
            if ($this->created_at && $receipt->created_at && $receipt->created_at->lt($this->created_at)) {
                continue;
            }

            $isWaiver = $receipt->payment_type === 'fee_waiver'
                || strtolower((string) $receipt->payment_method) === 'fee waiver';
            // Main payment excludes the online service charge: count the base amount.
            $mainAmount = (float) ($receipt->base_amount ?: $receipt->amount);
            if ($isWaiver) {
                $waived += $mainAmount;
            } elseif (strtolower((string) $receipt->status) === 'completed') {
                $paid += $mainAmount;
            }
        }

        $refunded = 0.0;
        if ($this->relationLoaded('refunds')) {
            foreach ($this->refunds as $refund) {
                if (strtolower((string) $refund->status) === 'completed') {
                    $refunded += (float) $refund->amount;
                }
            }
        }

        $invoice = round($invoice, 2);
        $paid = round($paid, 2);
        $waived = round($waived, 2);
        $refunded = round($refunded, 2);
        $netPaid = round($paid - $refunded, 2);
        $balance = round($invoice - ($netPaid + $waived), 2);

        if ($refunded > 0 && $netPaid <= 0 && $waived <= 0) {
            $status = 'refunded';
        } elseif ($invoice > 0 && $netPaid + $waived >= $invoice) {
            $status = 'paid';
        } elseif ($netPaid > 0) {
            $status = 'partial';
        } else {
            $status = 'not_paid';
        }

        return [
            'invoice' => $invoice,
            'paid' => $paid,
            'refunded' => $refunded,
            'net_paid' => $netPaid,
            'waived' => $waived,
            'balance' => $balance,
            'due' => max(0, $balance),
            'status' => $status,
        ];
    }

    /**
     * Atomically move this record through the enrolment-form workflow.
     * Row lock + transition validation: concurrent admins race safely,
     * invalid/duplicate transitions return false instead of corrupting state.
     */
    public function transitionEnrolmentStatus(EnrolmentFormStatus $target): bool
    {
        return (bool) DB::transaction(function () use ($target) {
            // Church scope is a data-access concern, not a transition concern:
            // callers have already authorised the record.
            $fresh = static::withoutGlobalScope('church')
                ->whereKey($this->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                return false;
            }

            $current = EnrolmentFormStatus::tryFromValue($fresh->enrolment_form_status);
            if (! $current) {
                // If enrolment_form_status was null, check if this is a Pay Later record
                $data = is_array($fresh->child_data) ? $fresh->child_data : [];
                $choice = strtolower(trim((string) ($data['payment_choice'] ?? $data['volunter_contribute'] ?? $data['voluntary_contribute'] ?? '')));
                $isPayLater = in_array($choice, ['later', 'pay later', 'no'], true)
                    || $fresh->contribution_status === 'scheduled';
                if ($isPayLater) {
                    $current = EnrolmentFormStatus::NotSent;
                }
            }

            if (! $current) {
                return false;
            }

            if ($current === $target) {
                return true;
            }

            if (! $current->canTransitionTo($target)) {
                return false;
            }

            $fresh->enrolment_form_status = $target->value;
            $fresh->save();

            $this->enrolment_form_status = $fresh->enrolment_form_status;

            return true;
        });
    }
}
