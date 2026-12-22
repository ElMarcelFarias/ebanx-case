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

    /**
     * O oposto do depósito: tirar dinheiro de uma conta inexistente é erro,
     * e a conta não é criada. A checagem de saldo fica na Account e acontece
     * depois da busca, então conta inexistente (404) vem antes de saldo
     * insuficiente (400).
     */
    public function withdraw(string $id, int $amount): Account
    {
        $account = $this->repository->find($id)
            ?? throw new AccountNotFoundException($id);

        $updated = $account->withdraw($amount);

        $this->repository->save($updated);

        return $updated;
    }

    /**
     * Saque na origem + depósito no destino, com a mesma assimetria das duas
     * operações: a origem precisa existir, o destino é aberto se não existir.
     *
     * A atomicidade não vem de rollback: os dois save() acontecem depois dos
     * dois cálculos. Se o withdraw estourar, o fluxo nunca chega a gravar, e
     * como a Account é imutável não há nada parcialmente alterado.
     *
     * Pela mesma razão, uma origem inexistente não deixa o destino criado
     * Account::open() só devolve um objeto, e quem cria a conta de
     * fato é o save() lá embaixo, que nunca é alcançado.
     *
     * @return array{origin: Account, destination: Account}
     */
    public function transfer(string $originId, string $destinationId, int $amount): array
    {
        $origin = $this->repository->find($originId)
            ?? throw new AccountNotFoundException($originId);

        $destination = $this->repository->find($destinationId)
            ?? Account::open($destinationId);

        $updatedOrigin = $origin->withdraw($amount);
        $updatedDestination = $destination->deposit($amount);

        $this->repository->save($updatedOrigin);
        $this->repository->save($updatedDestination);

        return ['origin' => $updatedOrigin, 'destination' => $updatedDestination];
    }

    public function reset(): void
    {
        $this->repository->reset();
    }
}
