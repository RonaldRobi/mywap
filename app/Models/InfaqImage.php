<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfaqImage extends Model
{
    protected $fillable = ['infaq_id', 'path', 'sort_order'];

    public function infaq(): BelongsTo
    {
        return $this->belongsTo(Infaq::class);
    }
}
