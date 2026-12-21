<?php

declare(strict_types=1);

namespace App\Entities;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;

final readonly class Account
{
    private function __construct(
        public string $id,
        public int $balance,
    ) {}

    public static function open(string $id): self
    {
        return new self($id, 0);
    }

    public function deposit(int $amount): self
    {
        self::guardAmount($amount);

        return new self($this->id, $this->balance + $amount);
    }

    public function withdraw(int $amount): self
    {
        self::guardAmount($amount);

        if ($amount > $this->balance) {
            throw new InsufficientFundsException($this->id, $this->balance, $amount);
        }

        return new self($this->id, $this->balance - $amount);
    }

    /** @return array{id: string, balance: int} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'balance' => $this->balance,
        ];
    }

    private static function guardAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidAmountException($amount);
        }
    }
}
