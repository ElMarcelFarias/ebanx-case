<?php

declare(strict_types=1);

namespace Tests\Unit\Entities;

use App\Entities\Account;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    public function test_open_creates_an_account_with_zero_balance(): void
    {
        $account = Account::open('100');

        self::assertSame('100', $account->id);
        self::assertSame(0, $account->balance);
    }

    public function test_deposit_adds_to_the_balance(): void
    {
        $account = Account::open('100')->deposit(10)->deposit(10);

        self::assertSame(20, $account->balance);
    }

    public function test_withdraw_subtracts_from_the_balance(): void
    {
        $account = Account::open('100')->deposit(20)->withdraw(5);

        self::assertSame(15, $account->balance);
    }

    public function test_withdrawing_the_entire_balance_is_allowed_and_leaves_zero(): void
    {
        $account = Account::open('100')->deposit(15)->withdraw(15);

        self::assertSame(0, $account->balance);
    }

    public function test_withdraw_rejects_an_amount_greater_than_the_balance(): void
    {
        $account = Account::open('100')->deposit(10);

        $this->expectException(InsufficientFundsException::class);

        $account->withdraw(11);
    }

    public function test_a_failed_withdraw_leaves_the_balance_untouched(): void
    {
        $account = Account::open('100')->deposit(10);

        try {
            $account->withdraw(11);
            self::fail('Expected InsufficientFundsException.');
        } catch (InsufficientFundsException) {
            // esperado: o que importa é o estado depois da falha
        }

        self::assertSame(10, $account->balance);
    }

    #[DataProvider('invalidAmounts')]
    public function test_deposit_rejects_an_amount_that_is_not_positive(int $amount): void
    {
        $this->expectException(InvalidAmountException::class);

        Account::open('100')->deposit($amount);
    }

    #[DataProvider('invalidAmounts')]
    public function test_withdraw_rejects_an_amount_that_is_not_positive(int $amount): void
    {
        $this->expectException(InvalidAmountException::class);

        Account::open('100')->deposit(10)->withdraw($amount);
    }

    /** @return array<string, array{int}> */
    public static function invalidAmounts(): array
    {
        return [
            'zero' => [0],
            'negative' => [-5],
        ];
    }

    /**
     * D13: o retorno é uma conta nova e a original continua intacta.
     * É esta garantia que torna a transferência atômica por construção.
     */
    public function test_deposit_returns_a_new_account_and_leaves_the_original_untouched(): void
    {
        $account = Account::open('100');

        $updated = $account->deposit(10);

        self::assertSame(0, $account->balance);
        self::assertSame(10, $updated->balance);
        self::assertNotSame($account, $updated);
    }

    public function test_withdraw_returns_a_new_account_and_leaves_the_original_untouched(): void
    {
        $account = Account::open('100')->deposit(10);

        $updated = $account->withdraw(4);

        self::assertSame(10, $account->balance);
        self::assertSame(6, $updated->balance);
        self::assertNotSame($account, $updated);
    }

    public function test_to_array_returns_the_id_as_string_and_the_balance_as_int(): void
    {
        $account = Account::open('100')->deposit(10);

        self::assertSame(['id' => '100', 'balance' => 10], $account->toArray());
    }
}
