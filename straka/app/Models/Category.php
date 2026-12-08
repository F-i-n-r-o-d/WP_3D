<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['user_id', 'parent_id', 'name'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // hlavni kategorie (jen u podkategorie)
    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    // podkategorie
    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }
}
