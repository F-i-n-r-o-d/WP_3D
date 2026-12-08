<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function categories()
    {
        return $this->hasMany(Category::class);
    }

    // zakladni kategorie, ktere dostane kazdy novy uzivatel
    public function createDefaultCategories()
    {
        $categories = [
            'Jídlo' => ['Potraviny', 'Pečivo', 'Maso', 'Restaurace'],
            'Doprava' => ['MHD', 'Benzín', 'Vlak'],
            'Zábava' => ['Kino', 'Hry', 'Koncerty'],
            'Bydlení' => ['Nájem', 'Energie', 'Internet'],
            'Zdraví' => ['Léky', 'Lékař'],
            'Oblečení' => [],
            'Ostatní' => [],
        ];

        foreach ($categories as $name => $subcategories) {
            $category = $this->categories()->create(['name' => $name]);

            foreach ($subcategories as $subcategory) {
                $this->categories()->create([
                    'name' => $subcategory,
                    'parent_id' => $category->id,
                ]);
            }
        }
    }
}
