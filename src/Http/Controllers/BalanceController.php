<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AccountNotFoundException;
use App\Services\AccountService;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\Message\Response;

final readonly class BalanceController
{
    public function __construct(
        private AccountService $service,
    ) {}

    public function handle(ServerRequestInterface $request): Response
    {
        $balance = $this->service->balance($this->accountId($request));

        return Response::plaintext((string) $balance);
    }

    private function accountId(ServerRequestInterface $request): string
    {
        /** @var mixed $value */
        $value = $request->getQueryParams()['account_id'] ?? null;

        if (! is_string($value) || $value === '') {
            throw new AccountNotFoundException(is_string($value) ? $value : '');
        }

        return $value;
    }
}
