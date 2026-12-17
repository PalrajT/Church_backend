<?php

namespace App\Models;

use App\Enums\EmailTemplateRef;
use App\Helpers\Common;
use App\Helpers\EmailHelper;
use App\Jobs\Email\SendMailJob;
use App\Models\Child\Child;
use App\Models\User\User;
use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

abstract class BaseEmailLog extends Model implements Auditable
{
    use BelongsToChurch, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected static string $channel = 'system';

    protected $casts = [
        'recipients' => 'array',
    ];

    public static function emailLogChannel(): string
    {
        return static::$channel;
    }

    protected static function selectColumns(): array
    {
        $table = (new static)->getTable();

        $columns = [
            "{$table}.id",
            "{$table}.uuid",
            "{$table}.to_email",
            "{$table}.cc_email",
            "{$table}.subject",
            "{$table}.ref_no",
            "{$table}.mail_type",
            "{$table}.html_content",
            "{$table}.status",
            "{$table}.error_message",
            "{$table}.created_at",
        ];

        if (static::hasOwnerColumn('child_id')) {
            array_splice($columns, 2, 0, ["{$table}.child_id"]);
        } elseif (static::hasOwnerColumn('teacher_id')) {
            array_splice($columns, 2, 0, ["{$table}.teacher_id"]);
        }

        return $columns;
    }

    protected static function hasOwnerColumn(string $column): bool
    {
        return in_array($column, (new static)->getFillable(), true);
    }

