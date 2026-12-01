<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyDocument extends Model
{
    protected $fillable = [
        'document_type',
        'file_path',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
