<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * Payload fora do formato esperado: JSON inválido, type desconhecido, campo
 * obrigatório ausente, amount que não é inteiro positivo, origem igual ao
 * destino. Não estende DomainException porque não é regra de negócio: é a
 * borda HTTP recusando uma requisição que o domínio nunca chega a ver.
 */
final class InvalidRequestException extends InvalidArgumentException
{
}
