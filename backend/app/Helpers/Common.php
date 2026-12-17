<?php

namespace App\Helpers;

use App\Models\Settings\TeacherList;
use Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class Common
{
    private static array $pendingMailMetadata = [];

    public static function validator($request, array $fields = [], array $messages = [], array $attributes = [])
    {
        try {
            if ($request instanceof \Illuminate\Http\Request) {
                return Validator::make($request->all(), $fields, $messages, $attributes);
            }
            if (is_array($request)) {
                return Validator::make($request, $fields, $messages, $attributes);
            }
            if (is_object($request)) {
                $data = method_exists($request, 'all') ? $request->all() : (array) $request;

                return Validator::make($data, $fields, $messages, $attributes);
            }

            return null;
        } catch (\Throwable $e) {
            Log::info($e);

            return null;
        }
    }

    public static function encrypt(string $plain): ?string
    {
        try {
            return Crypt::encryptString($plain);
        } catch (Exception $e) {
            Log::error($e);

            return null;
        }
    }

    public static function decrypt(string $encrypted): ?string
    {
        try {
            $normalized = str_replace(' ', '+', $encrypted);

            return Crypt::decryptString($normalized);
        } catch (DecryptException $e) {
            Log::error($e);

            return null;
        } catch (Exception $e) {
            Log::error($e);

            return null;
        }
    }

    public static function setPendingMailMetadata(array $metadata): void
    {
        self::$pendingMailMetadata = $metadata;
    }

    public static function getPendingMailMetadata(): array
    {
        return self::$pendingMailMetadata;
    }

    public static function sendMail(array $options): void
    {
        // Store metadata for the listener to access
        self::setPendingMailMetadata([
            'child_id' => $options['child_id'] ?? null,
            'teacher_id' => $options['teacher_id'] ?? null,
            'ref_no' => $options['ref_no'] ?? null,
            'email_log_uuid' => $options['email_log_uuid'] ?? null,
            'email_log_channel' => $options['email_log_channel'] ?? null,
        ]);

        $fromEmail = $options['from_email'] ?? config('mail.from.address') ?? config('mail.mailers.smtp.username');
        $fromName = $options['from_name'] ?? config('mail.from.name') ?? config('mail.mailers.smtp.from_name') ?? 'Parish Office';

        Mail::html($options['content'] ?? '', function ($message) use ($options, $fromEmail, $fromName) {
            $message->to($options['email']);
            if (! empty($options['subject'])) {
                $message->subject($options['subject']);
            }
            $message->from($fromEmail, $fromName);
            if (! empty($options['cc_email'])) {
                $message->cc($options['cc_email']);
            }
            if (! empty($options['attachments'])) {
                foreach ($options['attachments'] as $attachment) {
                    if (is_string($attachment) && file_exists($attachment)) {
                        $message->attach($attachment);
                    }
                }
            }

            // Generate clean plain-text alternative part if not explicitly provided
            $plainContent = $options['plain_content'] ?? null;
            if (empty($plainContent) && ! empty($options['content'])) {
                // Strip tags, decode entities, and normalize whitespace
                $stripped = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $options['content']);
                $stripped = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $stripped);
                $stripped = strip_tags($stripped);
                $plainContent = trim(html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $plainContent = preg_replace("/\n\s+\n/", "\n\n", $plainContent);
            }
            if (! empty($plainContent)) {
                $message->text($plainContent);
            }
        });

        // Clear metadata after sending
        self::setPendingMailMetadata([]);
    }

    public static function searchIndex($qry, $request, array $search_fields)
    {
        if (($request->search ?? null) && is_array($request->search)) {
            $field = $request->search['field'] ?? null;
            $text = $request->search['text'] ?? null;

            if ($field && $text && isset($search_fields[$field])) {
                $column = $search_fields[$field];
                $escapedText = addcslashes($text, '%_\\');
                $qry->where($column, 'LIKE', '%'.$escapedText.'%');
            }
        }

        return $qry;
    }

    /**
     * More Filter: sacrament type / school / teacher against children.child_data.
     * All callers query the children table under the `children` alias.
     */
    public static function filterChildData($qry, $request)
    {
        $sacrament = trim((string) ($request->input('sacrament_type') ?? ''));
        if ($sacrament !== '' && ! in_array(strtolower($sacrament), ['all', 'select'], true)) {
            $resolved = \App\Enums\SacramentType::resolve($sacrament);
            $resolvedName = $resolved?->value ?? $sacrament;
            $resolvedId = $resolved?->id();
            $like = '%'.addcslashes($resolvedName, '%_\\').'%';
            $qry->where(function ($q) use ($like, $resolvedId) {
                $q->where('children.sacrament_type', 'LIKE', $like)
                    ->orWhere('children.email_type', 'LIKE', $like)
                    ->orWhereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", [$like]);
                if ($resolvedId !== null) {
                    $q->orWhere('children.sacrament_type', (string) $resolvedId)
                        ->orWhereRaw("json_extract(children.child_data, '$.sacrament_type') = ?", [$resolvedId])
                        ->orWhereRaw("json_extract(children.child_data, '$.sacrament_type') = ?", [(string) $resolvedId]);
                }
            });
        }

        $school = trim((string) ($request->input('school') ?? ''));
        if ($school !== '') {
            $like = '%'.addcslashes($school, '%_\\').'%';
            $qry->where(function ($q) use ($like, $school) {
                $q->where('children.school_name', 'LIKE', $like);
                if (is_numeric($school)) {
                    $q->orWhere('children.school_id', (int) $school);
                }
                $q->orWhereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", [$like])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", [$like])
                    ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", [$like]);
            });
        }

        $teacher = trim((string) ($request->input('teacher') ?? ''));
        if ($teacher !== '') {
            $like = '%'.addcslashes($teacher, '%_\\').'%';
            $teacherIds = TeacherList::withoutGlobalScopes()
                ->where('name', 'LIKE', $like)
                ->pluck('id');
            $qry->where(function ($q) use ($like, $teacherIds) {
                $q->where('children.teacher_name', 'LIKE', $like)
                    ->orWhere('children.teacher_name_other', 'LIKE', $like);
                if ($teacherIds->isNotEmpty()) {
                    $q->orWhereIn('children.teacher_id', $teacherIds->all());
                }
                $q->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", [$like])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", [$like])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", [$like])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", [$like]);
                if ($teacherIds->isNotEmpty()) {
                    $placeholders = implode(',', array_fill(0, $teacherIds->count(), '?'));
                    $ids = $teacherIds->values()->all();
                    $q->orWhereRaw("json_extract(children.child_data, '$.teacher_id') IN ({$placeholders})", $ids)
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') IN ({$placeholders})", $ids);
                }
            });
        }

        $parentsGroup = trim((string) ($request->input('parents_group') ?? ($request->input('volunteer_help') ?? '')));
        if ($parentsGroup !== '' && ! in_array(strtolower($parentsGroup), ['all', 'select'], true)) {
            $normalized = strtolower($parentsGroup);
            $answerExpr = 'COALESCE('.implode(', ', array_map(
                fn (string $key) => "NULLIF(NULLIF(LOWER(TRIM(REPLACE(json_extract(children.child_data, '$.{$key}'), '\"', ''))), ''), 'null')",
                ['parents_group', 'parent_group', 'planning_group', 'volunter_help', 'volunteer_help']
            )).')';

            $qry->where(function ($q) use ($normalized, $answerExpr) {
                if (in_array($normalized, ['yes', 'y'], true)) {
                    $q->whereIn(DB::raw("LOWER(TRIM(COALESCE(children.parents_group, '')))"), ['yes', 'y'])
                        ->orWhere(function ($oq) use ($answerExpr) {
                            $oq->where(function ($sq) {
                                $sq->whereNull('children.parents_group')
                                    ->orWhere('children.parents_group', '');
                            })->whereRaw("{$answerExpr} IN ('yes', 'y')");
                        });
                } elseif (in_array($normalized, ['no', 'n'], true)) {
                    $q->whereIn(DB::raw("LOWER(TRIM(COALESCE(children.parents_group, '')))"), ['no', 'n'])
                        ->orWhere(function ($oq) use ($answerExpr) {
                            $oq->where(function ($sq) {
                                $sq->whereNull('children.parents_group')
                                    ->orWhere('children.parents_group', '');
                            })->whereRaw("{$answerExpr} IN ('no', 'n')");
                        });
                } else {
                    $like = '%'.addcslashes($normalized, '%_\\').'%';
                    $q->where('children.parents_group', 'LIKE', $like)
                        ->orWhereRaw("{$answerExpr} LIKE ?", [$like]);
                }
            });
        }

        $paymentType = trim((string) ($request->input('payment_type') ?? ($request->input('payment_method') ?? '')));
        if ($paymentType !== '' && ! in_array(strtolower($paymentType), ['all', 'select'], true)) {
            $normalizedPayment = strtolower($paymentType);
            $validPaidReceipt = function ($rq) {
                $rq->whereRaw("LOWER(COALESCE(receipts.status, '')) = 'completed'")
                    ->where(function ($cq) {
                        $cq->whereNull('children.created_at')
                            ->orWhereColumn('receipts.created_at', '>=', 'children.created_at');
                    })
                    ->whereRaw("LOWER(COALESCE(receipts.payment_type, '')) NOT IN ('fee_waiver', 'waiver')")
                    ->whereRaw("LOWER(COALESCE(receipts.payment_method, '')) != 'fee waiver'")
                    ->whereRaw("LOWER(COALESCE(receipts.payment_gateway, '')) != 'waiver'");
            };

            if ($normalizedPayment === 'stripe') {
                $qry->whereHas('receipts', function ($rq) use ($validPaidReceipt) {
                    $validPaidReceipt($rq);
                    $rq->where(function ($sq) {
                        $sq->whereRaw("LOWER(COALESCE(receipts.payment_gateway, '')) = 'stripe'")
                            ->orWhereRaw("LOWER(COALESCE(receipts.payment_method, '')) LIKE '%stripe%'")
                            ->orWhere(function ($cq) {
                                $cq->whereRaw("COALESCE(receipts.payment_gateway, '') = ''")
                                    ->whereRaw("LOWER(COALESCE(receipts.payment_method, '')) IN ('card', 'direct_debit')")
                                    ->whereNotNull('receipts.payment_intent_id');
                            });
                    });
                });
            } elseif ($normalizedPayment === 'manual') {
                $qry->whereHas('receipts', function ($rq) use ($validPaidReceipt) {
                    $validPaidReceipt($rq);
                    $rq->whereRaw("LOWER(COALESCE(receipts.payment_gateway, '')) != 'stripe'")
                        ->whereRaw("LOWER(COALESCE(receipts.payment_method, '')) NOT LIKE '%stripe%'")
                        ->where(function ($mq) {
                            $mq->whereRaw("LOWER(COALESCE(receipts.payment_type, '')) IN ('internal', 'manual', 'bank_transfer')")
                                ->orWhereRaw("LOWER(COALESCE(receipts.payment_gateway, '')) = 'manual'")
                                ->orWhereRaw("LOWER(COALESCE(receipts.payment_method, '')) IN ('manual', 'bank_transfer', 'bank transfer', 'cash', 'cheque')")
                                ->orWhere(function ($cq) {
                                    $cq->whereRaw("COALESCE(receipts.payment_gateway, '') = ''")
                                        ->whereNull('receipts.payment_intent_id');
                                });
                        });
                });
            } elseif ($normalizedPayment === 'unpaid') {
                $qry->whereDoesntHave('receipts', $validPaidReceipt);
            } else {
                $like = '%'.addcslashes($paymentType, '%_\\').'%';
                $qry->where(function ($q) use ($like) {
                    $q->whereHas('receipts', function ($rq) use ($like) {
                        $rq->where('payment_type', 'LIKE', $like)
                            ->orWhere('payment_method', 'LIKE', $like)
                            ->orWhere('payment_gateway', 'LIKE', $like);
                    })
                        ->orWhere('children.payment_choice', 'LIKE', $like)
                        ->orWhereRaw("json_extract(children.child_data, '$.payment_type') LIKE ?", [$like])
                        ->orWhereRaw("json_extract(children.child_data, '$.payment_method') LIKE ?", [$like]);
                });
            }
        }

        return $qry;
    }

    public static function paginateWithDefaults($qry, $request, int $defaultLimit = 15, int $maxLimit = 100)
    {
        $rawLimit = null;
        if (is_object($request)) {
            $rawLimit = $request->limit ?? ($request->per_page ?? null);
            if ($rawLimit === null && method_exists($request, 'input')) {
                $rawLimit = $request->input('limit') ?? $request->input('per_page');
            }
        } elseif (is_array($request)) {
            $rawLimit = $request['limit'] ?? ($request['per_page'] ?? null);
        }

        $limit = $rawLimit ? (int) $rawLimit : $defaultLimit;
        if ($limit <= 0) {
            $limit = $defaultLimit;
        }
        $limit = min($limit, $maxLimit);

        return $qry->paginate($limit);
    }

    public static function orderIndex($request, $qry, array $allowedColumns = [])
    {
        $field = null;
        $order = 'asc';

        if (($request->sort ?? null) && is_array($request->sort)) {
            $field = $request->sort['field'] ?? null;
            $order = strtolower($request->sort['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        } elseif (($request->order_by ?? null) || (is_object($request) && method_exists($request, 'input') && $request->input('order_by'))) {
            $field = is_object($request)
                ? ($request->order_by ?? ($request->input('order_by') ?? null))
                : ($request['order_by'] ?? null);
            $direction = is_object($request)
                ? ($request->order_direction ?? ($request->input('order_direction') ?? 'asc'))
                : ($request['order_direction'] ?? 'asc');
            $order = strtolower((string) $direction) === 'desc' ? 'desc' : 'asc';
        }

        if ($field && in_array($field, $allowedColumns, true)) {
            $qry->orderBy($field, $order);
        } else {
            if (in_array('sort_order', $allowedColumns, true)) {
                $qry->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
            } else {
                $qry->orderBy('id', 'asc');
            }
        }

        return $qry;
    }

    /**
     * Switch database connection between main and external.
     *
     * @param  bool  $is_external  true = switch to external DB, false = restore main DB
     */
}
