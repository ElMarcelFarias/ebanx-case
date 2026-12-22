<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\App;
use App\Repositories\InMemoryAccountRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use React\Http\Message\ServerRequest;

final class AppTest extends TestCase
{
    private InMemoryAccountRepository $repository;

    private App $app;

    protected function setUp(): void
    {
        $this->repository = new InMemoryAccountRepository();
        $this->app = new App($this->repository);
    }

    public function test_reset_responds_ok(): void
    {
        $response = $this->get('POST', '/reset');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('OK', (string) $response->getBody());
    }

    public function test_reset_clears_every_account(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        $this->get('POST', '/reset');

        self::assertSame(404, $this->get('GET', '/balance?account_id=100')->getStatusCode());
    }

    public function test_balance_of_an_unknown_account_is_404_with_body_zero(): void
    {
        $response = $this->get('GET', '/balance?account_id=1234');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_balance_does_not_create_the_account(): void
    {
        $this->get('GET', '/balance?account_id=1234');

        self::assertNull($this->repository->find('1234'));
        self::assertSame(404, $this->get('GET', '/balance?account_id=1234')->getStatusCode());
    }

    public function test_balance_without_account_id_is_404_with_body_zero(): void
    {
        $response = $this->get('GET', '/balance');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_balance_responds_with_the_bare_number(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 20]);

        $response = $this->get('GET', '/balance?account_id=100');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('20', (string) $response->getBody());
    }

    public function test_deposit_creates_the_account_and_responds_201(): void
    {
        $response = $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"destination":{"id":"100","balance":10}}', (string) $response->getBody());
    }

    public function test_withdraw_responds_with_the_origin(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 20]);

        $response = $this->event(['type' => 'withdraw', 'origin' => '100', 'amount' => 5]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"origin":{"id":"100","balance":15}}', (string) $response->getBody());
    }

    public function test_withdraw_from_an_unknown_account_is_404_with_body_zero(): void
    {
        $response = $this->event(['type' => 'withdraw', 'origin' => '200', 'amount' => 10]);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
        self::assertNull($this->repository->find('200'));
    }

    public function test_transfer_responds_with_both_accounts(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 15]);

        $response = $this->event([
            'type' => 'transfer',
            'origin' => '100',
            'destination' => '300',
            'amount' => 15,
        ]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(
            '{"origin":{"id":"100","balance":0},"destination":{"id":"300","balance":15}}',
            (string) $response->getBody(),
        );
    }

    public function test_transfer_from_an_unknown_origin_creates_nothing(): void
    {
        $response = $this->event([
            'type' => 'transfer',
            'origin' => '200',
            'destination' => '300',
            'amount' => 15,
        ]);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
        self::assertNull($this->repository->find('300'));
    }

    public function test_insufficient_funds_is_400_and_changes_nothing(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        $response = $this->event(['type' => 'withdraw', 'origin' => '100', 'amount' => 11]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
        self::assertSame('10', (string) $this->get('GET', '/balance?account_id=100')->getBody());
    }

    public function test_an_invalid_payload_is_400_with_body_zero(): void
    {
        $response = $this->event(['type' => 'refund', 'destination' => '100', 'amount' => 10]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    public function test_broken_json_is_400_with_body_zero(): void
    {
        $response = $this->app->__invoke(
            new ServerRequest('POST', '/event', [], '{"type":"deposit",'),
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('0', (string) $response->getBody());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownRoutes(): array
    {
        return [
            'rota inexistente' => ['GET', '/'],
            'rota inventada' => ['POST', '/transfer'],
            'balance por POST' => ['POST', '/balance'],
            'reset por GET' => ['GET', '/reset'],
            'event por GET' => ['GET', '/event'],
        ];
    }

    #[DataProvider('unknownRoutes')]
    public function test_unknown_routes_respond_404(string $method, string $path): void
    {
        self::assertSame(404, $this->get($method, $path)->getStatusCode());
    }

    public function test_the_docs_page_is_served(): void
    {
        $response = $this->get('GET', '/docs');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('/openapi.yaml', (string) $response->getBody());
    }

    public function test_the_openapi_spec_is_served(): void
    {
        $response = $this->get('GET', '/openapi.yaml');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/yaml', $response->getHeaderLine('Content-Type'));
        self::assertStringStartsWith('openapi:', (string) $response->getBody());
    }

    /**
     * A documentação é só leitura de arquivo: não pode alterar o estado nem
     * interferir no contrato.
     */
    public function test_the_docs_routes_do_not_touch_the_state(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        $this->get('GET', '/docs');
        $this->get('GET', '/openapi.yaml');

        self::assertSame('10', (string) $this->get('GET', '/balance?account_id=100')->getBody());
    }

    public function test_the_ipkiss_scenario(): void
    {
        self::assertSame('OK', (string) $this->get('POST', '/reset')->getBody());

        self::assertSame(404, $this->get('GET', '/balance?account_id=1234')->getStatusCode());

        self::assertSame(
            '{"destination":{"id":"100","balance":10}}',
            (string) $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10])->getBody(),
        );

        self::assertSame(
            '{"destination":{"id":"100","balance":20}}',
            (string) $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10])->getBody(),
        );

        self::assertSame('20', (string) $this->get('GET', '/balance?account_id=100')->getBody());

        self::assertSame(
            404,
            $this->event(['type' => 'withdraw', 'origin' => '200', 'amount' => 10])->getStatusCode(),
        );

        self::assertSame(
            '{"origin":{"id":"100","balance":15}}',
            (string) $this->event(['type' => 'withdraw', 'origin' => '100', 'amount' => 5])->getBody(),
        );

        self::assertSame(
            '{"origin":{"id":"100","balance":0},"destination":{"id":"300","balance":15}}',
            (string) $this->event([
                'type' => 'transfer',
                'origin' => '100',
                'amount' => 15,
                'destination' => '300',
            ])->getBody(),
        );

        self::assertSame(
            404,
            $this->event([
                'type' => 'transfer',
                'origin' => '200',
                'amount' => 15,
                'destination' => '300',
            ])->getStatusCode(),
        );
    }

    private function get(string $method, string $path): ResponseInterface
    {
        return $this->app->__invoke(new ServerRequest($method, $path));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function event(array $payload): ResponseInterface
    {
        return $this->app->__invoke(
            new ServerRequest('POST', '/event', [], json_encode($payload, JSON_THROW_ON_ERROR)),
        );
    }
}
