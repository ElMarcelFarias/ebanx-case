<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use React\Http\Message\Response;
use RuntimeException;

/**
 * Documentação interativa: serve o openapi.yaml e uma página do Swagger UI
 * apontada para ele.
 *
 * Não faz parte do contrato do desafio — existe só para facilitar explorar as
 * rotas sem montar curl na mão. Por isso não toca no AccountService nem
 * conhece qualquer regra de negócio: é um leitor de arquivo.
 */
final readonly class DocsController
{
    private const string PAGE = <<<'HTML'
        <!DOCTYPE html>
        <html lang="pt-BR">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>API de contas em memória</title>
            <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
        </head>
        <body>
            <div id="swagger"></div>
            <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
            <script>
                window.ui = SwaggerUIBundle({
                    url: '/openapi.yaml',
                    dom_id: '#swagger',
                    tryItOutEnabled: true,
                });
            </script>
        </body>
        </html>
        HTML;

    public function __construct(
        private string $specPath,
    ) {}

    public function page(): Response
    {
        return Response::html(self::PAGE);
    }

    public function spec(): Response
    {
        $spec = @file_get_contents($this->specPath);

        if ($spec === false) {
            throw new RuntimeException(sprintf('Could not read %s.', $this->specPath));
        }

        return new Response(200, ['Content-Type' => 'application/yaml'], $spec);
    }
}
