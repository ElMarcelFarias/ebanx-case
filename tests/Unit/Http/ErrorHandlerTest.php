<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\InvalidRequestException;
use App\Http\ErrorHandler;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ErrorHandlerTest extends TestCase
{
    private ErrorHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new ErrorHandler();
    }

    public function test_an_unknown_account_becomes_404_with_body_zero(): void
    {
        $response = $this->handler->handle(new AccountNotFoundException('100'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_insufficient_funds_becomes_400_with_body_zero(): void
    {
        $response = $this->handler->handle(new InsufficientFundsException('100', 10, 20));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_an_invalid_amount_becomes_400_with_body_zero(): void
    {
        $response = $this->handler->handle(new InvalidAmountException(0));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_an_invalid_request_becomes_400_with_body_zero(): void
    {
        $response = $this->handler->handle(new InvalidRequestException('broken payload'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_an_unexpected_error_becomes_500(): void
    {
        $response = $this->handler->handle(new RuntimeException('boom'));

        self::assertSame(500, $response->getStatusCode());
    }

    public function test_the_exception_message_never_leaks_into_the_body(): void
    {
        $response = $this->handler->handle(new AccountNotFoundException('100'));

        self::assertStringNotContainsString('Account', (string) $response->getBody());
    }
}
