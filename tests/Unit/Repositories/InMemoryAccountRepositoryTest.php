<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Entities\Account;
use App\Repositories\InMemoryAccountRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryAccountRepositoryTest extends TestCase
{
    private InMemoryAccountRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryAccountRepository();
    }

    public function test_find_returns_null_for_an_unknown_account(): void
    {
        self::assertNull($this->repository->find('100'));
    }

    public function test_save_stores_the_account(): void
    {
        $this->repository->save(Account::open('100')->deposit(10));

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame('100', $stored->id);
        self::assertSame(10, $stored->balance);
    }

    public function test_save_overwrites_the_account_with_the_same_id(): void
    {
        $this->repository->save(Account::open('100')->deposit(10));
        $this->repository->save(Account::open('100')->deposit(50));

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame(50, $stored->balance);
    }

    public function test_accounts_are_kept_apart_by_id(): void
    {
        $this->repository->save(Account::open('100')->deposit(10));
        $this->repository->save(Account::open('200')->deposit(20));

        $first = $this->repository->find('100');
        $second = $this->repository->find('200');

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame(10, $first->balance);
        self::assertSame(20, $second->balance);
    }

    public function test_reset_removes_every_account(): void
    {
        $this->repository->save(Account::open('100')->deposit(10));
        $this->repository->save(Account::open('200')->deposit(20));

        $this->repository->reset();

        self::assertNull($this->repository->find('100'));
        self::assertNull($this->repository->find('200'));
    }

    public function test_reset_is_idempotent_on_an_empty_repository(): void
    {
        $this->repository->reset();
        $this->repository->reset();

        self::assertNull($this->repository->find('100'));
    }

    /**
     * O store é o único lugar que muda. Guardar a versão nova de uma conta
     * não altera a instância anterior, que continua válida na memória de quem
     * a segurava — é o que torna a transferência atômica por construção.
     */
    public function test_saving_an_updated_account_leaves_the_previous_instance_untouched(): void
    {
        $original = Account::open('100')->deposit(10);
        $this->repository->save($original);

        $this->repository->save($original->deposit(5));

        $stored = $this->repository->find('100');

        self::assertNotNull($stored);
        self::assertSame(15, $stored->balance);
        self::assertSame(10, $original->balance);
    }
}
