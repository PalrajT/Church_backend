<?php

namespace App\Models\ExternalForm;

use App\Models\Child\Child;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExternalFormSubmission extends Model
{
    use HasFactory;

    protected $connection = 'mysql_external';

    protected $fillable = [
        'token_id',
        'child_id',
        'form_data',
        'status',
        'ip_address',
    ];

    protected $casts = [
        'form_data' => 'array',
    ];

    public function token()
    {
        return $this->belongsTo(ExternalFormToken::class, 'token_id');
    }

    // ponytail: cross-DB relation — Child lives in main mysql, this model in mysql_external
    public function child()
    {
        return $this->setConnection('mysql')->belongsTo(Child::class)->on('mysql');
    }

    /**
     * Get the latest submission for a child.
     */
    /**
     * Store submission data.
     */
}