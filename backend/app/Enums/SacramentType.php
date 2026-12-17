<?php

namespace App\Enums;

enum SacramentType: string
{
    case FirstHolyCommunion = 'First Holy Communion';
    case Confirmation = 'Confirmation';
    case Baptism = 'Baptism';

    public function id(): int
    {
        return match ($this) {
            self::FirstHolyCommunion => 1,
            self::Confirmation => 2,
            self::Baptism => 3,
        };
    }

    public function code(): string
    {
        return match ($this) {
            self::FirstHolyCommunion => 'fhc',
            self::Confirmation => 'confirmation',
            self::Baptism => 'baptism',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::FirstHolyCommunion => 'FHC',
            self::Confirmation => 'Conf',
            self::Baptism => 'Baptism',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::FirstHolyCommunion => 'First Holy Communion',
            self::Confirmation => 'Confirmation',
            self::Baptism => 'Baptism Request',
        };
    }

    public function registrationType(): string
    {
        return match ($this) {
            self::FirstHolyCommunion => 'First Holy Communion Registration',
            self::Confirmation => 'Confirmation Registration',
            self::Baptism => 'Baptism Registration',
        };
    }

    public function emailType(): string
    {
        return match ($this) {
            self::FirstHolyCommunion => 'first holy communion',
            self::Confirmation => 'confirmation',
            self::Baptism => 'baptism',
        };
    }

    public static function fromId(int|string|null $id): ?self
    {
        if ($id === null || $id === '') {
            return null;
        }

        return match ((int) $id) {
            1 => self::FirstHolyCommunion,
            2 => self::Confirmation,
            3 => self::Baptism,
            default => null,
        };
    }

    public static function fromString(string $value): ?self
    {
        return self::resolve($value);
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

        $lower = strtolower($str);

        return match (true) {
            $lower === '1' || $lower === 'fhc' || str_contains($lower, 'communion') || str_contains($lower, 'first holy') => self::FirstHolyCommunion,
            $lower === '2' || $lower === 'conf' || str_contains($lower, 'confirmation') => self::Confirmation,
            $lower === '3' || str_contains($lower, 'baptism') => self::Baptism,
            default => null,
        };
    }

    public static function resolveName(mixed $value, ?string $default = null): ?string
    {
        return self::resolve($value)?->value ?? $default;
    }

    public static function resolveId(mixed $value, ?int $default = null): ?int
    {
        return self::resolve($value)?->id() ?? $default;
    }

    public static function options(): array
    {
        return [
            ['id' => 1, 'name' => self::FirstHolyCommunion->value, 'code' => 'fhc', 'short_name' => 'FHC', 'is_active' => true],
            ['id' => 2, 'name' => self::Confirmation->value, 'code' => 'confirmation', 'short_name' => 'Conf', 'is_active' => true],
            ['id' => 3, 'name' => self::Baptism->value, 'code' => 'baptism', 'short_name' => 'Baptism', 'is_active' => false],
        ];
    }

    public static function names(): array
    {
        return [
            self::FirstHolyCommunion->value,
            self::Confirmation->value,
            self::Baptism->value,
        ];
    }

    public static function map(): array
    {
        return [
            1 => self::FirstHolyCommunion->value,
            2 => self::Confirmation->value,
            3 => self::Baptism->value,
        ];
    }
}
