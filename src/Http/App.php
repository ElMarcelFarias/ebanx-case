<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Controllers\BalanceController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ResetController;
use App\Repositories\AccountRepository;
use App\Services\AccountService;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\Message\Response;
use Throwable;


final readonly class App
{
    private ResetController $reset;

    private BalanceController $balance;

    private EventController $event;

    private ErrorHandler $errorHandler;

    public function __construct(AccountRepository $repository)
    {
        $service = new AccountService($repository);

        $this->reset = new ResetController($service);
        $this->balance = new BalanceController($service);
        $this->event = new EventController($service);
        $this->errorHandler = new ErrorHandler();
    }

    public function __invoke(ServerRequestInterface $request): Response
    {
        try {
            // match compara com ===, e em arrays isso confere chaves, ordem e
            // tipos. Três rotas não justificam uma biblioteca de roteamento.
            return match ([$request->getMethod(), $request->getUri()->getPath()]) {
                ['POST', '/reset'] => $this->reset->handle(),
                ['GET', '/balance'] => $this->balance->handle($request),
                ['POST', '/event'] => $this->event->handle($request),

                default => Response::plaintext('0')->withStatus(404),
            };
        } catch (Throwable $exception) {
            return $this->errorHandler->handle($exception);
        }
    }
}
