<?php

namespace App\Models\Teacher;

use App\Models\BaseEmailLog;
use App\Models\Settings\TeacherList;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherEmailLog extends BaseEmailLog
{
    protected $table = 'teacher_email_logs';

    protected static string $channel = 'teacher';

    protected $fillable = [
        'uuid', 'message_id', 'teacher_id', 'to_email', 'cc_email', 'subject', 'ref_no',
        'mail_type', 'html_content', 'recipients', 'status', 'error_message',
        'sent_user_id', 'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherList::class, 'teacher_id');
    }
}
