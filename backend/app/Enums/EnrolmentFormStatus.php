<?php

namespace App\Enums;

enum EnrolmentFormStatus: string
{
    case NotSent = 'NOT_SENT';
    case Sent = 'SENT';
    case Completed = 'COMPLETED';

    /**
     * Allowed workflow transitions. COMPLETED is reachable from NOT_SENT
     * because a Pay Later parent may pay before staff send the form —
     * payment is the completion signal.
     */
    private const TRANSITIONS = [
        'NOT_SENT' => ['SENT', 'COMPLETED'],
        'SENT' => ['COMPLETED'],
        'COMPLETED' => [],
    ];

    public static function tryFromValue(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        return self::tryFrom($value) ?? self::tryFrom(strtoupper($value));
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target->value, self::TRANSITIONS[$this->value] ?? [], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::NotSent => 'Not Sent',
            self::Sent => 'Sent',
            self::Completed => 'Completed',
        };
    }
}
