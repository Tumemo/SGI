<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Application;

use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Domain\MutationIdentity;
use App\Modules\Sincronizacao\Domain\RecoveryAccessDenied;
use App\Modules\Sincronizacao\Domain\RecoveryOperation;
use App\Modules\Sincronizacao\Domain\RecoveryReceipts;
use App\Modules\Sincronizacao\Domain\RecoveryScope;
use App\Shared\Application\TransactionRunner;

final class RecoveryBatch
{
    public function __construct(
        private readonly RecoveryScope $scopes,
        private readonly RecoveryReceipts $mutations,
        private readonly TransactionRunner $transactions,
    ) {
    }

    /**
     * @param array<string,RecoveryOperation> $operations
     * @param callable(int):bool $authorize
     * @param callable(RecoveryOperation,string):void $dispatch
     * @return array{found:int,confirmed:int,applied:int,categories:list<int>}
     */
    public function run(array $operations, int $actor, string $owner, bool $preview, callable $authorize, callable $dispatch): array
    {
        $plan = [];
        $scopes = [];
        foreach ($operations as $operation) {
            $this->plan($operation, $operations, $plan, [], $scopes, $owner);
        }
        uasort($plan, static fn (array $left, array $right): int =>
            ($left['operation']->route === 'partidas.snapshot') <=> ($right['operation']->route === 'partidas.snapshot'));
        ksort($scopes, SORT_NUMERIC);
        foreach ($scopes as $edition) {
            if (!$authorize($edition)) {
                throw new RecoveryAccessDenied('O operador não está autorizado a acessar a edição solicitada.');
            }
        }

        return $this->transactions->run(fn (): array => $this->apply($plan, $scopes, $actor, $preview, $dispatch));
    }

    /**
     * @param array<string,array{operation:RecoveryOperation,producer:?RecoveryOperation,scope:array{edition:int,category:int}}> $plan
     * @param array<int,int> $scopes
     * @param callable(RecoveryOperation,string):void $dispatch
     * @return array{found:int,confirmed:int,applied:int,categories:list<int>}
     */
    private function apply(array $plan, array $scopes, int $actor, bool $preview, callable $dispatch): array
    {
        foreach (array_keys($scopes) as $category) {
            $this->scopes->lock($category);
        }

        $confirmed = [];
        $bodies = [];
        $ids = [];
        $finishedGames = [];
        foreach ($plan as $key => $entry) {
            $operation = $entry['operation'];
            $parentId = null;
            if ($operation->parent !== null) {
                $parentId = $ids[$operation->parent] ?? $this->receiptId($entry['producer'], $actor);
                if ($parentId === null && !isset($plan[$operation->parent])) {
                    throw new MutationConflict('A dependência externa ainda não possui recibo confirmado.');
                }
            }
            $scope = $entry['scope'];
            $target = $operation->parent !== null ? $entry['producer'] : $operation;
            if ($target === null || $this->scopes->resolve($target->route, $target->data, true) !== $scope) {
                throw new MutationConflict('O escopo da operação mudou. Atualize o arquivo de recuperação.');
            }
            if ($operation->parent === null || $parentId !== null) {
                $body = $operation->dispatchedBody($parentId);
                $bodies[$key] = $body;
                $receipt = $this->mutations->receipt($operation->route, MutationIdentity::create($key, $actor, $body), true);
                if ($receipt !== null) {
                    $confirmed[$key] = true;
                    if ((int) ($receipt['payload']['id'] ?? 0) > 0) {
                        $ids[$key] = (int) $receipt['payload']['id'];
                    }
                    if ($operation->route === 'lancar_resultado') {
                        $finishedGames[(int) ($receipt['payload']['id_jogo'] ?? 0)] = true;
                    }
                    continue;
                }
            }
        }
        if (count($confirmed) !== count($plan)) {
            foreach ($scopes as $category => $edition) {
                $this->scopes->assertAvailable($edition, $category);
            }
        }

        if (!$preview) {
            foreach ($plan as $key => $entry) {
                if (isset($confirmed[$key])) {
                    continue;
                }
                $operation = $entry['operation'];
                $body = $bodies[$key] ?? $operation->dispatchedBody($ids[$operation->parent] ?? null);
                $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
                if ($this->scopes->resolve($operation->route, $data, true) !== $entry['scope']) {
                    throw new MutationConflict('A referência da operação diverge da categoria verificada.');
                }
                if ($operation->route === 'partidas.snapshot') {
                    if (!isset($finishedGames[$this->scopes->gameOfMatchSnapshot($data)])) {
                        throw new MutationConflict('O placar legado precisa do resultado completo do jogo no mesmo lote.');
                    }
                    $this->mutations->recordMatchSnapshot(MutationIdentity::create($key, $actor, $body));
                    continue;
                }
                $expected = $operation->expected;
                if ($expected === null && $operation->route === 'ocorrencias.put' && $entry['producer'] !== null) {
                    $source = $entry['producer']->data;
                    $expected = [
                        'titulo_ocorrencia' => $source['titulo_ocorrencia'] ?? null,
                        'descricao_ocorrencia' => preg_replace('/^(?:\\[JOGO:-?\\d+\\])?(?:\\[TURMA:\\d+\\])?/', '', (string) ($source['descricao_ocorrencia'] ?? '')),
                        'penalidade' => $source['penalidade'] ?? 0,
                        'status_ocorrencia' => '1',
                    ];
                }
                $this->mutations->guardRecovery($operation->route, $body, $expected);
                $dispatch($operation, $body);
                $receipt = $this->mutations->receipt($operation->route, MutationIdentity::create($key, $actor, $body), true);
                if ($receipt === null) {
                    throw new MutationConflict('A operação não possui confirmação persistida.');
                }
                $result = $receipt['payload'];
                if ((int) ($result['id'] ?? 0) > 0) {
                    $ids[$key] = (int) $result['id'];
                }
                if ($operation->route === 'lancar_resultado') {
                    $finishedGames[(int) ($result['id_jogo'] ?? 0)] = true;
                }
            }
        }

        return [
            'found' => count($plan),
            'confirmed' => count($confirmed),
            'applied' => $preview ? 0 : count($plan) - count($confirmed),
            'categories' => array_keys($scopes),
        ];
    }

