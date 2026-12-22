# API de contas em memória

API HTTP para depósito, saque e transferência entre contas, com estado mantido
**em memória**. Feita em PHP 8.3 sobre [ReactPHP](https://reactphp.org/), sem
framework e sem banco de dados.

- **Testes:** 118 (104 unitários + 14 end-to-end)
- **Análise estática:** PHPStan no nível `max`

---

## Como rodar

Só é preciso ter Docker. O projeto não exige PHP nem Composer instalados na
máquina.

```bash
docker compose up --build
```

A API sobe em `http://localhost:8080`. Para publicar em outra porta da máquina:

```bash
PORT=9090 docker compose up --build
```

O servidor também lê `PORT` do ambiente dentro do container, que é como as
plataformas de deploy informam em qual porta escutar.

Teste rápido:

```bash
curl -X POST localhost:8080/reset
curl -X POST localhost:8080/event \
  -H 'Content-Type: application/json' \
  -d '{"type":"deposit","destination":"100","amount":10}'
curl "localhost:8080/balance?account_id=100"
```

## Documentação interativa

Com a API no ar, `http://localhost:8080/docs` abre a especificação OpenAPI no
Swagger UI, com exemplos prontos para as três operações e o botão **Try it
out** para disparar as requisições do próprio navegador.

O arquivo é o [`openapi.yaml`](openapi.yaml) da raiz, servido também em
`/openapi.yaml` — dá para importar em Insomnia, Postman ou Bruno sem subir o
servidor.

Duas rotas de leitura (`GET /docs` e `GET /openapi.yaml`) foram acrescentadas
para isso. Elas não fazem parte do contrato do desafio e não tocam no estado:
o controller que as atende só lê arquivo e não conhece o `AccountService`.
A página carrega o Swagger UI de uma CDN, então precisa de internet; a API em
si funciona offline.

## Como testar

```bash
docker compose run --rm app vendor/bin/phpunit                  # tudo
docker compose run --rm app vendor/bin/phpunit --testsuite unit # só unitários
docker compose run --rm app vendor/bin/phpunit --testsuite e2e  # só end-to-end
docker compose run --rm app vendor/bin/phpstan analyse          # análise estática
```

O e2e sobe o servidor num processo próprio, numa porta livre escolhida pelo
sistema, e conversa com ele por HTTP de verdade — inclusive com o servidor de
desenvolvimento rodando em paralelo.

---

## Contrato

Todo erro responde com o corpo `0`. O `id` da conta é sempre string na
resposta, mesmo quando chega como número.

### `POST /reset`

Apaga todas as contas. É idempotente.

```
200  OK
```

### `GET /balance?account_id={id}`

```
200  20            conta existe (o corpo é só o número)
404  0             conta não existe, ou account_id ausente
```

Esta rota **nunca** altera estado: consultar uma conta inexistente não a cria.

### `POST /event`

| Tipo | Corpo | Resposta |
|---|---|---|
| deposit | `{"type":"deposit","destination":"100","amount":10}` | `201` `{"destination":{"id":"100","balance":10}}` |
| withdraw | `{"type":"withdraw","origin":"100","amount":5}` | `201` `{"origin":{"id":"100","balance":15}}` |
| transfer | `{"type":"transfer","origin":"100","destination":"300","amount":15}` | `201` `{"origin":{...},"destination":{...}}` |

Quem recebe dinheiro tem a conta aberta na hora; quem envia precisa existir:

| Situação | Resposta |
|---|---|
| depósito ou transferência para conta inexistente | conta criada, `201` |
| saque ou transferência de conta inexistente | `404` `0`, nada é criado |
| saldo insuficiente | `400` `0`, nenhum saldo muda |
| sacar exatamente o saldo | permitido, a conta fica com `0` |
| `amount` ausente, zero, negativo, decimal ou string | `400` `0` |
| `type` inválido, campo obrigatório ausente, JSON inválido | `400` `0` |
| origem igual ao destino | `400` `0` |
| rota ou método desconhecido | `404` `0` |

A ordem das validações é: formato do payload (400) → origem existe (404) →
saldo (400). Assim, transferir de uma conta inexistente responde 404 mesmo que
o valor também seja alto demais.

---

## Como está organizado

```
public/server.php                       monta as dependências e sobe o servidor
src/
  Entities/Account.php                  a conta e a regra de saldo
  Enums/EventType.php                   deposit | withdraw | transfer
  Exceptions/                           erros de negócio e de requisição
  Repositories/AccountRepository.php    interface
  Repositories/InMemoryAccountRepository.php
  Services/AccountService.php           balance, deposit, withdraw, transfer, reset
  Http/App.php                          roteamento e captura de exceções
  Http/ErrorHandler.php                 exceção → status HTTP
  Http/Requests/EventRequest.php        validação do payload
  Http/Controllers/                     uma classe por rota
openapi.yaml                            especificação servida em /docs
tests/Unit/                             entidade, repositório, service e HTTP
tests/E2E/ApiFlowTest.php               a API por HTTP real
```

A dependência aponta sempre para dentro: o `Http` conhece o `Services`, que
conhece as `Entities` e a interface do repositório. Nenhuma classe de domínio
sabe o que é um status HTTP.

---

## Decisões

**ReactPHP, e não PHP tradicional.** O estado precisa sobreviver entre
requisições. No modelo clássico do PHP cada requisição é um processo novo, o
que obrigaria a persistir em arquivo ou a usar uma extensão como APCu — ambos
contradizem "em memória". O ReactPHP mantém um processo único e persistente,
então um `array` basta. Também é o que torna a concorrência um não-problema:
o laço de eventos é single-threaded e o código é síncrono, logo duas
transferências nunca se intercalam.

**`Account` imutável.** `deposit()` e `withdraw()` não alteram a conta: devolvem
uma nova instância. O estado só muda quando o repositório grava. É o que torna
a transferência atômica sem `try/catch` nem rollback:

```php
$updatedOrigin = $origin->withdraw($amount);        // estoura aqui se faltar saldo
$updatedDestination = $destination->deposit($amount);

$this->repository->save($updatedOrigin);            // só chega aqui se tudo deu certo
$this->repository->save($updatedDestination);
```

Se o saque falhar, nada foi gravado — não há estado parcial para desfazer, e o
destino inexistente não fica criado.

**Repositório com interface, mesmo sem banco.** A interface marca a fronteira
entre regra de negócio e armazenamento: o service depende dela e nunca do
`array`. Os testes usam a implementação real, sem mocks, e conferem o estado
depois de cada operação — não apenas o valor retornado. Trocar por Redis seria
uma classe nova, e nenhuma linha de domínio mudaria.

**Um único lugar conhece HTTP.** Nenhuma exceção carrega status code; o
`ErrorHandler` é quem traduz `AccountNotFoundException` em 404 e as demais em
400. Remover esse mapeamento derruba 10 testes, o que mostra que ele não está
espalhado pelos controllers.

**Validação de formato na borda.** `EventRequest` valida o payload inteiro
antes do domínio: `type` conhecido, `amount` inteiro positivo, campos
obrigatórios do tipo, origem diferente do destino. O service recebe escalares
já confiáveis e nunca precisa perguntar se a requisição fazia sentido.

**`amount` é inteiro.** `10.0` e `"10"` são recusados com 400. Aceitar decimal
mudaria a unidade do domínio sem que nada no contrato dissesse qual ela é; se
o enunciado exigir centavos, a conversão é para `int` na borda.

## O que ficou de fora, de propósito

- **Framework e biblioteca de roteamento.** São três rotas; um `match` sobre
  método e caminho resolve.
- **Camada de DTOs de resposta.** O controller monta o array e serializa.
- **Mocks nos testes.** O repositório em memória é real e rápido; um mock só
  provaria que o service chama o que eu mandei chamar.
- **Cliente HTTP nos testes end-to-end.** `file_get_contents` com contexto dá
  conta; uma dependência a mais só para montar requisições não se justifica.
