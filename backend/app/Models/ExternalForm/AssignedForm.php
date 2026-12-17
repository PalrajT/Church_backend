<?php

namespace App\Models\ExternalForm;

use App\Enums\EnrolmentFormStatus;
use App\Models\Child\Child;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AssignedForm extends Model
{
    use HasFactory;

    protected $connection = 'mysql_external';

    protected $fillable = [
        'child_id',
        'church_name',
        'sacrament_type',
        'external_form_config_id',
        'external_form_id',
        'status',
        'sent_at',
        'completed_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    // ponytail: cross-DB relation — Child lives in main mysql, this model in mysql_external
    public function child()
    {
        return $this->setConnection('mysql')->belongsTo(Child::class)->on('mysql');
    }

    public function config()
    {
        return $this->belongsTo(ExternalFormConfig::class, 'external_form_config_id');
    }

    /**
     * Create assigned form + external form record.
     * Wrapped in transaction to prevent orphaned records on partial failure.
     */
    public static function sendExternal(Child $child, string $churchName, string $sacramentType, string $formLink): ?self
    {
        try {
            return DB::connection('mysql_external')->transaction(function () use ($child, $churchName, $sacramentType) {
                // 1. Find form config (mysql_external via model)
                $config = ExternalFormConfig::getConfigForChild(
                    is_array($child->child_data) ? $child->child_data : []
                ) ?? ExternalFormConfig::getConfig($churchName, $sacramentType);
                if (! $config) {
                    Log::error('No external form config found', compact('churchName', 'sacramentType'));

                    return null;
                }

                // 2. Create external form (mysql_external via model)
                $externalForm = ExternalForm::create([
                    'child_id' => $child->id,
                    'form_data' => self::buildInitialFormData($child, $config),
                    'status' => 1, // pending
                ]);

                // 3. Create assigned form record (mysql_external via model)
                return static::create([
                    'child_id' => $child->id,
                    'church_name' => $churchName,
                    'sacrament_type' => $sacramentType,
                    'external_form_config_id' => $config->id,
                    'external_form_id' => $externalForm->id,
                    'status' => 1,
                    'sent_at' => now(),
                ]);
            });
        } catch (\Exception $e) {
            Log::error('sendExternal failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Build initial form_data from child_data + config defaults.
     */
    private static function buildInitialFormData(Child $child, ExternalFormConfig $config): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];
        $data = [];

        foreach ($config->fields as $field) {
            $key = $field['key'];
            $source = $field['source'] ?? 'child_data';

            if ($source === 'child_data' && isset($childData[$key])) {
                $data[$key] = $childData[$key];
            } else {
                $data[$key] = $field['default'] ?? '';
            }
        }

        return $data;
    }

    /**
     * Mark as completed.
     * Returns boolean indicating success.
     *
     * Single choke point for both submission paths (full form sync and
     * certificate re-entry): submitting the form is the completion signal
     * for the Enrolment Form workflow (NOT_SENT/SENT → COMPLETED).
     * Children outside the workflow are left untouched, and a tray-status
     * failure never fails the form submission itself.
     */
    public function markCompleted(): bool
    {
        $updated = $this->update([
            'status' => 2,
            'completed_at' => now(),
        ]);

        try {
            Child::withoutGlobalScope('church')
                ->find($this->child_id)
                ?->transitionEnrolmentStatus(EnrolmentFormStatus::Completed);
        } catch (\Throwable $e) {
            Log::error('Failed to mark enrolment form completed after submission', [
                'assigned_form_id' => $this->id,
                'child_id' => $this->child_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $updated;
    }

    /**
     * Find assigned form by external form ID (called from external DB context).
     */
    public static function findByExternalFormId(int $externalFormId, int $childId): ?self
    {
        return static::where('external_form_id', $externalFormId)
            ->where('child_id', $childId)
            ->first();
    }
}
