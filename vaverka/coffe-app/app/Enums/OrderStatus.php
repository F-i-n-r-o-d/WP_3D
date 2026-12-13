<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Waiting = 'Waiting';
    case Preparing = 'Preparing';
    case OutForDelivery = 'Out for delivery';
    case Completed = 'Completed';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Waiting => $status === self::Preparing,
            self::Preparing => $status === self::OutForDelivery,
            self::OutForDelivery => $status === self::Completed,
            self::Completed => false,
        };
    }
}
