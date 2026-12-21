<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class InsufficientFundsException extends DomainException
{
    public function __construct(string $accountId, int $balance, int $amount)
    {
        parent::__construct(sprintf(
            'Account %s has a balance of %d and cannot withdraw %d.',
            $accountId,
            $balance,
            $amount,
        ));
    }
}
