<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectImportBatch extends Model
{
    protected $fillable = [
        'batch_id',
        'uploaded_by',
        'filename',
        'total_records',
        'successful_records',
        'failed_records',
        'skipped_records',
        'status',
        'error_report',
    ];

    protected $casts = [
        'error_report' => 'array',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
