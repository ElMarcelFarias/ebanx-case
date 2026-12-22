<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\InvalidRequestException;
use React\Http\Message\Response;
use Throwable;

/**
 * Único ponto do sistema que conhece status HTTP.
 *
 * Nenhuma exceção do domínio carrega código de status: é aqui que elas viram
 * resposta. Trocar o transporte (CLI, fila, gRPC) não tocaria em Entities,
 * Services nem Repositories.
 */
final class ErrorHandler
{
    public function handle(Throwable $exception): Response
    {
        $status = match (true) {
            $exception instanceof AccountNotFoundException => 404,
            $exception instanceof InsufficientFundsException,
            $exception instanceof InvalidAmountException,
            $exception instanceof InvalidRequestException => 400,
            default => 500,
        };

        return Response::plaintext($status === 500 ? '' : '0')
            ->withStatus($status);
    }
}