    public static function index(object $request)
    {
        $response = null;
        try {
            $table = (new static)->getTable();
            $qry = static::select(static::selectColumns());

            if (static::hasOwnerColumn('child_id') && ($request->child_id ?? null)) {
                $qry->where("{$table}.child_id", '=', $request->child_id);
            }

            if (static::hasOwnerColumn('teacher_id') && ($request->teacher_id ?? null)) {
                $qry->where("{$table}.teacher_id", '=', $request->teacher_id);
            }

            $searchFields = [
                'to_email' => "{$table}.to_email",
                'subject' => "{$table}.subject",
            ];

            $qry = Common::searchIndex($qry, $request, $searchFields);
            $qry = Common::orderIndex($request, $qry, ['id', 'uuid', 'to_email', 'subject', 'status', 'created_at']);
            $response = Common::paginateWithDefaults($qry, $request);

            if (static::hasOwnerColumn('child_id') && $response && $response->total() > 0) {
                $collection = $response->getCollection();
                $childIds = $collection->pluck('child_id')->filter()->unique()->values()->all();
                $children = Child::whereIn('id', $childIds)->get()->keyBy('id');

                $collection->transform(function ($log) use ($children) {
                    $child = $children->get($log->child_id);
                    $log->attachments = $child ? EmailHelper::getAttachments($child, $log->ref_no) : [];

                    return $log;
                });
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            $uuid = ($request instanceof Model)
                ? $request->uuid
                : ($request->uuid ?? null);

            if ($uuid) {
                $table = (new static)->getTable();
                $response = static::select(static::selectColumns())
                    ->where("{$table}.uuid", '=', $uuid)
                    ->first();

                if ($response && static::hasOwnerColumn('child_id') && $response->child_id) {
                    $child = Child::find($response->child_id);
                    $response->attachments = $child ? EmailHelper::getAttachments($child, $response->ref_no) : [];
                }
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
            }

            if (static::hasOwnerColumn('child_id')) {
                $model->child_id = $request->child_id ?? null;
            }
            if (static::hasOwnerColumn('teacher_id')) {
                $model->teacher_id = $request->teacher_id ?? null;
            }

            $model->to_email = $request->to_email ?? null;
            $model->cc_email = $request->cc_email ?? null;
            $model->subject = $request->subject ?? null;
            $model->ref_no = $request->ref_no ?? null;
            $model->mail_type = $request->mail_type ?? null;
            $model->html_content = $request->html_content ?? null;
            $model->status = $request->status ?? 'pending';

            $model->save();
            $response = static::first($model);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function send(object $request)
    {
        $response = null;
        try {
            $model = static::where('uuid', $request->uuid ?? null)->first();
            if ($model) {
                SendMailJob::dispatch([
                    'email' => $model->to_email,
                    'cc_email' => $model->cc_email,
                    'subject' => $model->subject,
                    'content' => $model->html_content,
                    'child_id' => $model->child_id ?? null,
                    'teacher_id' => $model->teacher_id ?? null,
                    'ref_no' => $model->ref_no,
                    'email_log_uuid' => $model->uuid,
                    'email_log_channel' => static::emailLogChannel(),
                ]);
                $model->status = 'queued';
                $model->error_message = null;
                $model->sent_user_id = $request->user?->id ?? null;
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
                $response = $model->save();
            }

            return $response;
        } catch (\Throwable $e) {
            if (isset($model)) {
                try {
                    $model->status = 'failed';
                    $model->error_message = mb_substr($e->getMessage(), 0, 1000);
                    $model->save();
                } catch (\Exception $saveEx) {
                    Log::error('Failed to update EmailLog status after send failure', [
                        'email_log_id' => $model->id ?? null,
                        'original_error' => $e->getMessage(),
                        'save_error' => $saveEx->getMessage(),
                    ]);
                }
            }
            Log::error($e);

            return $response;
        }
    }

    public static function resend(object $request)
    {
        $response = null;
        try {
            $model = static::where('uuid', $request->uuid ?? null)->first();
            if ($model) {
                $attachments = [];

                $confirmRefNos = [
                    EmailTemplateRef::DataConfirmationFHC->value,
                    EmailTemplateRef::DataConfirmationConf->value,
                    EmailTemplateRef::DataConfEnniskerry->value,
                ];
                $invoiceRefNo = EmailTemplateRef::ContributionInvoice->value;
                if ((in_array($model->ref_no, $confirmRefNos) || $model->ref_no === $invoiceRefNo) && ! empty($model->child_id)) {
                    $child = Child::find($model->child_id);
                    if ($child) {
                        $attachments = EmailHelper::getAttachments($child, $model->ref_no);
                    }
                }

                SendMailJob::dispatch([
                    'email' => $model->to_email,
                    'cc_email' => $model->cc_email,
                    'subject' => $model->subject,
                    'content' => $model->html_content,
                    'attachments' => $attachments,
                    'child_id' => $model->child_id ?? null,
                    'teacher_id' => $model->teacher_id ?? null,
                    'ref_no' => $model->ref_no,
                    'email_log_uuid' => $model->uuid,
                    'email_log_channel' => static::emailLogChannel(),
                ]);
                $model->status = 'queued';
                $model->error_message = null;
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
                $response = $model->save();
            }

            return $response;
        } catch (\Throwable $e) {
            if (isset($model)) {
                try {
                    $model->status = 'failed';
                    $model->error_message = mb_substr($e->getMessage(), 0, 1000);
                    $model->save();
                } catch (\Exception $saveEx) {
                    Log::error('Failed to update EmailLog status after resend failure', [
                        'email_log_id' => $model->id ?? null,
                        'original_error' => $e->getMessage(),
                        'save_error' => $saveEx->getMessage(),
                    ]);
                }
            }
            Log::error($e);

            return $response;
        }
    }

    public static function forward(object $request)
    {
        $response = null;
        try {
            $original = static::where('uuid', $request->uuid ?? null)->first();
            if ($original) {
                $model = new static;
                $model->created_user_id = $request->user?->id ?? null;
                $model->to_email = $request->to_email ?? null;
                $model->cc_email = $request->cc_email ?? null;
                $model->subject = $original->subject;
                $model->ref_no = $original->ref_no;
                $model->mail_type = $original->mail_type;
                $model->html_content = $original->html_content;
                $model->status = 'pending';

                $model->save();
                $response = static::first($model);

                $attachments = [];

                $confirmRefNos = [
                    EmailTemplateRef::DataConfirmationFHC->value,
                    EmailTemplateRef::DataConfirmationConf->value,
                ];
                $invoiceRefNo = EmailTemplateRef::ContributionInvoice->value;
                if ((in_array($original->ref_no, $confirmRefNos) || $original->ref_no === $invoiceRefNo) && ! empty($original->child_id)) {
                    $child = Child::find($original->child_id);
                    if ($child) {
                        $attachments = EmailHelper::getAttachments($child, $original->ref_no);
                    }
                }

                try {
                    Common::sendMail([
                        'email' => $model->to_email,
                        'cc_email' => $model->cc_email,
                        'subject' => $original->subject,
                        'content' => $original->html_content,
                        'attachments' => $attachments,
                        'child_id' => $original->child_id ?? null,
                        'teacher_id' => $original->teacher_id ?? null,
                        'ref_no' => $original->ref_no,
                        'email_log_uuid' => $model->uuid,
                        'email_log_channel' => static::emailLogChannel(),
                    ]);
                    $model->status = 'sent';
                    $model->sent_user_id = $request->user?->id ?? null;
                } catch (\Exception $sendEx) {
                    $model->status = 'failed';
                    $model->error_message = $sendEx->getMessage();
                }
                $model->save();
                $response = static::first($model);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function action(object $request)
    {
        $action = $request->action ?? null;
        if ($action === 'send') {
            return static::send($request);
        } elseif ($action === 'resend') {
            return static::resend($request);
        } elseif ($action === 'forward') {
            return static::forward($request);
        }

        return null;
    }

    public static function downloadAttachment(object $request)
    {
        try {
            $path = $request->path ?? (method_exists($request, 'query') ? $request->query('path') : null);
            if ($path && Storage::disk('public')->exists($path)) {
                return Storage::disk('public')->download($path);
            }

            return null;
        } catch (\Throwable $e) {
            Log::error($e);

            return null;
        }
    }

    public static function deleteRecord(object $request)
    {
        $response = null;
        try {
            $model = null;
            if (! empty($request->uuid)) {
                $model = static::where('uuid', $request->uuid)->first();
            } elseif (! empty($request->id)) {
                $model = static::find($request->id);
            }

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

    public static function formData(object $request)
    {
        $id = is_object($request)
            ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
            : ($request['id'] ?? null);

        $record = $id ? static::first($request) : null;

        return [
            'data' => $record,
            'statuses' => ['sent', 'failed', 'pending', 'queued'],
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
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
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
