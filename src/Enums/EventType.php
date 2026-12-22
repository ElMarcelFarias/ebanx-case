<?php

declare(strict_types=1);

namespace App\Enums;

enum EventType: string
{
    case Deposit = 'deposit';
    case Withdraw = 'withdraw';
    case Transfer = 'transfer';
}
