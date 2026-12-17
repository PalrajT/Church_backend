<?php

namespace App\Models\Child\Tray;

use App\Enums\ChildStatus;
use App\Helpers\Common;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\Settings\ApplicationStatusMaster;
use App\Models\User\User;
use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Contracts\Auditable;

class SubmittedList extends Child implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $table = 'children';

    protected $appends = [
        'child_name',
        'child_data',
        'comments',
    ];

    protected const CERT_APPROVE_NOTE_KEYS = [
        'comment',
        'comments',
        'note',
        'notes',
        'remarks',
        'accept_reason',
        'approve_reason',
        'baptism_cert_comment',
        'baptism_cert_comments',
        'baptism_cert_notes',
    ];

    protected const CERT_REJECT_NOTE_KEYS = [
        'reject_reason',
        'reason',
        'baptism_cert_rejection_reason',
        'comment',
        'comments',
        'note',
        'notes',
        'remarks',
        'baptism_cert_comment',
        'baptism_cert_comments',
        'baptism_cert_notes',
    ];

    const STATUS_NOT_SENT = 'NOT_SENT';

    const STATUS_SENT = 'SENT';

    const STATUS_RESENT = 'RESENT';

    const STATUS_APPROVED = 'APPROVED';

    const STATUS_COMPLETED = 'COMPLETED';

    const APP_STATUS_WAITING_LIST = 8;

    const APP_STATUS_NOTPAID_WAITING_LIST = 10;

    const VALID_STATUSES = [
        self::STATUS_NOT_SENT,
        self::STATUS_SENT,
        self::STATUS_RESENT,
        self::STATUS_APPROVED,
        self::STATUS_COMPLETED,
    ];

    // ponytail: Allows direct approval from NOT_SENT when certificate review is accepted without requiring prior email send
    const STATUS_TRANSITIONS = [
        self::STATUS_NOT_SENT => [self::STATUS_SENT, self::STATUS_APPROVED],
        self::STATUS_SENT => [self::STATUS_RESENT, self::STATUS_APPROVED],
        self::STATUS_RESENT => [self::STATUS_COMPLETED, self::STATUS_APPROVED],
        self::STATUS_COMPLETED => [self::STATUS_APPROVED, self::STATUS_NOT_SENT, self::STATUS_RESENT, self::STATUS_SENT],
        self::STATUS_APPROVED => [],
    ];

    protected $fillable = [
        'uuid', 
        'churches_id',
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
        'godfather_name',
        'godfather_dob',
        'godmother_name',
        'godmother_dob',
        'registration_type',
        'parish',
        'church_name',
        'sacrament_date',
        'sacrament_location',
        'sacrament_notes',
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
    ];

    protected $casts = [
        'child_data' => 'array',
        'metadata' => 'array',
        'date_of_birth' => 'date',
        'baptism_date' => 'date',
        'sacrament_date' => 'date:Y-m-d',
        'godfather_dob' => 'date',
        'godmother_dob' => 'date',
        'is_archived' => 'boolean',
        'application_status_id' => 'integer',
    ];

