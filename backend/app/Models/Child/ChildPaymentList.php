<?php

namespace App\Models\Child;

use App\Enums\EmailTemplateRef;
use App\Helpers\Common;
use App\Models\Child\Child;
use App\Models\Child\EmailLog;
use App\Models\Child\Tray\SubmittedList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChildPaymentList extends Model
{
    protected $table = 'children';

    public static function index($request)
    {
        $response = null;
        try {
            $qry = static::buildFilteredQuery($request);
            $response = Common::paginateWithDefaults($qry, $request);
            static::attachPaymentAndSentAt($response->getCollection());

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            return $response;
        }
    }

    protected static function buildFilteredQuery($request, string $defaultPaymentStatus = '', bool $applyUuidFilter = false)
    {
        $selectFields = array_values(array_unique(array_merge(Child::$fields, [
            'children.email_type',
            'children.metadata',
            'children.registration_type',
            'children.church_name',
        ])));

        $qry = Child::select($selectFields)->with([
            'receipts' => function ($q) {
                $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_intent_id', 'payment_gateway', 'payment_method', 'payment_type', 'notes', 'status', 'created_at');
            },
            'applicationStatus:application_status_id,application_status_name',
        ]);

        $paymentStatus = strtolower($request->payment_status ?? ($request->status ?? $defaultPaymentStatus));
        $validStatuses = ['paid', 'partial_paid', 'not_paid'];
        if ($defaultPaymentStatus !== '' && ! in_array($paymentStatus, $validStatuses, true)) {
            $paymentStatus = $defaultPaymentStatus;
        }

        // Mirrors Child::paymentSummary() (invoice fallback must match Child::DEFAULT_INVOICE_AMOUNT)
        if (in_array($paymentStatus, $validStatuses, true)) {
            $receiptAgg = DB::table('receipts')
                ->join('children as c_agg', 'c_agg.id', '=', 'receipts.child_id')
                ->whereNull('receipts.deleted_at')
                ->whereColumn('receipts.created_at', '>=', 'c_agg.created_at')
                ->where('receipts.status', 'completed')
                ->groupBy('receipts.child_id')
                ->selectRaw("
                    receipts.child_id,
                    COALESCE(SUM(CASE WHEN receipts.payment_type != 'fee_waiver' AND (receipts.payment_method IS NULL OR receipts.payment_method != 'Fee Waiver') THEN COALESCE(NULLIF(receipts.base_amount, 0), receipts.amount) ELSE 0 END), 0) as paid_total,
                    COALESCE(SUM(CASE WHEN receipts.payment_type = 'fee_waiver' OR receipts.payment_method = 'Fee Waiver' THEN COALESCE(NULLIF(receipts.base_amount, 0), receipts.amount) ELSE 0 END), 0) as waived_total
                ");

            $qry->leftJoinSub($receiptAgg, 'receipt_agg', 'receipt_agg.child_id', '=', 'children.id');

            $invoiceSql = "COALESCE(
                NULLIF(CASE WHEN children.invoice_amount > 0 THEN children.invoice_amount END, 0),
                NULLIF(CASE WHEN children.registration_fees > 0 THEN children.registration_fees END, 0),
                NULLIF(CASE WHEN CAST(NULLIF(json_unquote(json_extract(children.child_data, '$.invoice_amount')), '') AS DECIMAL(10,2)) > 0 THEN json_unquote(json_extract(children.child_data, '$.invoice_amount')) END, ''),
                NULLIF(CASE WHEN CAST(NULLIF(json_unquote(json_extract(children.child_data, '$.registration_fees')), '') AS DECIMAL(10,2)) > 0 THEN json_unquote(json_extract(children.child_data, '$.registration_fees')) END, ''),
                ".(int) Child::DEFAULT_INVOICE_AMOUNT.'
            )';
            $paidExpr = 'COALESCE(receipt_agg.paid_total, 0)';
            $waivedExpr = 'COALESCE(receipt_agg.waived_total, 0)';
            $totalExpr = "({$paidExpr} + {$waivedExpr})";
            $invoice = "({$invoiceSql})";

            $tabFilters = [
                'paid' => "{$invoice} > 0 AND {$totalExpr} >= {$invoice}",
                'partial_paid' => "{$paidExpr} > 0 AND {$totalExpr} < {$invoice}",
                'not_paid' => "{$paidExpr} <= 0 AND {$totalExpr} < {$invoice}",
            ];
            $qry->whereRaw($tabFilters[$paymentStatus]);
        }

        if (($request->application_status_id ?? null) !== null && $request->application_status_id !== 'all') {
            $qry->where('children.application_status_id', '=', (int) $request->application_status_id);
        }

        if (($request->email_type ?? null) !== null) {
            $qry->where('children.email_type', '=', $request->email_type);
        }

        $qry->where('children.is_archived', '=', (bool) ($request->is_archived ?? false));

        if ($applyUuidFilter && ! empty($request->uuids) && is_array($request->uuids)) {
            $qry->whereIn('children.uuid', $request->uuids);
        }

        // ponytail: Agent (type 6) only sees payments for their created children
        $user = $request->user();
        if ($user && ($user->type_id === 6 || strtolower($user->type?->name ?? '') === 'agent')) {
            $qry->where('children.created_user_id', $user->id);
        }

        $searchFields = [
            'child_name' => 'children.child_data',
            'father_name' => 'children.child_data',
            'mother_name' => 'children.child_data',
            'email_type' => 'children.email_type',
            'status' => 'children.status',
        ];

        $qry = static::searchIndex($qry, $request, $searchFields);
        $qry = Common::filterChildData($qry, $request);

        return Common::orderIndex($request, $qry, ['id', 'status', 'created_at']);
    }

    protected static function attachPaymentAndSentAt(Collection $items): void
    {
        $missingSentAtIds = $items
            ->filter(fn ($child) => empty($child->sent_at))
            ->pluck('id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $logsByChild = ! empty($missingSentAtIds)
            ? EmailLog::whereIn('child_id', $missingSentAtIds)
                ->select('id', 'child_id', 'ref_no', 'created_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('child_id')
            : collect();

        $items->transform(function ($child) use ($logsByChild) {
            $child->payment = $child->paymentSummary();

            if (empty($child->sent_at)) {
                $childLogs = $logsByChild->get($child->id);
                if ($childLogs) {
                    $latestLog = $childLogs->firstWhere('ref_no', EmailTemplateRef::PaymentReceipt->value)
                        ?? $childLogs->first();
                    if ($latestLog) {
                        $child->sent_at = $latestLog->created_at?->format('Y-m-d H:i:s');
                    }
                }
            }

            return $child;
        });
    }

    protected static function searchIndex($qry, $request, array $searchFields)
    {
        if (($request->search ?? null) && is_array($request->search)) {
            $field = $request->search['field'] ?? null;
            $text = $request->search['text'] ?? null;

            if ($field && $text && isset($searchFields[$field])) {
                $escapedText = addcslashes($text, '%_\\');
                $like = '%'.$escapedText.'%';

                if ($field === 'child_name') {
                    $qry->where(function ($q) use ($like) {
                        $q->where('children.candidate_first_name', 'LIKE', $like)
                            ->orWhere('children.candidate_last_name', 'LIKE', $like)
                            ->orWhereRaw("json_extract(children.child_data, '$.candidate_first_name') LIKE ?", [$like])
                            ->orWhereRaw("json_extract(children.child_data, '$.candidate_surname') LIKE ?", [$like]);
                    });
                } elseif ($field === 'father_name') {
                    $qry->where(function ($q) use ($like) {
                        $q->where('children.father_first_name', 'LIKE', $like)
                            ->orWhere('children.father_last_name', 'LIKE', $like)
                            ->orWhereRaw("json_extract(children.child_data, '$.father_first_name') LIKE ?", [$like])
                            ->orWhereRaw("json_extract(children.child_data, '$.father_surname') LIKE ?", [$like]);
                    });
                } elseif ($field === 'mother_name') {
                    $qry->where(function ($q) use ($like) {
                        $q->where('children.mother_first_name', 'LIKE', $like)
                            ->orWhere('children.mother_last_name', 'LIKE', $like)
                            ->orWhereRaw("json_extract(children.child_data, '$.mother_first_name') LIKE ?", [$like])
                            ->orWhereRaw("json_extract(children.child_data, '$.mother_surname') LIKE ?", [$like]);
                    });
                } elseif ($field === 'email_type') {
                    $qry->where('children.email_type', 'LIKE', $like);
                } elseif ($field === 'status') {
                    $qry->where('children.status', 'LIKE', $like);
                }
            }
        }

        return $qry;
    }

    public static function export($request)
    {
        try {
            $qry = static::buildFilteredQuery($request, 'paid', true);
            $items = $qry->get();
            static::attachPaymentAndSentAt($items);

            return $items;
        } catch (\Exception $e) {
            Log::error($e);

            return null;
        }
    }

    public static function formData($request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? Child::first($request) : null;

        return [
            'data' => $record,
            'statuses' => SubmittedList::VALID_STATUSES,
            'email_types' => ['confirmation', 'communion', 'general'],
        ];
    }

}
