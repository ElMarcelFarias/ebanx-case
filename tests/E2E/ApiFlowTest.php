<?php

declare(strict_types=1);

namespace Tests\E2E;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A API exercitada por HTTP de verdade, contra o public/server.php rodando
 * em outro processo.
 *
 * O AppTest já cobre as mesmas regras chamando o App como objeto. O que só
 * este teste prova é o que fica de fora dali: o servidor sobe, escuta na
 * porta vinda do ambiente, o ReactPHP decodifica a requisição, e o estado
 * em memória sobrevive de uma requisição para a outra — que é a razão de
 * existir o processo persistente (D2).
 */
final class ApiFlowTest extends TestCase
{
    /** @var resource|null */
    private static $process = null;

    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        self::$port = self::freePort();

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];

        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/public/server.php'],
            $descriptors,
            $pipes,
            null,
            ['PORT' => (string) self::$port],
        );

        if ($process === false) {
            throw new RuntimeException('Could not start the server process.');
        }

        self::$process = $process;

        self::waitForServer();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$process === null) {
            return;
        }

        proc_terminate(self::$process);
        proc_close(self::$process);

        self::$process = null;
    }

    protected function setUp(): void
    {
        // O servidor é o mesmo para todos os testes da classe, então cada um
        // começa do zero. Que isso funcione já é o primeiro cenário do ipkiss.
        $this->request('POST', '/reset');
    }

    /**
     * Os 9 passos da suíte do ipkiss, nesta ordem e no mesmo processo.
     */
    public function test_the_ipkiss_scenario(): void
    {
        $reset = $this->request('POST', '/reset');
        self::assertSame(200, $reset['status']);
        self::assertSame('OK', $reset['body']);

        $unknown = $this->request('GET', '/balance?account_id=1234');
        self::assertSame(404, $unknown['status']);
        self::assertSame('0', $unknown['body']);

        $first = $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);
        self::assertSame(201, $first['status']);
        self::assertSame('{"destination":{"id":"100","balance":10}}', $first['body']);

        $second = $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);
        self::assertSame(201, $second['status']);
        self::assertSame('{"destination":{"id":"100","balance":20}}', $second['body']);

        $balance = $this->request('GET', '/balance?account_id=100');
        self::assertSame(200, $balance['status']);
        self::assertSame('20', $balance['body']);

        $unknownOrigin = $this->event(['type' => 'withdraw', 'origin' => '200', 'amount' => 10]);
        self::assertSame(404, $unknownOrigin['status']);
        self::assertSame('0', $unknownOrigin['body']);

        $withdraw = $this->event(['type' => 'withdraw', 'origin' => '100', 'amount' => 5]);
        self::assertSame(201, $withdraw['status']);
        self::assertSame('{"origin":{"id":"100","balance":15}}', $withdraw['body']);

        $transfer = $this->event([
            'type' => 'transfer',
            'origin' => '100',
            'amount' => 15,
            'destination' => '300',
        ]);
        self::assertSame(201, $transfer['status']);
        self::assertSame(
            '{"origin":{"id":"100","balance":0},"destination":{"id":"300","balance":15}}',
            $transfer['body'],
        );

        $transferFromUnknown = $this->event([
            'type' => 'transfer',
            'origin' => '200',
            'amount' => 15,
            'destination' => '300',
        ]);
        self::assertSame(404, $transferFromUnknown['status']);
        self::assertSame('0', $transferFromUnknown['body']);
    }

    /**
     * O que nenhum teste unitário consegue provar: o saldo depositado numa
     * requisição continua lá na requisição seguinte, porque o processo é o
     * mesmo (D2).
     */
    public function test_state_survives_across_requests(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 7]);

        self::assertSame('17', $this->request('GET', '/balance?account_id=100')['body']);
    }

    /**
     * R8, o bug crítico: a consulta que falhou não cria a conta, e o saque
     * seguinte continua recebendo 404 em vez de 400 por saldo zero.
     */
    public function test_a_failed_balance_does_not_create_the_account(): void
    {
        $first = $this->request('GET', '/balance?account_id=1234');
        $second = $this->request('GET', '/balance?account_id=1234');

        self::assertSame(404, $first['status']);
        self::assertSame(404, $second['status']);

        $withdraw = $this->event(['type' => 'withdraw', 'origin' => '1234', 'amount' => 1]);

        self::assertSame(404, $withdraw['status']);
    }

    /**
     * R20: saldo insuficiente não move nada e não deixa o destino criado.
     */
    public function test_a_failed_transfer_changes_nothing(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        $transfer = $this->event([
            'type' => 'transfer',
            'origin' => '100',
            'destination' => '300',
            'amount' => 11,
        ]);

        self::assertSame(400, $transfer['status']);
        self::assertSame('0', $transfer['body']);
        self::assertSame('10', $this->request('GET', '/balance?account_id=100')['body']);
        self::assertSame(404, $this->request('GET', '/balance?account_id=300')['status']);
    }

    public function test_reset_clears_the_state(): void
    {
        $this->event(['type' => 'deposit', 'destination' => '100', 'amount' => 10]);

        self::assertSame('OK', $this->request('POST', '/reset')['body']);
        self::assertSame(404, $this->request('GET', '/balance?account_id=100')['status']);
    }

    /**
     * Todos viram 400 com corpo "0": um único formato de erro para payload
     * malformado (R24 a R27).
     *
     * @return array<string, array{string}>
     */
    public static function invalidRequests(): array
    {
        return [
            'JSON quebrado' => ['{"type":"deposit",'],
            'corpo vazio' => [''],
            'type desconhecido' => ['{"type":"refund","destination":"100","amount":10}'],
            'amount zero' => ['{"type":"deposit","destination":"100","amount":0}'],
            'amount decimal' => ['{"type":"deposit","destination":"100","amount":10.5}'],
            'amount string' => ['{"type":"deposit","destination":"100","amount":"10"}'],
            'destination ausente' => ['{"type":"deposit","amount":10}'],
            'origem igual ao destino' => [
                '{"type":"transfer","origin":"100","destination":"100","amount":10}',
            ],
        ];
    }

    #[DataProvider('invalidRequests')]
    public function test_invalid_requests_are_rejected(string $body): void
    {
        $response = $this->request('POST', '/event', $body);

        self::assertSame(400, $response['status']);
        self::assertSame('0', $response['body']);
    }

    public function test_unknown_routes_respond_404(): void
    {
        self::assertSame(404, $this->request('GET', '/')['status']);
        self::assertSame(404, $this->request('GET', '/event')['status']);
        self::assertSame(404, $this->request('POST', '/balance')['status']);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{status: int, body: string}
     */
    private function event(array $payload): array
    {
        return $this->request('POST', '/event', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{status: int, body: string}
     */
    private function request(string $method, string $path, ?string $body = null): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => "Content-Type: application/json\r\n",
                'content' => $body ?? '',
                'timeout' => 5,
                // Sem isso o PHP devolve false e emite warning em 4xx, e o
                // teste perderia justamente os casos de erro.
                'ignore_errors' => true,
            ],
        ]);

        $responseBody = @file_get_contents(self::url($path), false, $context);

        if ($responseBody === false) {
            throw new RuntimeException(sprintf('Request to %s %s failed.', $method, $path));
        }

        return [
            // Variável mágica que o PHP preenche com os headers da resposta.
            'status' => self::statusFrom($http_response_header),
            'body' => $responseBody,
        ];
    }

    /**
     * @param array<int, string> $headers
     */
    private static function statusFrom(array $headers): int
    {
        $statusLine = $headers[0] ?? '';

        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $statusLine, $matches) !== 1) {
            throw new RuntimeException(sprintf('Could not read the status from "%s".', $statusLine));
        }

        return (int) $matches[1];
    }

    private static function url(string $path): string
    {
        return sprintf('http://127.0.0.1:%d%s', self::$port, $path);
    }

    /**
     * Deixa o sistema operacional escolher uma porta livre, para o teste não
     * brigar com um servidor que já esteja rodando.
     */
    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        if ($socket === false) {
            throw new RuntimeException(sprintf('Could not open a socket: %s (%d).', $errstr, $errno));
        }

        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        if ($name === false) {
            throw new RuntimeException('Could not read the socket address.');
        }

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    private static function waitForServer(): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        throw new RuntimeException('The server did not start listening in time.');
    }
}
