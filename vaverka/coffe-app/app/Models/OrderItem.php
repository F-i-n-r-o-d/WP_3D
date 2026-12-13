<?php

namespace App\Models;

use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'quantity'])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $errors = [];

            if (! is_string($item->name) || trim($item->name) === '') {
                $errors['name'] = 'An order item name is required.';
            }

            if (filter_var($item->quantity, FILTER_VALIDATE_INT) === false || (int) $item->quantity < 1 || (int) $item->quantity > 65535) {
                $errors['quantity'] = 'Quantity must be a whole number between 1 and 65535.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
