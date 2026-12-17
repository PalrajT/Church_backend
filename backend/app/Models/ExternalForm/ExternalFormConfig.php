<?php

namespace App\Models\ExternalForm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExternalFormConfig extends Model
{
    use HasFactory;

    protected $connection = 'mysql_external';

    protected $fillable = [
        'church_name',
        'sacrament_type',
        'form_type',
        'form_name',
        'fields',
    ];

    protected $casts = [
        'fields' => 'array',
    ];

    /**
     * Get form config for a specific church and sacrament type.
     * Exact match first, then the seeded config codes (fhc / confirmation /
     * Baptism) so child_data labels like "First Holy Communion" resolve too.
     */
    public static function getConfig(string $churchName, string $sacramentType): ?self
    {
        $byLabel = static::where('church_name', $churchName)
            ->where('sacrament_type', $sacramentType)
            ->first();
        if ($byLabel) {
            return $byLabel;
        }

        $code = self::sacramentCode($sacramentType);
        if ($code === trim($sacramentType)) {
            return null;
        }

        return static::where('church_name', $churchName)
            ->where('sacrament_type', $code)
            ->first();
    }

    /**
     * Resolve config from a child's registration data: registrations store
     * the school in "church" and the parish in "parish" — configs key on
     * parish, so try parish first and fall back to church.
     */
    public static function getConfigForChild(array $childData): ?self
    {
        $candidates = array_values(array_unique(array_filter([
            trim((string) ($childData['parish'] ?? '')),
            trim((string) ($childData['church'] ?? '')),
        ])));

        $sacrament = (string) ($childData['sacrament_type'] ?? $childData['registration_type'] ?? '');

        foreach ($candidates as $churchName) {
            $config = self::getConfig($churchName, $sacrament);
            if ($config) {
                return $config;
            }
        }

        return null;
    }

    private static function sacramentCode(string $sacramentType): string
    {
        return match (strtolower(trim($sacramentType))) {
            'baptism', 'baptism request' => 'Baptism',
            'confirmation' => 'confirmation',
            'first holy communion', 'communion', 'fhc' => 'fhc',
            default => trim($sacramentType),
        };
    }

    /**
     * Distinct form_type + form_name pairs for dropdown population.
     */
    public static function formOptions(): array
    {
        return static::select('form_type', 'form_name')
            ->distinct()
            ->orderBy('form_type')
            ->orderBy('form_name')
            ->get()
            ->toArray();
    }
}
