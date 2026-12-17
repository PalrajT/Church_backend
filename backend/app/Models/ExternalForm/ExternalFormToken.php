<?php

namespace App\Models\ExternalForm;

use App\Models\Child\Child;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExternalFormToken extends Model
{
    use HasFactory;

    protected $connection = 'mysql_external';

    protected $fillable = [
        'child_id',
        'church_name',
        'sacrament_type',
        'token',
        'expires_at',
        'status',
        'submitted_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    // ponytail: cross-DB relation — Child lives in main mysql, this model in mysql_external
    public function child()
    {
        return $this->setConnection('mysql')->belongsTo(Child::class)->on('mysql');
    }

    public function submissions()
    {
        return $this->hasMany(ExternalFormSubmission::class, 'token_id');
    }

    /**
     * Generate a new token for a child.
     */
    /**
     * Check if token is valid (not expired, not completed).
     */
    public function isValid(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /**
     * Mark token as completed.
     */
    public function markCompleted(): void
    {
        $this->update([
            'status' => 'completed',
            'submitted_at' => now(),
        ]);
    }

    /**
     * Find a valid token by token string.
     */
}