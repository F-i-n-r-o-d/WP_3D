<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ski extends Model
{
    protected $fillable = ['name', 'type', 'length_cm', 'is_active'];
}
