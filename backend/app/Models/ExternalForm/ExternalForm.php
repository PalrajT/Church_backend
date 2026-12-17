<?php

namespace App\Models\ExternalForm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExternalForm extends Model
{
    use HasFactory;

    protected $connection = 'mysql_external';

    protected $fillable = [
        'child_id',
        'form_data',
        'status', // 1=pending, 2=draft, 3=submitted
        'email_verified',
        'email_verified_at',
        'version',
    ];

    protected $casts = [
        'form_data' => 'array',
        'email_verified' => 'boolean',
        'email_verified_at' => 'datetime',
        'version' => 'integer',
    ];

    /**
     * Mark email as verified.
     */
    public function markEmailVerified(): bool
    {
        return $this->update([
            'email_verified' => true,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Check if email is verified.
     */
    public function isEmailVerified(): bool
    {
        return $this->email_verified === true;
    }

    /**
     * Attempt optimistic lock update.
     * Returns true if update succeeded, false if version mismatch (concurrent edit).
     */
    public function lockedUpdate(array $data): bool
    {
        $currentVersion = $this->version;

        $updated = static::where('id', $this->id)
            ->where('version', $currentVersion)
            ->update(array_merge($data, ['version' => $currentVersion + 1]));

        return $updated > 0;
    }
}
