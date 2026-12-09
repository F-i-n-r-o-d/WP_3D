<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Spot extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'latitude',
        'longitude',
        'bortle_scale',
        'elevation',
        'description',
        'is_verified',
    ];

    /**
     * Místo patří uživateli, který jej vytvořil.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}