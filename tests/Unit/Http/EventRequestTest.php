<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Enums\EventType;
use App\Exceptions\InvalidRequestException;
use App\Http\Requests\EventRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventRequestTest extends TestCase
{
    public function test_it_parses_a_deposit(): void
    {
        $event = EventRequest::fromArray([
            'type' => 'deposit',
            'destination' => '100',
            'amount' => 10,
        ]);

        self::assertSame(EventType::Deposit, $event->type);
        self::assertSame('100', $event->destination);
        self::assertSame(10, $event->amount);
        self::assertNull($event->origin);
    }

    public function test_it_parses_a_withdraw(): void
    {
        $event = EventRequest::fromArray([
            'type' => 'withdraw',
            'origin' => '100',
            'amount' => 5,
        ]);

        self::assertSame(EventType::Withdraw, $event->type);
        self::assertSame('100', $event->origin);
        self::assertNull($event->destination);
    }

    public function test_it_parses_a_transfer(): void
    {
        $event = EventRequest::fromArray([
            'type' => 'transfer',
            'origin' => '100',
            'destination' => '300',
            'amount' => 15,
        ]);

        self::assertSame(EventType::Transfer, $event->type);
        self::assertSame('100', $event->origin);
        self::assertSame('300', $event->destination);
    }

    public function test_numeric_ids_are_normalised_to_strings(): void
    {
        $event = EventRequest::fromArray([
            'type' => 'transfer',
            'origin' => 100,
            'destination' => 300,
            'amount' => 15,
        ]);

        self::assertSame('100', $event->origin);
        self::assertSame('300', $event->destination);
    }

    public function test_it_parses_json(): void
    {
        $event = EventRequest::fromJson('{"type":"deposit","destination":"100","amount":10}');

        self::assertSame(EventType::Deposit, $event->type);
        self::assertSame('100', $event->destination);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'JSON quebrado' => ['{"type":"deposit",'],
            'corpo vazio' => [''],
            'JSON que não é objeto' => ['"deposit"'],
            'lista em vez de objeto' => ['[1,2,3]'],
            'null' => ['null'],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function test_it_rejects_a_body_that_is_not_a_json_object(string $body): void
    {
        $this->expectException(InvalidRequestException::class);

        EventRequest::fromJson($body);
    }

    /**
     * @return array<string, array{array<array-key, mixed>}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'type ausente' => [['destination' => '100', 'amount' => 10]],
            'type desconhecido' => [['type' => 'refund', 'destination' => '100', 'amount' => 10]],
            'type não é string' => [['type' => 1, 'destination' => '100', 'amount' => 10]],

            'amount ausente' => [['type' => 'deposit', 'destination' => '100']],
            'amount zero' => [['type' => 'deposit', 'destination' => '100', 'amount' => 0]],
            'amount negativo' => [['type' => 'deposit', 'destination' => '100', 'amount' => -5]],
            'amount decimal' => [['type' => 'deposit', 'destination' => '100', 'amount' => 10.5]],
            'amount inteiro em float' => [['type' => 'deposit', 'destination' => '100', 'amount' => 10.0]],
            'amount string' => [['type' => 'deposit', 'destination' => '100', 'amount' => '10']],
            'amount null' => [['type' => 'deposit', 'destination' => '100', 'amount' => null]],

            'deposit sem destination' => [['type' => 'deposit', 'amount' => 10]],
            'deposit com destination vazio' => [['type' => 'deposit', 'destination' => '', 'amount' => 10]],
            'withdraw sem origin' => [['type' => 'withdraw', 'amount' => 10]],
            'transfer sem origin' => [['type' => 'transfer', 'destination' => '300', 'amount' => 10]],
            'transfer sem destination' => [['type' => 'transfer', 'origin' => '100', 'amount' => 10]],

            'transfer para a própria conta' => [
                ['type' => 'transfer', 'origin' => '100', 'destination' => '100', 'amount' => 10],
            ],
            'transfer para a própria conta com id numérico' => [
                ['type' => 'transfer', 'origin' => 100, 'destination' => '100', 'amount' => 10],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_it_rejects_an_invalid_payload(array $payload): void
    {
        $this->expectException(InvalidRequestException::class);

        EventRequest::fromArray($payload);
    }

    public function test_fields_that_do_not_belong_to_the_type_are_ignored(): void
    {
        $event = EventRequest::fromArray([
            'type' => 'deposit',
            'origin' => '999',
            'destination' => '100',
            'amount' => 10,
        ]);

        self::assertNull($event->origin);
        self::assertSame('100', $event->destination);
    }
}
