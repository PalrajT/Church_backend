<?php

namespace App\Enums;

enum QuestionType: string
{
    case School = 'School';
    case Teacher = 'Teacher';
    case BaptismChurch = 'Baptism church';

    public function id(): int
    {
        return match ($this) {
            self::School => 1,
            self::Teacher => 2,
            self::BaptismChurch => 3,
        };
    }

    public function label(): string
    {
        return $this->value;
    }

    public static function fromId(int|string|null $id): ?self
    {
        if ($id === null || $id === '') {
            return null;
        }

        return match ((int) $id) {
            1 => self::School,
            2 => self::Teacher,
            3 => self::BaptismChurch,
            default => null,
        };
    }

    public static function resolve(mixed $value): ?self
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof self) {
            return $value;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        if (is_numeric($str)) {
            return self::fromId((int) $str);
        }

        return match (strtolower($str)) {
            'school', 'schools' => self::School,
            'teacher', 'teachers' => self::Teacher,
            'baptism church', 'baptism_church', 'church', 'churches' => self::BaptismChurch,
            default => null,
        };
    }

    public static function resolveId(mixed $value): ?int
    {
        return self::resolve($value)?->id();
    }

    public static function resolveName(mixed $value, string $fallback = ''): string
    {
        return self::resolve($value)?->label() ?? $fallback;
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => [
                'id' => $case->id(),
                'name' => $case->label(),
            ],
            self::cases()
        );
    }
}
