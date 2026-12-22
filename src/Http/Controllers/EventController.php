<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\EventType;
use App\Http\Requests\EventRequest;
use App\Services\AccountService;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\Message\Response;

final readonly class EventController
{
    public function __construct(
        private AccountService $service,
    ) {}

    public function handle(ServerRequestInterface $request): Response
    {
        $event = EventRequest::fromJson((string) $request->getBody());

        $payload = match ($event->type) {
            EventType::Deposit => [
                'destination' => $this->service
                    ->deposit($event->destinationId(), $event->amount)
                    ->toArray(),
            ],
            EventType::Withdraw => [
                'origin' => $this->service
                    ->withdraw($event->originId(), $event->amount)
                    ->toArray(),
            ],
            EventType::Transfer => $this->transfer($event),
        };

        return $this->created($payload);
    }

    /**
     * @return array{origin: array{id: string, balance: int}, destination: array{id: string, balance: int}}
     */
    private function transfer(EventRequest $event): array
    {
        $result = $this->service->transfer(
            $event->originId(),
            $event->destinationId(),
            $event->amount,
        );

        return [
            'origin' => $result['origin']->toArray(),
            'destination' => $result['destination']->toArray(),
        ];
    }

    /**
     * json_encode direto, e não Response::json(), porque o helper do ReactPHP
     * indenta o JSON e acrescenta uma quebra de linha.
     *
     * @param array<string, array{id: string, balance: int}> $payload
     */
    private function created(array $payload): Response
    {
        return new Response(
            201,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }
}
