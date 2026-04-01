<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnReason extends Model
{
    public $timestamps = false;

    protected $table = 'return_reasons';

    protected $fillable = [
        'code',
        'label',
    ];

    public function returns(): HasMany
    {
        return $this->hasMany(ProductReturn::class, 'reason_id');
    }
}