    /** @param array<string,RecoveryOperation> $operations
     *  @param array<string,array{operation:RecoveryOperation,producer:?RecoveryOperation,scope:array{edition:int,category:int}}> $plan
     *  @param array<string,true> $visiting
     *  @param array<int,int> $scopes
     */
    private function plan(RecoveryOperation $operation, array $operations, array &$plan, array $visiting, array &$scopes, string $owner): void
    {
        $key = $operation->key;
        if (isset($plan[$key])) {
            return;
        }
        if (isset($visiting[$key])) {
            throw new MutationConflict('O arquivo contém um ciclo de dependências.');
        }
        $visiting[$key] = true;
        $producer = null;
        if ($operation->parent !== null) {
            $producer = $operations[$operation->parent] ?? $this->externalProducer($operation, $owner);
            if ($producer === null || $producer->route !== $operation->producerRoute()
                || ($producer->sourceId !== null && $producer->sourceId !== $operation->temporaryId)) {
                throw new MutationConflict('O arquivo não comprova a criação da referência temporária.');
            }
            if (isset($operations[$operation->parent])) {
                $this->plan($producer, $operations, $plan, $visiting, $scopes, $owner);
            }
        }
        $target = $producer ?? $operation;
        $scope = $this->scopes->resolve($target->route, $target->data);
        if ($scope === null) {
            throw new MutationConflict('O arquivo contém uma referência sem edição e categoria verificáveis.');
        }
        $scopes[$scope['category']] = $scope['edition'];
        $plan[$key] = ['operation' => $operation, 'producer' => $producer, 'scope' => $scope];
    }

    private function externalProducer(RecoveryOperation $operation, string $owner): ?RecoveryOperation
    {
        $receipt = $operation->receipt;
        if ($receipt === null || ($receipt['operationId'] ?? null) !== $operation->parent || !is_string($operation->parent)) {
            return null;
        }
        return RecoveryOperation::fromFile([
            'method' => $receipt['method'] ?? null,
            'url' => $receipt['path'] ?? null,
            'body' => $receipt['body'] ?? null,
            'headers' => ['X-SGI-Mutation-Id' => $operation->parent],
        ], $owner);
    }

    private function receiptId(?RecoveryOperation $producer, int $actor): ?int
    {
        if ($producer === null) {
            return null;
        }
        $receipt = $this->mutations->receipt(
            $producer->route,
            MutationIdentity::create($producer->key, $actor, $producer->dispatchedBody(null)),
            true,
        );
        $id = (int) ($receipt['payload']['id'] ?? 0);
        return $id > 0 ? $id : null;
    }
}
