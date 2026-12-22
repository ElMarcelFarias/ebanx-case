<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\EventType;
use App\Exceptions\InvalidRequestException;
use JsonException;

/**
 * Formato da requisição de POST /event.
 *
 * Tudo o que é validação de formato mora aqui, na borda: assim o service
 * recebe escalares já confiáveis e nunca precisa perguntar se o payload fazia
 * sentido. Qualquer problema vira InvalidRequestException, que o ErrorHandler
 * traduz para 400.
 */
final readonly class EventRequest
{
    private function __construct(
        public EventType $type,
        public ?string $origin,
        public ?string $destination,
        public int $amount,
    ) {}

    public function originId(): string
    {
        return $this->origin
            ?? throw new InvalidRequestException('Field "origin" is required.');
    }

    public function destinationId(): string
    {
        return $this->destination
            ?? throw new InvalidRequestException('Field "destination" is required.');
    }

    public static function fromJson(string $body): self
    {
        try {
            /** @var mixed $payload */
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidRequestException('Request body is not valid JSON.');
        }

        if (! is_array($payload)) {
            throw new InvalidRequestException('Request body must be a JSON object.');
        }

        return self::fromArray($payload);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $type = self::type($payload);
        $amount = self::amount($payload);

        $origin = $type === EventType::Deposit
            ? null
            : self::accountId($payload, 'origin');

        $destination = $type === EventType::Withdraw
            ? null
            : self::accountId($payload, 'destination');

        if ($type === EventType::Transfer && $origin === $destination) {
            throw new InvalidRequestException('Origin and destination must be different.');
        }

        return new self($type, $origin, $destination, $amount);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function type(array $payload): EventType
    {
        /** @var mixed $value */
        $value = $payload['type'] ?? null;

        if (! is_string($value)) {
            throw new InvalidRequestException('Field "type" is required and must be a string.');
        }

        return EventType::tryFrom($value)
            ?? throw new InvalidRequestException(sprintf('Unknown event type "%s".', $value));
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function amount(array $payload): int
    {
        /** @var mixed $value */
        $value = $payload['amount'] ?? null;

        if (! is_int($value)) {
            throw new InvalidRequestException('Field "amount" is required and must be an integer.');
        }

        if ($value <= 0) {
            throw new InvalidRequestException('Field "amount" must be greater than zero.');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function accountId(array $payload, string $field): string
    {
        /** @var mixed $value */
        $value = $payload[$field] ?? null;

        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || $value === '') {
            throw new InvalidRequestException(sprintf('Field "%s" is required.', $field));
        }

        return $value;
    }
}
