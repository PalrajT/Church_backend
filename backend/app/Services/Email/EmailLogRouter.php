<?php

namespace App\Services\Email;

use App\Models\BaseEmailLog;
use App\Models\Child\EmailLog;
use App\Models\System\SystemEmailLog;
use App\Models\Teacher\TeacherEmailLog;

class EmailLogRouter
{
    public const CHANNEL_CHILD = 'child';

    public const CHANNEL_TEACHER = 'teacher';

    public const CHANNEL_SYSTEM = 'system';

    /**
     * Resolve the Eloquent model class for a given log channel.
     *
     * @return class-string<BaseEmailLog>
     */
    public static function modelForChannel(?string $channel): string
    {
        return match ($channel) {
            self::CHANNEL_CHILD => EmailLog::class,
            self::CHANNEL_TEACHER => TeacherEmailLog::class,
            default => SystemEmailLog::class,
        };
    }

    /**
     * Determine the log channel from mail dispatch options / metadata.
     */
    public static function channelForOptions(array $options): string
    {
        if (! empty($options['email_log_channel']) && in_array($options['email_log_channel'], [
            self::CHANNEL_CHILD,
            self::CHANNEL_TEACHER,
            self::CHANNEL_SYSTEM,
        ], true)) {
            return $options['email_log_channel'];
        }

        if (! empty($options['child_id'])) {
            return self::CHANNEL_CHILD;
        }

        $refNo = (string) ($options['ref_no'] ?? '');
        $mailType = (string) ($options['mail_type'] ?? '');

        if (! empty($options['teacher_id'])
            || $mailType === 'teacher_bulk_email'
            || str_starts_with($refNo, 'TCH-BULK-')) {
            return self::CHANNEL_TEACHER;
        }

        return self::CHANNEL_SYSTEM;
    }

    /**
     * @return class-string<BaseEmailLog>
     */
    public static function modelForOptions(array $options): string
    {
        return self::modelForChannel(self::channelForOptions($options));
    }

    /**
     * Create an email log record in the appropriate table for the given options.
     */
    public static function createLog(array $attributes, array $options = []): BaseEmailLog
    {
        $modelClass = self::modelForOptions(array_merge($attributes, $options));
        $fillable = (new $modelClass)->getFillable();
        $filtered = array_intersect_key($attributes, array_flip($fillable));

        return $modelClass::create($filtered);
    }

    /**
     * Find an email log by UUID, checking the hinted channel first and falling back across all log tables.
     */
    public static function findByUuid(string $uuid, ?string $channel = null): ?BaseEmailLog
    {
        $orderedClasses = array_unique(array_filter([
            $channel ? self::modelForChannel($channel) : null,
            EmailLog::class,
            TeacherEmailLog::class,
            SystemEmailLog::class,
        ]));

        foreach ($orderedClasses as $modelClass) {
            $found = $modelClass::where('uuid', $uuid)->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Check if a message_id already exists in the target channel (or any log table if channel is null).
     */
    public static function messageIdExists(string $messageId, ?string $channel = null): bool
    {
        $classes = $channel
            ? [self::modelForChannel($channel)]
            : [EmailLog::class, TeacherEmailLog::class, SystemEmailLog::class];

        foreach ($classes as $modelClass) {
            if ($modelClass::where('message_id', $messageId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
