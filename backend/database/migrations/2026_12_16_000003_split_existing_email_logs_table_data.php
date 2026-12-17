<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection('mysql_main');

        if (! Schema::connection('mysql_main')->hasTable('email_logs')
            || ! Schema::connection('mysql_main')->hasTable('teacher_email_logs')
            || ! Schema::connection('mysql_main')->hasTable('system_email_logs')) {
            return;
        }

        $conn->transaction(function () use ($conn) {
            $nonChildLogs = $conn->table('email_logs')
                ->whereNull('child_id')
                ->orderBy('id')
                ->get();

            if ($nonChildLogs->isEmpty()) {
                return;
            }

            $teacherIdsByEmail = $conn->table('teacher_lists')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->get(['id', 'churches_id', 'email'])
                ->groupBy(fn ($t) => strtolower(trim((string) $t->email)));

            $movedIds = [];

            foreach ($nonChildLogs as $row) {
                $isTeacherLog = $row->mail_type === 'teacher_bulk_email'
                    || str_starts_with((string) $row->ref_no, 'TCH-BULK-');

                $basePayload = [
                    'churches_id' => $row->churches_id,
                    'uuid' => $row->uuid,
                    'message_id' => $row->message_id,
                    'to_email' => $row->to_email,
                    'cc_email' => $row->cc_email,
                    'recipients' => $row->recipients,
                    'subject' => $row->subject,
                    'ref_no' => $row->ref_no,
                    'mail_type' => $row->mail_type,
                    'html_content' => $row->html_content,
                    'status' => $row->status,
                    'error_message' => $row->error_message,
                    'sent_user_id' => $row->sent_user_id,
                    'created_user_id' => $row->created_user_id,
                    'updated_user_id' => $row->updated_user_id,
                    'deleted_user_id' => $row->deleted_user_id,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $row->deleted_at,
                ];

                if ($isTeacherLog) {
                    $teacherId = null;
                    $emailKey = strtolower(trim((string) $row->to_email));
                    if ($emailKey !== '' && $teacherIdsByEmail->has($emailKey)) {
                        $candidates = $teacherIdsByEmail->get($emailKey);
                        $matched = $candidates->firstWhere('churches_id', $row->churches_id)
                            ?? $candidates->first();
                        $teacherId = $matched?->id;
                    }

                    $conn->table('teacher_email_logs')->updateOrInsert(
                        ['uuid' => $row->uuid],
                        array_merge($basePayload, ['teacher_id' => $teacherId])
                    );
                } else {
                    $conn->table('system_email_logs')->updateOrInsert(
                        ['uuid' => $row->uuid],
                        $basePayload
                    );
                }

                $movedIds[] = $row->id;
            }

            if (! empty($movedIds)) {
                foreach (array_chunk($movedIds, 500) as $chunk) {
                    $conn->table('email_logs')->whereIn('id', $chunk)->delete();
                }
            }
        });
    }

    public function down(): void
    {
        $conn = DB::connection('mysql_main');

        if (! Schema::connection('mysql_main')->hasTable('email_logs')) {
            return;
        }

        $conn->transaction(function () use ($conn) {
            foreach (['teacher_email_logs', 'system_email_logs'] as $sourceTable) {
                if (! Schema::connection('mysql_main')->hasTable($sourceTable)) {
                    continue;
                }

                $rows = $conn->table($sourceTable)->orderBy('id')->get();
                foreach ($rows as $row) {
                    $conn->table('email_logs')->updateOrInsert(
                        ['uuid' => $row->uuid],
                        [
                            'churches_id' => $row->churches_id,
                            'child_id' => null,
                            'uuid' => $row->uuid,
                            'message_id' => $row->message_id,
                            'to_email' => $row->to_email,
                            'cc_email' => $row->cc_email,
                            'recipients' => $row->recipients,
                            'subject' => $row->subject,
                            'ref_no' => $row->ref_no,
                            'mail_type' => $row->mail_type,
                            'html_content' => $row->html_content,
                            'status' => $row->status,
                            'error_message' => $row->error_message,
                            'sent_user_id' => $row->sent_user_id,
                            'created_user_id' => $row->created_user_id,
                            'updated_user_id' => $row->updated_user_id,
                            'deleted_user_id' => $row->deleted_user_id,
                            'created_at' => $row->created_at,
                            'updated_at' => $row->updated_at,
                            'deleted_at' => $row->deleted_at,
                        ]
                    );
                }
            }
        });
    }
};
