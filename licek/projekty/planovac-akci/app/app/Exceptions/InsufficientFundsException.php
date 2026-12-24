<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientFundsException extends RuntimeException
{
    public function __construct(public readonly int $balance, public readonly int $needed)
    {
        parent::__construct("Nemáš dost SLV. Potřebuješ {$needed} SLV, máš {$balance} SLV.");
    }
}
