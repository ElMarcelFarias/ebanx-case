<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Repositories\InMemoryAccountRepository;
use App\Services\AccountService;
use PHPUnit\Framework\TestCase;

final class AccountServiceTest extends TestCase
{
    private InMemoryAccountRepository $repository;

    private AccountService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryAccountRepository();
        $this->service = new AccountService($this->repository);
    }

    public function test_balance_returns_the_stored_balance(): void
    {
        $this->service->deposit('100', 10);

        self::assertSame(10, $this->service->balance('100'));
    }

    public function test_balance_fails_for_an_unknown_account(): void
    {
        $this->expectException(AccountNotFoundException::class);

        $this->service->balance('1234');
    }

    /**
     * O bug crítico citado pela recrutadora: consultar saldo não pode criar
     * conta. O passo 6 do ipkiss depende da conta 200 não existir depois de
     * um GET que falhou.
     */
    public function test_balance_does_not_create_the_account_it_failed_to_find(): void
    {
        try {
            $this->service->balance('1234');
            self::fail('Expected AccountNotFoundException.');
        } catch (AccountNotFoundException) {
            // esperado: o que importa é o estado depois da falha
        }

        self::assertNull($this->repository->find('1234'));
    }

    public function test_balance_keeps_failing_when_called_twice(): void
    {
        try {
            $this->service->balance('1234');
        } catch (AccountNotFoundException) {
        }

        $this->expectException(AccountNotFoundException::class);

        $this->service->balance('1234');
    }

    public function test_deposit_opens_an_account_that_does_not_exist(): void
    {
        $account = $this->service->deposit('100', 10);

        self::assertSame('100', $account->id);
        self::assertSame(10, $account->balance);

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame(10, $stored->balance);
    }

    public function test_deposit_adds_to_an_existing_account(): void
    {
        $this->service->deposit('100', 10);
        $account = $this->service->deposit('100', 10);

        self::assertSame(20, $account->balance);

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame(20, $stored->balance);
    }

    public function test_deposit_persists_every_operation(): void
    {
        $this->service->deposit('100', 10);
        $this->service->deposit('200', 7);
        $this->service->deposit('100', 5);

        self::assertSame(15, $this->service->balance('100'));
        self::assertSame(7, $this->service->balance('200'));
    }

    /**
     * A validação mora na Account e estoura antes do save, então um depósito
     * inválido não deixa uma conta zerada para trás.
     */
    public function test_deposit_with_an_invalid_amount_does_not_create_the_account(): void
    {
        try {
            $this->service->deposit('100', 0);
            self::fail('Expected InvalidAmountException.');
        } catch (InvalidAmountException) {
        }

        self::assertNull($this->repository->find('100'));
    }

    public function test_deposit_with_an_invalid_amount_keeps_an_existing_balance(): void
    {
        $this->service->deposit('100', 10);

        try {
            $this->service->deposit('100', -5);
            self::fail('Expected InvalidAmountException.');
        } catch (InvalidAmountException) {
        }

        self::assertSame(10, $this->service->balance('100'));
    }

    public function test_withdraw_subtracts_and_persists(): void
    {
        $this->service->deposit('100', 20);

        $account = $this->service->withdraw('100', 5);

        self::assertSame(15, $account->balance);

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame(15, $stored->balance);
    }

    /**
     * R13: ao contrário do depósito, o saque não abre conta. O passo 6 do
     * ipkiss depende de a conta 200 continuar inexistente depois disso.
     */
    public function test_withdraw_fails_for_an_unknown_account_without_creating_it(): void
    {
        try {
            $this->service->withdraw('200', 10);
            self::fail('Expected AccountNotFoundException.');
        } catch (AccountNotFoundException) {
        }

        self::assertNull($this->repository->find('200'));
    }

    public function test_withdraw_above_the_balance_leaves_the_account_untouched(): void
    {
        $this->service->deposit('100', 10);

        try {
            $this->service->withdraw('100', 11);
            self::fail('Expected InsufficientFundsException.');
        } catch (InsufficientFundsException) {
        }

        self::assertSame(10, $this->service->balance('100'));
    }

    /**
     * R16: sacar exatamente o saldo é permitido e a conta continua existindo
     * com 0. É o que o cenário 8 do ipkiss exige da origem da transferência.
     */
    public function test_withdrawing_the_entire_balance_leaves_the_account_at_zero(): void
    {
        $this->service->deposit('100', 15);

        $account = $this->service->withdraw('100', 15);

        self::assertSame(0, $account->balance);
        self::assertSame(0, $this->service->balance('100'));
        self::assertNotNull($this->repository->find('100'));
    }

    public function test_withdraw_with_an_invalid_amount_keeps_the_balance(): void
    {
        $this->service->deposit('100', 10);

        try {
            $this->service->withdraw('100', 0);
            self::fail('Expected InvalidAmountException.');
        } catch (InvalidAmountException) {
        }

        self::assertSame(10, $this->service->balance('100'));
    }

    /**
     * R23: a conta é procurada antes de qualquer checagem de saldo, então
     * conta inexistente (404) vence saldo insuficiente (400).
     */
    public function test_unknown_account_is_reported_before_insufficient_funds(): void
    {
        $this->expectException(AccountNotFoundException::class);

        $this->service->withdraw('200', 999);
    }

    public function test_transfer_moves_money_between_both_accounts(): void
    {
        $this->service->deposit('100', 20);
        $this->service->deposit('300', 5);

        $this->service->transfer('100', '300', 15);

        self::assertSame(5, $this->service->balance('100'));
        self::assertSame(20, $this->service->balance('300'));
    }

    public function test_transfer_returns_both_accounts_with_their_final_balances(): void
    {
        $this->service->deposit('100', 20);

        $result = $this->service->transfer('100', '300', 15);

        self::assertSame('100', $result['origin']->id);
        self::assertSame(5, $result['origin']->balance);
        self::assertSame('300', $result['destination']->id);
        self::assertSame(15, $result['destination']->balance);
    }

    public function test_transfer_opens_a_destination_that_does_not_exist(): void
    {
        $this->service->deposit('100', 20);

        $this->service->transfer('100', '300', 15);

        $destination = $this->repository->find('300');

        self::assertNotNull($destination);
        self::assertSame(15, $destination->balance);
    }

    public function test_transfer_from_an_unknown_origin_does_not_create_the_destination(): void
    {
        try {
            $this->service->transfer('200', '300', 15);
            self::fail('Expected AccountNotFoundException.');
        } catch (AccountNotFoundException) {
        }

        self::assertNull($this->repository->find('200'));
        self::assertNull($this->repository->find('300'));
    }

    public function test_transfer_above_the_balance_leaves_both_accounts_untouched(): void
    {
        $this->service->deposit('100', 10);
        $this->service->deposit('300', 5);

        try {
            $this->service->transfer('100', '300', 11);
            self::fail('Expected InsufficientFundsException.');
        } catch (InsufficientFundsException) {
        }

        self::assertSame(10, $this->service->balance('100'));
        self::assertSame(5, $this->service->balance('300'));
    }

    public function test_a_failed_transfer_does_not_create_the_destination(): void
    {
        $this->service->deposit('100', 10);

        try {
            $this->service->transfer('100', '300', 11);
            self::fail('Expected InsufficientFundsException.');
        } catch (InsufficientFundsException) {
        }

        self::assertNull($this->repository->find('300'));
    }

    public function test_transferring_the_entire_balance_leaves_the_origin_at_zero(): void
    {
        $this->service->deposit('100', 15);

        $result = $this->service->transfer('100', '300', 15);

        self::assertSame(0, $result['origin']->balance);
        self::assertSame(15, $result['destination']->balance);
        self::assertSame(0, $this->service->balance('100'));
        self::assertNotNull($this->repository->find('100'));
    }

    public function test_transfer_with_an_invalid_amount_moves_nothing(): void
    {
        $this->service->deposit('100', 10);

        try {
            $this->service->transfer('100', '300', 0);
            self::fail('Expected InvalidAmountException.');
        } catch (InvalidAmountException) {
        }

        self::assertSame(10, $this->service->balance('100'));
        self::assertNull($this->repository->find('300'));
    }

    public function test_unknown_origin_is_reported_before_insufficient_funds_on_transfer(): void
    {
        $this->expectException(AccountNotFoundException::class);

        $this->service->transfer('200', '300', 999);
    }

    public function test_reset_removes_every_account(): void
    {
        $this->service->deposit('100', 10);
        $this->service->deposit('200', 20);

        $this->service->reset();

        self::assertNull($this->repository->find('100'));
        self::assertNull($this->repository->find('200'));
    }

    public function test_balance_fails_again_after_reset(): void
    {
        $this->service->deposit('100', 10);
        $this->service->reset();

        $this->expectException(AccountNotFoundException::class);

        $this->service->balance('100');
    }
}
