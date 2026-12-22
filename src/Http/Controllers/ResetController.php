<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AccountService;
use React\Http\Message\Response;

final readonly class ResetController
{
    public function __construct(
        private AccountService $service,
    ) {}

    public function handle(): Response
    {
        $this->service->reset();

        return Response::plaintext('OK');
    }
}
