<?php

namespace App\Enums;

enum BookStatus: string
{
    case WANT_TO_READ = 'want_to_read';
    case READING = 'reading';
    case READ = 'read';

    public function label(): string
    {
        return match($this) {
            self::WANT_TO_READ => 'Chci číst',
            self::READING => 'Čtu',
            self::READ => 'Přečteno',
        };
    }
    
    public function color(): string
    {
        return match($this) {
            self::WANT_TO_READ => 'bg-gray-200 text-gray-800',
            self::READING => 'bg-blue-200 text-blue-800',
            self::READ => 'bg-green-200 text-green-800',
        };
    }
}