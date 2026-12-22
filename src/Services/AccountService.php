<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Account;
use App\Exceptions\AccountNotFoundException;
use App\Repositories\AccountRepository;

final readonly class AccountService
{
    public function __construct(
        private AccountRepository $repository,
    ) {}

    /**
     * Só lê. Conta inexistente é erro, nunca uma conta criada na hora.
     */
    public function balance(string $id): int
    {
        $account = $this->repository->find($id)
            ?? throw new AccountNotFoundException($id);

        return $account->balance;
    }

    /**
     * Conta inexistente é aberta na hora: receber dinheiro cria a conta.
     * Se o valor for inválido, a exceção estoura antes do save e nada é criado.
     */
    public function deposit(string $id, int $amount): Account
    {
        $account = $this->repository->find($id) ?? Account::open($id);

        $updated = $account->deposit($amount);

        $this->repository->save($updated);

        return $updated;
    }

    public function reset(): void
    {
        $this->repository->reset();
    }
}