public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select(static::$fields)->with([
                'receipts' => function ($q) {
                    $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_gateway', 'payment_method', 'payment_type', 'notes', 'status', 'created_at');
                },
                'notes' => function ($q) {
                    $q->select('id', 'entity_type', 'entity_id', 'title', 'content', 'content_format', 'visibility_level', 'created_user_id', 'created_at')
                        ->with('createdUser:id,display_name,username');
                },
                'verifiedByUser:id,display_name,username',
                'applicationStatus:application_status_id,application_status_name',
            ]);

            if (($request->application_status_id ?? null) && $request->application_status_id !== 'all') {
                $qry->where('children.application_status_id', '=', (int) $request->application_status_id);
            }

            if (($request->status ?? null) && $request->status !== 'all') {
                if (ctype_digit(trim((string) $request->status))) {
                    $qry->where('children.application_status_id', '=', (int) $request->status);
                } else {
                    $masterId = ChildStatus::masterIdFor($request->status);
                    if ($masterId > 1) {
                        $qry->where('children.application_status_id', '=', $masterId);
                    } else {
                        $qry->where('children.status', '=', $request->status);
                    }
                }
            }

            if (($request->baptism_cert_verify_status ?? null) && $request->baptism_cert_verify_status !== 'all') {
                $qry->where('children.baptism_cert_verify_status', '=', $request->baptism_cert_verify_status);
            }

            // Entire (NOT_SENT / application_status_id = 2) = first-time cert records only:
            // the registration form must be complete, and the record must never have been queried.
            if (($request->status ?? null) === static::STATUS_NOT_SENT
                || (int) ($request->application_status_id ?? 0) === 2
                || (ctype_digit(trim((string) ($request->status ?? ''))) && (int) $request->status === 2)) {
                $qry->whereNotNull('children.completed_at')
                    ->where(function ($q) {
                        $q->whereNull('children.baptism_cert_verify_status')
                            ->orWhere('children.baptism_cert_verify_status', '!=', 'rejected');
                    });
            }

            $qry->where('children.is_archived', '=', (bool) ($request->is_archived ?? false));

            if (($request->email_type ?? null) !== null) {
                $qry->where('children.email_type', '=', $request->email_type);
            }

            if (($request->search ?? null)) {
                $search = $request->search;
                $field = is_array($search) ? ($search['field'] ?? null) : null;
                $text = is_array($search) ? ($search['text'] ?? null) : (is_string($search) ? $search : null);

                if ($text) {
                    $escapedText = addcslashes($text, '%_\\');
                    $like = '%'.$escapedText.'%';

                    if ($field === 'father_name' || $field === 'father_surname' || $field === 'parent_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.father_last_name', 'LIKE', $like)
                                ->orWhere('children.father_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'child_name' || $field === 'candidate_first_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.candidate_first_name', 'LIKE', $like)
                                ->orWhere('children.candidate_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_surname') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'mother_name' || $field === 'mother_surname') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.mother_last_name', 'LIKE', $like)
                                ->orWhere('children.mother_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'email') {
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
            $qry = Common::orderIndex($request, $qry, ['id', 'status', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function waitingList(object $request)
    {
        $request->merge(['application_status_id' => self::APP_STATUS_WAITING_LIST]);

        return static::index($request);
    }

    public static function unpaidList(object $request)
    {
        $request->merge(['application_status_id' => self::APP_STATUS_NOTPAID_WAITING_LIST]);

        return static::index($request);
    }

    public static function export(object $request)
    {
        try {
            $qry = static::select(static::$fields)->with([
                'receipts' => function ($q) {
                    $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_gateway', 'payment_method', 'payment_type', 'notes', 'status', 'created_at');
                },
                'verifiedByUser:id,display_name,username',
            ]);

            // Server-side strict enforcement: Export Approved tab records ONLY
            $qry->whereIn('children.status', ['approved', 'APPROVED', static::STATUS_APPROVED]);

            $qry->where('children.is_archived', '=', (bool) ($request->is_archived ?? false));

            if (($request->email_type ?? null) !== null) {
                $qry->where('children.email_type', '=', $request->email_type);
            }

            if (!empty($request->uuids) && is_array($request->uuids)) {
                $qry->whereIn('children.uuid', $request->uuids);
            }

            if (($request->search ?? null)) {
                $search = $request->search;
                $field = is_array($search) ? ($search['field'] ?? null) : null;
                $text = is_array($search) ? ($search['text'] ?? null) : (is_string($search) ? $search : null);

                if ($text) {
                    $escapedText = addcslashes($text, '%_\\');
                    $like = '%'.$escapedText.'%';

                    if ($field === 'father_name' || $field === 'father_surname' || $field === 'parent_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.father_last_name', 'LIKE', $like)
                                ->orWhere('children.father_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.father_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'child_name' || $field === 'candidate_first_name') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.candidate_first_name', 'LIKE', $like)
                                ->orWhere('children.candidate_last_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.child_surname') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'mother_name' || $field === 'mother_surname') {
                        $qry->where(function ($q) use ($like) {
                            $q->where('children.mother_last_name', 'LIKE', $like)
                                ->orWhere('children.mother_first_name', 'LIKE', $like)
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_firstname') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_first_name') LIKE ?", [$like])
                                ->orWhereRaw("json_extract(children.child_data, '$.mother_name') LIKE ?", [$like]);
                        });
                    } elseif ($field === 'email') {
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
            $qry = Common::orderIndex($request, $qry, ['id', 'status', 'created_at']);

            return $qry->cursor();
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function show(object $request)
    {
        return static::first($request);
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            if (($request->uuid ?? null) || ($request->id ?? null)) {
                $qry = static::select(static::$fields)
                    ->with([
                        'notes' => function ($q) {
                            $q->select('id', 'entity_type', 'entity_id', 'title', 'content', 'content_format', 'visibility_level', 'created_user_id', 'created_at')
                                ->with('createdUser:id,display_name,username');
                        },
                        'verifiedByUser:id,display_name,username',
                        'applicationStatus:application_status_id,application_status_name',
                    ]);

                if ($request->uuid ?? null) {
                    $qry->where('children.uuid', '=', $request->uuid);
                } elseif ($request->id ?? null) {
                    $qry->where('children.id', '=', $request->id);
                }

                $response = $qry->first();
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
        try {
            if ($request->id ?? null) {
                $model = static::find($request->id);
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
            } else {
                $model = new static;
                $model->created_user_id = $request->user?->id ?? null;
                $model->uuid = \Str::uuid()->toString();
            }

            $model->email_type = $request->email_type ?? null;
            $model->metadata = $request->metadata ?? null;
            $model->status = $request->status ?? static::STATUS_NOT_SENT;

            $model->save();
            $response = static::first((object) ['id' => $model->id]);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function bulkArchive(object $request)
    {
        $response = null;
        try {
            $ids = array_values(array_filter((array) ($request->ids ?? [])));
            DB::transaction(function () use ($ids, $request) {
                $now = now()->format('Y-m-d H:i:s');
                $userId = $request->user?->id ?? null;
                foreach (array_chunk($ids, 1000) as $chunk) {
                    $numericChunk = array_values(array_filter(array_map(
                        static fn ($v) => is_numeric($v) ? (int) $v : null,
                        $chunk
                    )));
                    static::where(function ($q) use ($chunk, $numericChunk) {
                        $q->whereIn('uuid', array_map('strval', $chunk));
                        if (! empty($numericChunk)) {
                            $q->orWhereIn('id', $numericChunk);
                        }
                    })->update([
                        'is_archived' => true,
                        'updated_at' => $now,
                        'updated_user_id' => $userId,
                    ]);
                }
            });
            $response = true;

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
            $model = ($request->uuid ?? null)
                ? static::where('uuid', $request->uuid)->first()
                : (($request->id ?? null) ? static::find($request->id) : null);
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

    public static function certificateReview(object $request)
    {
        $response = null;
        try {
            $model = ($request->uuid ?? null)
                ? static::where('uuid', $request->uuid)->first()
                : (($request->id ?? null) ? static::find($request->id) : null);

            if ($model) {
                $model->loadMissing([
                    'verifiedByUser:id,display_name,username',
                    'applicationStatus:application_status_id,application_status_name',
                    'notes' => function ($q) {
                        $q->select('id', 'entity_type', 'entity_id', 'title', 'content', 'content_format', 'visibility_level', 'created_user_id', 'created_at')
                            ->with('createdUser:id,display_name,username');
                    },
                ]);

                $notes = $model->notes ?? collect();
                [$childData, $certificateUrl] = static::hydrateCertificateForReview($model);

                $response = [
                    'id' => $model->id,
                    'uuid' => $model->uuid,
                    'status' => $model->status,
                    'application_status_id' => $model->application_status_id,
                    'application_status_name' => $model->applicationStatus?->application_status_name,
                    'baptism_cert_verify_status' => $model->baptism_cert_verify_status,
                    'baptism_cert_verified_at' => $model->baptism_cert_verified_at,
                    'baptism_cert_verified_by' => $model->baptism_cert_verified_by,
                    'certificate_url' => $certificateUrl,
                    'child_data' => $childData,
                    'notes' => $notes,
                    'comments' => static::buildCertificateComments($model, $notes),
                ];
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function updateCertificate(object $request)
    {
        $response = null;
        try {
            $lookupKey = $request->uuid ?? $request->id ?? null;
            $model = $lookupKey
                ? static::where('uuid', $lookupKey)->orWhere('id', $lookupKey)->first()
                : null;

            if ($model) {
                $certInput = null;
                if (method_exists($request, 'hasFile')) {
                    if ($request->hasFile('baptism_certificate')) {
                        $certInput = $request->file('baptism_certificate');
                    } elseif ($request->hasFile('file')) {
                        $certInput = $request->file('file');
                    } elseif ($request->hasFile('child_baptism_cert')) {
                        $certInput = $request->file('child_baptism_cert');
                    }
                }
                if (! $certInput && ! empty($request->baptism_certificate)) {
                    $certInput = $request->baptism_certificate;
                }

                $isBaptismRequest = in_array((string) $model->sacrament_type, ['3', 'baptism', 'Baptism', 'Baptism Request'], true);
                if ($certInput && static::hasUploadableContent($certInput)) {
                    if ($isBaptismRequest) {
                        $module = $request->module ?? 'child_baptism_cert';
                        static::uploadBaptismCertFiles($model, $module, $certInput);
                    } else {
                        static::uploadChildBaptismRefFiles($model, $certInput);
                    }
                } elseif (is_array($request->baptism_certificate ?? null)) {
                    $childData = $model->child_data ?? [];
                    $childData['baptism_certificate'] = [
                        'name' => $request->baptism_certificate['name'] ?? null,
                        'size' => $request->baptism_certificate['size'] ?? null,
                        'type' => $request->baptism_certificate['type'] ?? null,
                        'base64' => $request->baptism_certificate['base64'] ?? null,
                    ];
                    $childData['baptism_certificate_file'] = $request->baptism_certificate['name'] ?? null;
                    $model->child_data = $childData;
                    $model->updated_at = now()->format('Y-m-d H:i:s');
                    $model->save();
                }

                if (empty($request->uuid)) {
                    $request->uuid = $model->uuid;
                }
                $noteText = static::extractFirstNonEmptyText($request, static::CERT_APPROVE_NOTE_KEYS);
                if ($noteText !== '') {
                    static::appendCertificateHistory($model, 'Note', $noteText, static::resolveRequestUser($request));
                }
                static::storeCertificateNote(
                    $model,
                    $request,
                    'Baptism Certificate Note',
                    static::CERT_APPROVE_NOTE_KEYS
                );
                $response = static::certificateReview($request);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function downloadCertificate(object $request)
    {
        try {
            $lookupKey = $request->uuid ?? $request->id ?? null;
            $model = $lookupKey
                ? static::where('uuid', $lookupKey)->orWhere('id', $lookupKey)->first()
                : null;

            if (! $model) {
                return null;
            }

            $childData = is_array($model->child_data) ? $model->child_data : [];
            $paths = is_array($childData['baptism_cert_paths'] ?? null) ? $childData['baptism_cert_paths'] : [];
            $module = $request->module ?? null;

            $diskPath = null;
            if ($module && ! empty($paths[$module][0])) {
                $diskPath = $paths[$module][0];
            } else {
                foreach (['child_baptism', 'child_baptism_cert', 'my_baptism_cert'] as $key) {
                    if (! empty($paths[$key][0])) {
                        $diskPath = $paths[$key][0];
                        break;
                    }
                }
                if (! $diskPath && ! empty($childData['baptism_certificate']['path'])) {
                    $diskPath = $childData['baptism_certificate']['path'];
                }
            }

            if ($diskPath && Storage::disk('public')->exists($diskPath)) {
                $downloadName = $childData['baptism_certificate']['name']
                    ?? $model->baptism_certificate_file
                    ?? basename($diskPath);

                return Storage::disk('public')->download($diskPath, $downloadName);
            }

            if (! empty($childData['baptism_certificate']['base64'])) {
                $rawBase64 = (string) $childData['baptism_certificate']['base64'];
                if (preg_match('/^data:([^;]+);base64,(.*)$/s', $rawBase64, $matches)) {
                    $rawBase64 = $matches[2];
                }
                $decoded = base64_decode($rawBase64, true);
                if ($decoded !== false) {
                    $name = $childData['baptism_certificate']['name'] ?? 'baptism_certificate';
                    $mime = $childData['baptism_certificate']['type'] ?? 'application/octet-stream';

                    return response($decoded, 200, [
                        'Content-Type' => $mime,
                        'Content-Disposition' => 'attachment; filename="'.$name.'"',
                    ]);
                }
            }

            return null;
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function formData(object $request)
    {
        $id = is_object($request)
            ? ($request->id ?? ($request->uuid ?? (method_exists($request, 'input') ? ($request->input('id') ?? $request->input('uuid')) : null)))
            : ($request['id'] ?? ($request['uuid'] ?? null));

        $record = $id ? static::first($request) : null;

        return [
            'data' => $record,
            'statuses' => static::VALID_STATUSES,
            'application_statuses' => ApplicationStatusMaster::dropdown(),
            'email_types' => ['confirmation', 'communion', 'general'],
        ];
    }

    public static function auditLog(object $request)
    {
        return static::auditIndex($request);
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

    public static function updateSacrament(object $request)
    {
        $response = null;
        try {
            $child = ! empty($request->id)
                ? Child::find($request->id)
                : Child::where('uuid', $request->uuid)->first();
            if (! $child) {
                return $response;
            }

            if ($request->has('sacrament_date')) {
                $child->sacrament_date = $request->sacrament_date ?: null;
            }
            if ($request->has('sacrament_location')) {
                $child->sacrament_location = $request->sacrament_location ?: null;
            }
            if ($request->has('sacrament_notes')) {
                $child->sacrament_notes = $request->sacrament_notes ?: null;
            }
            $child->updated_user_id = $request->user?->id ?? null;
            $child->save();

            $response = $child;

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function action(object $request)
    {
        return static::performAction($request);
    }

    public static function performAction(object $request)
    {
        $model = static::where('uuid', $request->uuid)->first();
        if (! $model) {
            throw new \DomainException('Registration not found.');
        }

        return match ($request->action) {
            'approve' => static::handleApprove($model, $request),
            'reject' => static::handleReject($model, $request),
            'complete' => static::handleComplete($model, $request),
            'archive' => static::handleArchiveAction($model, $request),
            'send-email' => static::handleSendEmailAction($model, $request),
            'update-status' => static::handleUpdateStatusAction($model, $request),
            'move-to-waiting-list' => static::handleQueueMove($model, $request, self::APP_STATUS_WAITING_LIST),
            'move-to-unpaid-list' => static::handleQueueMove($model, $request, self::APP_STATUS_NOTPAID_WAITING_LIST),
            'promote-from-waiting-list' => static::handleQueueMove(
                $model,
                $request,
                ($request->approve ?? false) ? ChildStatus::Approved->masterId() : ChildStatus::NotSent->masterId()
            ),
            default => throw new \DomainException("Unknown action: {$request->action}"),
        };
    }

    protected static function handleApprove(SubmittedList $model, $request)
    {
        if (! static::isValidStatusTransition($model->status, static::STATUS_APPROVED)) {
            throw new \DomainException("Cannot approve from status: {$model->status}");
        }

        $user = static::resolveRequestUser($request);
        $userId = $user?->id ?? auth()->id() ?? 0;

        $model->application_status_id = ChildStatus::Approved->masterId();
        $model->status = static::STATUS_APPROVED;
        $model->approved_at = now()->format('Y-m-d H:i:s');
        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $userId ?: null;
        $model->save();

        $child = Child::find($model->id);
        if ($child) {
            $child->baptism_cert_verify_status = 'accepted';
            $child->baptism_cert_verified_at = now();
            $child->baptism_cert_verified_by = $userId;
            $child->save();
            $model->refresh();
        }

        $noteText = static::extractFirstNonEmptyText($request, static::CERT_APPROVE_NOTE_KEYS);
        static::appendCertificateHistory($model, 'Accept', $noteText, $user);

        static::storeCertificateNote(
            $model,
            $request,
            'Baptism Certificate Approved',
            static::CERT_APPROVE_NOTE_KEYS
        );

        return static::first((object) ['uuid' => $model->uuid]);
    }

    protected static function handleReject(SubmittedList $model, $request)
    {
        $childData = is_array($model->child_data) ? $model->child_data : [];
        $sacramentType = strtolower($childData['sacrament_type'] ?? $model->email_type ?? '');
        $currentTab = $request->current_tab ?? 'sent';
        $user = static::resolveRequestUser($request);
        $userId = $user?->id ?? auth()->id() ?? 0;

        $isCertSacrament = str_contains($sacramentType, 'baptism')
            || str_contains($sacramentType, 'communion')
            || str_contains($sacramentType, 'confirmation');

        if ($isCertSacrament) {
            $child = Child::find($model->id);
            if ($child) {
                Child::rejectCertificate(
                    $child,
                    $userId,
                    $request->reject_reason ?? null,
                    $currentTab
                );
            }
            $model->refresh();
        } else {
            $model->status = static::STATUS_NOT_SENT;
            $model->updated_at = now()->format('Y-m-d H:i:s');
            $model->updated_user_id = $userId ?: null;
            $model->save();
        }

        $noteText = static::extractFirstNonEmptyText($request, static::CERT_REJECT_NOTE_KEYS);
        static::appendCertificateHistory($model, 'Reject', $noteText, $user);

        static::storeCertificateNote(
            $model,
            $request,
            'Baptism Certificate Rejected',
            static::CERT_REJECT_NOTE_KEYS
        );

        return static::first((object) ['uuid' => $model->uuid]);
    }

    protected static function handleComplete(SubmittedList $model, $request)
    {
        if (! static::isValidStatusTransition($model->status, static::STATUS_COMPLETED)) {
            throw new \DomainException("Cannot complete from status: {$model->status}");
        }

        $model->application_status_id = ChildStatus::Completed->masterId();
        $model->status = static::STATUS_COMPLETED;
        $model->completed_at = now()->format('Y-m-d H:i:s');
        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $request->user?->id ?? null;
        $model->save();

        return static::first((object) ['uuid' => $model->uuid]);
    }

    protected static function handleArchiveAction(SubmittedList $model, $request)
    {
        $model->is_archived = ! $model->is_archived;
        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $request->user?->id ?? null;
        $model->save();

        return static::first((object) ['uuid' => $model->uuid]);
    }

    protected static function handleSendEmailAction(SubmittedList $model, $request)
    {
        $allowedStatuses = [
            static::STATUS_NOT_SENT,
            static::STATUS_SENT,
            static::STATUS_RESENT,
            static::STATUS_APPROVED,
            static::STATUS_COMPLETED,
        ];

        if (! in_array($model->status, $allowedStatuses)) {
            throw new \DomainException("Cannot send email from status: {$model->status}");
        }

        $childData = is_array($model->child_data) ? $model->child_data : [];
        $parentEmail = $childData['email_address'] ?? $childData['parent_email'] ?? $childData['email'] ?? null;

        if (! $parentEmail) {
            throw new \DomainException('No parent email found for this registration.');
        }

        $refNo = $request->ref_no ?? null;

        $templateData = [
            'child_id' => $model->id,
        ];

        foreach ($childData as $key => $value) {
            if (! is_array($value) && ! is_object($value)) {
                $templateData[strtoupper($key)] = $value;
            }
        }

        if ($request->extra && is_array($request->extra)) {
            $templateData = array_merge($templateData, $request->extra);
        }

        $tempAttachmentPath = null;
        if (! empty($request->attachment_base64) && ! empty($request->attachment_name)) {
            $rawB64 = (string) $request->attachment_base64;
            if (str_contains($rawB64, ',')) {
                $rawB64 = substr($rawB64, strpos($rawB64, ',') + 1);
            }
            $decoded = base64_decode($rawB64, true);
            if ($decoded !== false) {
                $tempDir = storage_path('app/temp');
                if (! is_dir($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }
                $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) $request->attachment_name)) ?: 'attachment';
                $tempAttachmentPath = $tempDir.'/'.uniqid('email_att_', true).'_'.$safeName;
                file_put_contents($tempAttachmentPath, $decoded);
            }
        }

        if ($refNo && empty($request->content)) {
            \App\Helpers\EmailHelper::sendTemplateEmail($parentEmail, $refNo, $templateData);
        } else {
            $subject = $request->subject ?: "Registration Update - {$model->email_type}";
            $content = $request->content ?: "Your registration for {$model->email_type} has been received.";
            $renderedContent = \App\Helpers\EmailHelper::renderTemplate($content, $templateData, $model->churches_id);

            $mailOptions = [
                'email' => $parentEmail,
                'subject' => $subject,
                'content' => $renderedContent,
                'child_id' => $model->id,
            ];
            if ($tempAttachmentPath && file_exists($tempAttachmentPath)) {
                $mailOptions['attachments'] = [$tempAttachmentPath];
                $mailOptions['cleanup_attachments'] = true;
            }

            \App\Helpers\EmailHelper::sendCustom($mailOptions);
        }

        if ($model->status === static::STATUS_NOT_SENT || (int) $model->application_status_id === ChildStatus::NotSent->masterId()) {
            $model->application_status_id = ChildStatus::Sent->masterId();
            $model->status = static::STATUS_SENT;
        } elseif ($model->status === static::STATUS_SENT || (int) $model->application_status_id === ChildStatus::Sent->masterId()) {
            $model->application_status_id = ChildStatus::Resent->masterId();
            $model->status = static::STATUS_RESENT;
        }

        $model->sent_at = now()->format('Y-m-d H:i:s');
        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $request->user?->id ?? null;
        $model->save();

        return static::first((object) ['uuid' => $model->uuid]);
    }

    protected static function handleUpdateStatusAction(SubmittedList $model, $request)
    {
        $newStatus = $request->status;
        if (! empty($newStatus) && ctype_digit(trim((string) $newStatus))) {
            $newStatus = ChildStatus::fromMasterId((int) $newStatus)?->value;
        } elseif (empty($newStatus) && ! empty($request->application_status_id)) {
            $newStatus = ChildStatus::fromMasterId((int) $request->application_status_id)?->value;
        }
        if (! $newStatus || ! static::isValidStatusTransition($model->status, $newStatus)) {
            throw new \DomainException("Invalid status transition from {$model->status} to ".($newStatus ?? 'null'));
        }

        $model->application_status_id = ChildStatus::masterIdFor($newStatus);
        $model->status = $newStatus;

        if ($newStatus === static::STATUS_SENT) {
            $model->sent_at = now()->format('Y-m-d H:i:s');
        } elseif ($newStatus === static::STATUS_APPROVED) {
            $model->approved_at = now()->format('Y-m-d H:i:s');
        } elseif ($newStatus === static::STATUS_COMPLETED) {
            $model->completed_at = now()->format('Y-m-d H:i:s');
        }

        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $request->user?->id ?? null;
        $model->save();

        $noteTitle = $newStatus === static::STATUS_APPROVED
            ? 'Baptism Certificate Approved'
            : 'Status Updated';
        $noteText = static::extractFirstNonEmptyText($request, static::CERT_REJECT_NOTE_KEYS);
        if ($noteText !== '' || $newStatus === static::STATUS_APPROVED) {
            static::appendCertificateHistory(
                $model,
                $newStatus === static::STATUS_APPROVED ? 'Accept' : 'Status Update',
                $noteText,
                static::resolveRequestUser($request)
            );
        }
        static::storeCertificateNote(
            $model,
            $request,
            $noteTitle,
            static::CERT_REJECT_NOTE_KEYS
        );

        return static::first((object) ['uuid' => $model->uuid]);
    }

    /**
     * Resolve the authenticated user from a Request or plain object.
     */
    protected static function resolveRequestUser(object $request): mixed
    {
        return (method_exists($request, 'user') ? $request->user() : ($request->user ?? null))
            ?? auth()->user();
    }

    /**
     * Append an entry to child_data['baptism_cert_history'] so certificate review
     * shows the full Accept / Reject / Note history across all tabs.
     */
    protected static function appendCertificateHistory(
        SubmittedList $model,
        string $action,
        string $comment = '',
        mixed $user = null
    ): void {
        $childData = is_array($model->child_data) ? $model->child_data : [];
        $history = is_array($childData['baptism_cert_history'] ?? null)
            ? $childData['baptism_cert_history']
            : [];

        $userName = is_object($user)
            ? ($user->display_name ?: ($user->username ?: 'Admin'))
            : 'Admin';

        $history[] = [
            'date_time' => now()->toIso8601String(),
            'user_id' => is_object($user) ? ($user->id ?? null) : null,
            'user' => $userName,
            'action' => $action,
            'comment' => $comment,
        ];

        $childData['baptism_cert_history'] = $history;
        $model->child_data = $childData;
        $model->save();
    }

    /**
     * Build the chronological (newest-first) certificate comments/notes history
     * combining baptism_cert_history, legacy rejection/verification metadata, and child notes.
     */
    protected static function buildCertificateComments(SubmittedList $model, iterable $notes): array
    {
        $childData = is_array($model->child_data) ? $model->child_data : [];
        $entries = [];

        if (is_array($childData['baptism_cert_history'] ?? null)) {
            foreach ($childData['baptism_cert_history'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $entries[] = [
                    'date_time' => $item['date_time'] ?? null,
                    'user_id' => $item['user_id'] ?? null,
                    'user' => $item['user'] ?? 'Admin',
                    'action' => $item['action'] ?? 'Note',
                    'comment' => (string) ($item['comment'] ?? ''),
                ];
            }
        }

        if (empty($entries)) {
            if (! empty($childData['baptism_cert_rejected_at'])) {
                $entries[] = [
                    'date_time' => $childData['baptism_cert_rejected_at'],
                    'user_id' => $childData['baptism_cert_rejected_by'] ?? null,
                    'user' => $childData['baptism_cert_rejected_by_name'] ?? 'Admin',
                    'action' => 'Reject',
                    'comment' => (string) ($childData['baptism_cert_rejection_reason'] ?? ''),
                ];
            }

            if ($model->baptism_cert_verify_status === 'accepted' && ! empty($model->baptism_cert_verified_at)) {
                $verifier = $model->verifiedByUser;
                $entries[] = [
                    'date_time' => $model->baptism_cert_verified_at instanceof \DateTimeInterface
                        ? $model->baptism_cert_verified_at->format(\DateTimeInterface::ATOM)
                        : (string) $model->baptism_cert_verified_at,
                    'user_id' => $model->baptism_cert_verified_by,
                    'user' => $verifier?->display_name ?: ($verifier?->username ?: 'Admin'),
                    'action' => 'Accept',
                    'comment' => '',
                ];
            }
        }

        // Index existing comments by normalized (action, comment) so child notes that weren't
        // already recorded in baptism_cert_history (e.g. created via /child/note/store) are included too.
        $seen = [];
        foreach ($entries as $entry) {
            $seen[strtolower($entry['action']).'|'.trim($entry['comment'])] = true;
        }

        foreach ($notes as $note) {
            $content = trim((string) ($note->content ?? ''));
            if ($content === '') {
                continue;
            }
            $title = strtolower((string) ($note->title ?? ''));
            $action = match (true) {
                str_contains($title, 'approved') => 'Accept',
                str_contains($title, 'rejected') => 'Reject',
                default => 'Note',
            };
            $dedupKey = strtolower($action).'|'.$content;
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;

            $createdAt = $note->created_at ?? null;
            $entries[] = [
                'date_time' => $createdAt instanceof \DateTimeInterface
                    ? $createdAt->format(\DateTimeInterface::ATOM)
                    : ($createdAt ? (string) $createdAt : null),
                'user_id' => $note->created_user_id ?? null,
                'user' => $note->createdUser?->display_name ?: ($note->createdUser?->username ?: 'Admin'),
                'action' => $action,
                'comment' => $content,
            ];
        }

        usort($entries, function (array $a, array $b): int {
            return strcmp((string) ($b['date_time'] ?? ''), (string) ($a['date_time'] ?? ''));
        });

        return array_values($entries);
    }

    /**
     * Hydrate stored certificate file metadata (url and base64 data URI) for certificate review.
     *
     * @return array{0: array, 1: ?string}
     */
    protected static function hydrateCertificateForReview(SubmittedList $model): array
    {
        $childData = is_array($model->child_data) ? $model->child_data : [];
        $paths = is_array($childData['baptism_cert_paths'] ?? null) ? $childData['baptism_cert_paths'] : [];
        $disk = Storage::disk('public');
        $certificateUrl = null;

        $diskPath = null;
        foreach (['child_baptism', 'child_baptism_cert', 'my_baptism_cert'] as $key) {
            if (! empty($paths[$key][0])) {
                $diskPath = $paths[$key][0];
                break;
            }
        }
        if (! $diskPath && ! empty($childData['baptism_certificate']['path'])) {
            $diskPath = $childData['baptism_certificate']['path'];
        }

        if ($diskPath && $disk->exists($diskPath)) {
            $certificateUrl = $disk->url($diskPath);
            $cert = is_array($childData['baptism_certificate'] ?? null)
                ? $childData['baptism_certificate']
                : [];

            $mime = $cert['type'] ?? $disk->mimeType($diskPath) ?: 'application/octet-stream';
            $cert['name'] = $cert['name'] ?? ($model->baptism_certificate_file ?: basename($diskPath));
            $cert['path'] = $cert['path'] ?? $diskPath;
            $cert['type'] = $mime;
            $cert['url'] = $certificateUrl;

            if (empty($cert['base64'])) {
                $bytes = $disk->get($diskPath);
                if ($bytes !== null && $bytes !== '') {
                    $cert['base64'] = "data:{$mime};base64,".base64_encode($bytes);
                }
            }

            $childData['baptism_certificate'] = $cert;
        }

        return [$childData, $certificateUrl];
    }

    /**
     * Extract the first non-empty scalar text from the request for the given keys.
     */
    protected static function extractFirstNonEmptyText(object $request, array $keys): string
    {
        foreach ($keys as $key) {
            $value = method_exists($request, 'input')
                ? $request->input($key)
                : ($request->{$key} ?? null);

            if (is_string($value) || is_numeric($value)) {
                $trimmed = trim((string) $value);
                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        }

        return '';
    }

    /**
     * Persist a child note when a certificate check or status action includes note text.
     */
    protected static function storeCertificateNote(
        SubmittedList $model,
        object $request,
        string $title,
        array $keys
    ): void {
        $noteText = static::extractFirstNonEmptyText($request, $keys);
        if ($noteText === '') {
            return;
        }

        \App\Models\Child\Note::store((object) [
            'entity_type' => 'child',
            'entity_id' => $model->id,
            'title' => $title,
            'content' => $noteText,
            'user' => method_exists($request, 'user') ? $request->user() : ($request->user ?? auth()->user()),
        ]);
    }

    protected static function handleQueueMove(SubmittedList $model, $request, int $targetApplicationStatusId)
    {
        $model->application_status_id = $targetApplicationStatusId;
        if ($targetApplicationStatusId === ChildStatus::Approved->masterId()) {
            $model->application_status_id = ChildStatus::Approved->masterId();
        $model->status = static::STATUS_APPROVED;
            $model->approved_at = now()->format('Y-m-d H:i:s');
        } elseif ($targetApplicationStatusId === ChildStatus::NotSent->masterId() && $model->status === static::STATUS_APPROVED) {
            $model->status = static::STATUS_NOT_SENT;
        }
        $model->updated_at = now()->format('Y-m-d H:i:s');
        $model->updated_user_id = $request->user?->id ?? $request->user()?->id ?? null;
        $model->save();

        return static::first((object) ['uuid' => $model->uuid]);
    }

    public static $fields = [
        'children.id',
        'children.uuid',
        'children.churches_id',
        'children.candidate_first_name',
        'children.candidate_last_name',
        'children.date_of_birth',
        'children.gender',
        'children.special_needs',
        'children.father_first_name',
        'children.father_last_name',
        'children.father_religion',
        'children.mother_first_name',
        'children.mother_last_name',
        'children.mother_maiden_name',
        'children.mother_religion',
        'children.email_address',
        'children.mobile_number',
        'children.parent_email_type',
        'children.street_address',
        'children.address_line_2',
        'children.city',
        'children.state_region',
        'children.county',
        'children.eircode',
        'children.country',
        'children.school_id',
        'children.school_name',
        'children.teacher_id',
        'children.teacher_name',
        'children.teacher_name_other',
        'children.baptised_catholic',
        'children.baptised_parish',
        'children.baptised_parish_other',
        'children.church_baptised_address',
        'children.baptism_church_email',
        'children.baptism_date',
        'children.baptism_certificate_file',
        'children.godfather_name',
        'children.godfather_dob',
        'children.godmother_name',
        'children.godmother_dob',
        'children.registration_type',
        'children.parish',
        'children.church_name',
        'children.sacrament_type',
        'children.sacrament_date',
        'children.sacrament_location',
        'children.sacrament_notes',
        'children.registration_form_id',
        'children.course_id',
        'children.registration_fees',
        'children.invoice_amount',
        'children.payment_choice',
        'children.parents_group',
        'children.voluntary_contribution',
        'children.share_contact_consent',
        'children.is_privacy_agreed',
        'children.commitment_agreed',
        'children.signature',
        'children.child_data',
        'children.status',
        'children.application_status_id',
        'children.email_type',
        'children.metadata',
        'children.sent_at',
        'children.approved_at',
        'children.completed_at',
        'children.baptism_cert_verify_status',
        'children.baptism_cert_verified_at',
        'children.baptism_cert_verified_by',
        'children.is_archived',
        'children.created_at',
        'children.updated_at',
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
        'email_type' => 'children.email_type',
        'status' => 'children.status',
        'application_status_id' => 'children.application_status_id',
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

    public static function isValidStatusTransition(string $from, string $to): bool
    {
        return in_array($to, self::STATUS_TRANSITIONS[$from] ?? []);
    }

    public function receipts()
    {
        return $this->hasMany(Receipt::class, 'child_id');
    }

    public function notes()
    {
        return $this->hasMany(\App\Models\Child\Note::class, 'entity_id')
            ->where('entity_type', 'child')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function getCommentsAttribute(): array
    {
        $notes = $this->relationLoaded('notes')
            ? $this->notes
            : ($this->id ? $this->notes()->with('createdUser:id,display_name,username')->get() : collect());

        return static::buildCertificateComments($this, $notes);
    }

    public function verifiedByUser()
    {
        return $this->belongsTo(User::class, 'baptism_cert_verified_by');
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
