<?php

namespace App\Models\Child;

use App\Helpers\Common;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Payment\PaymentIntent;
use App\Models\User\User;
use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class Receipt extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    protected $fillable = [
        'uuid', 'child_id', 'email', 'amount', 'base_amount', 'service_charge', 'payment_type', 'status', 'notes',
        'contribution_token', 'payment_gateway', 'gateway_reference', 'payment_method',
        'is_voluntary', 'paid_at', 'payment_intent_id',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static function index(object $request)
    {
        return static::childIndex($request);
    }

    public static function childIndex(object $request)
    {
        $response = null;
        try {
            $qry = static::select(static::fields());

            if ($request->child_id ?? null) {
                $qry->where('receipts.child_id', '=', $request->child_id);
            }

            $qry = Common::searchIndex($qry, $request, static::searchFields());
            if (! ($request->order_by ?? null)) {
                $qry->orderBy('receipts.created_at', 'desc');
            } else {
                $qry = Common::orderIndex($request, $qry, ['id', 'uuid', 'child_id', 'email', 'amount', 'status', 'created_at']);
            }
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            if ($request->uuid ?? null) {
                $response = static::select(static::fields())
                    ->where('receipts.uuid', '=', $request->uuid)
                    ->first();
            }

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function store(object $request)
    {
        $response = null;
        try {
            if ($request->id ?? null) {
                throw new \DomainException('Receipts are immutable and cannot be edited in place. Please void and reissue.');
            }

            $user = method_exists($request, 'user') ? $request->user() : ($request->user ?? null);
            $childId = (int) ($request->child_id ?? 0);

            $model = DB::transaction(function () use ($request, $user, $childId) {
                $child = Child::whereKey($childId)->lockForUpdate()->firstOrFail();

                $model = new static;
                $model->created_user_id = $user?->id;
                $model->churches_id = $child->churches_id;
                $model->child_id = $child->id;
                $model->email = $request->email ?? 'internal';
                $model->amount = (float) $request->amount;
                $model->base_amount = (float) $request->amount;
                $model->payment_type = $request->payment_type ?? 'internal';
                $model->payment_method = $request->payment_type === 'fee_waiver' ? 'fee waiver' : 'manual';
                $model->payment_gateway = $request->payment_gateway ?? ($request->payment_type === 'fee_waiver' ? 'Waiver' : 'manual');
                $model->status = $request->status ?? 'completed';
                $model->notes = $request->notes ?? ($request->comments ?? null);

                $model->save();

                // ponytail: sync waived_amount directly to child_data for fast reporting & status determination
                if ($model->payment_type === 'fee_waiver') {
                    $childData = is_array($child->child_data) ? $child->child_data : [];
                    $currentWaived = (float) ($childData['waived_amount'] ?? $childData['fee_waiver'] ?? 0);
                    $childData['waived_amount'] = round($currentWaived + (float) $model->amount, 2);
                    $child->child_data = $childData;
                    $child->save();
                }

                return $model;
            });

            $response = static::first($model);

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function deleteRecord(object $request)
    {
        $response = null;
        try {
            $model = static::where('uuid', $request->uuid ?? null)->first();
            if ($model) {
                $model->deleted_user_id = $request->user?->id ?? null;
                $model->save();
                $response = $model->delete();
            }

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function formData(object $request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;

        return [
            'data' => $record,
            'statuses' => ['active', 'inactive'],
        ];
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
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function fields(): array
    {
        return [
            'receipts.id',
            'receipts.uuid',
            'receipts.child_id',
            'receipts.email',
            'receipts.amount',
            'receipts.base_amount',
            'receipts.service_charge',
            'receipts.payment_intent_id',
            'receipts.payment_type',
            'receipts.payment_method',
            'receipts.payment_gateway',
            'receipts.status',
            'receipts.notes',
            'receipts.created_at',
        ];
    }

    public static function searchFields(): array
    {
        return [
            'email' => 'receipts.email',
        ];
    }

    public static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
        });
    }

    public function paymentIntent()
    {
        return $this->belongsTo(PaymentIntent::class, 'payment_intent_id');
    }

    public function child()
    {
        return $this->belongsTo(Child::class, 'child_id');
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