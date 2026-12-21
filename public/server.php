<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Psr\Http\Message\ServerRequestInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

$port = getenv('PORT') ?: '8080';

$http = new HttpServer(
    static fn (ServerRequestInterface $request): Response => Response::plaintext('OK'),
);

$http->listen(new SocketServer('0.0.0.0:' . $port));
