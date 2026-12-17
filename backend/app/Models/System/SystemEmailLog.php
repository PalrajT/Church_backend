<?php

namespace App\Models\System;

use App\Models\BaseEmailLog;

class SystemEmailLog extends BaseEmailLog
{
    protected $table = 'system_email_logs';

    protected static string $channel = 'system';

    protected $fillable = [
        'uuid', 'message_id', 'to_email', 'cc_email', 'subject', 'ref_no',
        'mail_type', 'html_content', 'recipients', 'status', 'error_message',
        'sent_user_id', 'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];
}
