<?php

namespace App\Models\Child;

use App\Helpers\Common;
use App\Traits\BelongsToChurch;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class ChildRefund extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    public const APP_STATUS_REFUNDED = 9;

    protected $fillable = [
        'uuid',
        'churches_id',
        'child_id',
        'receipt_id',
        'amount',
        'refund_method',
        'gateway_refund_id',
        'reason',
        'status',
        'refunded_at',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    protected $casts = [
        'amount' => 'float',
        'refunded_at' => 'datetime',
    ];

    public function child()
    {
        return $this->belongsTo(Child::class, 'child_id');
    }

    public function receipt()
    {
        return $this->belongsTo(Receipt::class, 'receipt_id');
    }

    public static function index(object $request)
    {
        $qry = static::with([
            'child:id,uuid,candidate_first_name,candidate_last_name,email_address,parish',
            'receipt:id,uuid,amount,base_amount,payment_gateway,payment_method,status',
        ]);

        if ($request->child_id ?? null) {
            $qry->where('child_id', '=', (int) $request->child_id);
        }

        if ($request->receipt_id ?? null) {
            $qry->where('receipt_id', '=', (int) $request->receipt_id);
        }

        if (! ($request->order_by ?? null)) {
            $qry->orderByDesc('created_at');
        } else {
            $qry = Common::orderIndex($request, $qry, ['id', 'uuid', 'child_id', 'amount', 'refund_method', 'status', 'refunded_at', 'created_at']);
        }

        return Common::paginateWithDefaults($qry, $request);
    }

    public static function formData(object $request): array
    {
        $id = $request->id ?? null;
        $record = $id ? static::with(['child', 'receipt'])->find($id) : null;

        return [
            'data' => $record,
            'refund_methods' => ['manual', 'stripe', 'aib', 'bank_transfer', 'cash'],
            'statuses' => ['completed', 'pending', 'failed'],
        ];
    }

    public static function store(object $request)
    {
        return DB::transaction(function () use ($request) {
            $child = Child::with(['receipts', 'refunds'])->findOrFail((int) $request->child_id);
            $amount = round((float) $request->amount, 2);

            if ($amount <= 0) {
                throw new DomainException('Refund amount must be greater than zero.');
            }

            $summary = $child->paymentSummary();
            $refundable = (float) ($summary['net_paid'] ?? $summary['paid'] ?? 0);
            if ($amount > $refundable) {
                throw new DomainException("Refund amount ({$amount}) exceeds net paid amount ({$refundable}).");
            }

            $gatewayRefundId = $request->gateway_refund_id ?? null;
            if ($gatewayRefundId) {
                $existing = static::where('gateway_refund_id', $gatewayRefundId)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $userId = $request->user()?->id;
            $refund = static::create([
                'uuid' => (string) Str::uuid(),
                'churches_id' => $child->churches_id,
                'child_id' => $child->id,
                'receipt_id' => $request->receipt_id ? (int) $request->receipt_id : null,
                'amount' => $amount,
                'refund_method' => $request->refund_method ?? 'manual',
                'gateway_refund_id' => $gatewayRefundId,
                'reason' => $request->reason ?? null,
                'status' => $request->status ?? 'completed',
                'refunded_at' => $request->refunded_at ?? now(),
                'created_user_id' => $userId,
            ]);

            if (($request->mark_child_refunded ?? false) || ($refund->status === 'completed' && $amount >= $refundable)) {
                $child->application_status_id = self::APP_STATUS_REFUNDED;
                $child->updated_user_id = $userId;
                $child->save();
            }

            return $refund->fresh(['child', 'receipt']);
        });
    }

    public static function deleteRecord(object $request): array
    {
        $refund = static::findOrFail((int) $request->id);
        $refund->deleted_user_id = $request->user()?->id;
        $refund->save();
        $refund->delete();

        return ['id' => $refund->id, 'deleted' => true];
    }
}
