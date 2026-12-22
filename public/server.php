<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Http\App;
use App\Repositories\InMemoryAccountRepository;
use React\Http\HttpServer;
use React\Socket\SocketServer;

$port = getenv('PORT') ?: '8080';


$app = new App(new InMemoryAccountRepository());

$http = new HttpServer($app);

$http->listen(new SocketServer('0.0.0.0:' . $port));
