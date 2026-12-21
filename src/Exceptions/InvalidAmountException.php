<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class InvalidAmountException extends DomainException
{
    public function __construct(int $amount)
    {
        parent::__construct(sprintf('Amount must be greater than zero %d.', $amount));
    }
}
