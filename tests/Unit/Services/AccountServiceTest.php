<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\AccountNotFoundException;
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
