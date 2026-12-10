<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Infrastructure;

use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Domain\MutationIdentity;
use App\Modules\Sincronizacao\Domain\RecoveryReceipts;
use App\Shared\Database\Transaction;
use mysqli;
use RuntimeException;

final class MysqliMutationStore implements RecoveryReceipts
{
    private ?string $lock = null;
    private bool $active = false;

    public function __construct(private readonly mysqli $connection)
    {
    }

    /** @return array{status:int,payload:array<string,mixed>}|null */
    public function begin(string $route, MutationIdentity $identity, bool $lockIdentity = true): ?array
    {
        if ($identity->key !== null && $lockIdentity) {
            $database = (string) $this->connection->query('SELECT DATABASE()')->fetch_row()[0];
            $name = hash('sha256', $database . ':' . $route . ':' . $identity->key);
            $stmt = $this->connection->prepare('SELECT GET_LOCK(?, 10)');
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $acquired = (int) $stmt->get_result()->fetch_row()[0] === 1;
            $stmt->close();
            if (!$acquired) {
                throw new RuntimeException('Sincronização em andamento. Tente novamente.');
            }
            $this->lock = $name;
        }
        if ($identity->key !== null) {
            $previous = $this->receipt($route, $identity);
            if ($previous !== null) {
                $this->release();
                return $previous;
            }
        }
        Transaction::begin($this->connection);
        $this->active = true;
        return null;
    }

    /** @param array<string,mixed> $data */
    public function lockExecutionScope(string $route, array $data): void
    {
        if (!in_array($route, ['jogos.put', 'lancar_resultado', 'ponto.post', 'ponto.put', 'ocorrencias.post',
            'ocorrencias.put', 'ocorrencias_turmas.post', 'sincronizar_chaveamento', 'chaveamentos.post'], true)) {
            return;
        }
        $scopes = new MysqliRecoveryScope($this->connection);
        $scope = $scopes->resolve($route, $data);
        if ($scope !== null) {
            $scopes->lock($scope['category']);
        }
    }

    public function recordMatchSnapshot(MutationIdentity $identity): void
    {
        if ($this->begin('partidas.snapshot', $identity, false) !== null) {
            return;
        }
        try {
            $this->complete('partidas.snapshot', $identity, 200, ['success' => true]);
        } finally {
            $this->cancel();
        }
    }

    /** @param array<string,mixed>|null $expected */
    public function guardRecovery(string $route, string $body, ?array $expected): void
    {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if ($route === 'jogos.put') {
            $id = (int) ($data['id_jogo'] ?? 0);
            if ($id <= 0) {
                $context = $data['_contexto_offline'] ?? [];
                $modality = (int) ($context['modalidades_id_modalidade'] ?? $context['id_modalidade'] ?? 0);
                $tag = trim((string) ($context['nome_jogo'] ?? ''));
                $lookup = $this->connection->prepare('SELECT id_jogo FROM jogos WHERE modalidades_id_modalidade = ? AND nome_jogo = ? LIMIT 2 FOR UPDATE');
                $lookup->bind_param('is', $modality, $tag);
                $lookup->execute();
                $games = $lookup->get_result()->fetch_all(MYSQLI_ASSOC);
                $lookup->close();
                if (count($games) !== 1) {
                    throw new MutationConflict('O jogo temporário não possui correspondência única.');
                }
                $id = (int) $games[0]['id_jogo'];
            }
            $stmt = $this->connection->prepare('SELECT status_jogo, tempo_restante_jogo, duracao_jogo, tempo_extra_jogo FROM jogos WHERE id_jogo = ? FOR UPDATE');
            $fields = ['status_jogo', 'tempo_restante_jogo', 'duracao_jogo', 'tempo_extra_jogo'];
        } elseif ($route === 'ocorrencias.put') {
            $id = (int) ($data['id_ocorrencia'] ?? 0);
            $stmt = $this->connection->prepare('SELECT titulo_ocorrencia, descricao_ocorrencia, penalidade, status_ocorrencia FROM ocorrencias WHERE id_ocorrencia = ? FOR UPDATE');
            $fields = ['titulo_ocorrencia', 'descricao_ocorrencia', 'penalidade', 'status_ocorrencia'];
        } else {
            return;
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row === null) {
            throw new MutationConflict('Recurso da recuperação não encontrado.');
        }
        if (in_array($row['status_jogo'] ?? '', ['Concluido', 'Finalizado'], true)) {
            throw new MutationConflict('Resultado já encerrado. A recuperação exige revisão do estado atual.');
        }
        if ($expected === null || !array_key_exists($fields[0], $expected) || ($route === 'ocorrencias.put' && !array_key_exists('descricao_ocorrencia', $expected))) {
            throw new MutationConflict('Arquivo sem estado anterior verificável. Revise o recurso no dispositivo original.');
        }
        foreach ($fields as $field) {
            if (!array_key_exists($field, $expected)) {
                continue;
            }
            $actual = $row[$field];
            if (($row['status_jogo'] ?? '') === 'Agendado' && $field !== 'status_jogo' && $actual === null) {
                continue;
            }
            if ($field === 'descricao_ocorrencia') {
                $actual = preg_replace('/^(?:\\[JOGO:-?\\d+\\])?(?:\\[TURMA:\\d+\\])?/', '', (string) $actual);
            }
            if ((string) $actual !== (string) $expected[$field]) {
                throw new MutationConflict('O recurso mudou desde o registro offline. A operação foi preservada para revisão.');
            }
        }
    }

    public function recoveryEdition(string $route, string $body): ?int
    {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \InvalidArgumentException('O corpo deve ser um objeto JSON.');
        }
        $scope = (new MysqliRecoveryScope($this->connection))->resolve($route, $data);
        if ($scope !== null) {
            return $scope['edition'];
        }
        $gameId = (int) ($data['id_jogo'] ?? $data['jogos_id_jogo'] ?? 0);
        if ($gameId > 0) {
            $sql = 'SELECT m.interclasses_id_interclasse FROM jogos j INNER JOIN modalidades m ON m.id_modalidade = j.modalidades_id_modalidade WHERE j.id_jogo = ?';
            $id = $gameId;
        } elseif ($route === 'ocorrencias.put') {
            $sql = 'SELECT u.interclasses_id_interclasse FROM ocorrencias o INNER JOIN usuarios u ON u.id_usuario = o.usuarios_id_usuario WHERE o.id_ocorrencia = ?';
            $id = (int) ($data['id_ocorrencia'] ?? 0);
        } elseif ($route === 'ponto.put') {
            $sql = 'SELECT m.interclasses_id_interclasse FROM artilheiros a INNER JOIN jogos j ON j.id_jogo = a.jogos_id_jogo INNER JOIN modalidades m ON m.id_modalidade = j.modalidades_id_modalidade WHERE a.id_artilheiro = ?';
            $id = (int) ($data['id_ponto'] ?? 0);
        } elseif ($route === 'ocorrencias.post' && $gameId === 0) {
            $sql = 'SELECT interclasses_id_interclasse FROM usuarios WHERE id_usuario = ?';
            $id = (int) ($data['usuarios_id_usuario'] ?? 0);
        } elseif ($route === 'ocorrencias_turmas.post') {
            $sql = 'SELECT interclasses_id_interclasse FROM turmas WHERE id_turma = ?';
            $id = (int) ($data['id_turma'] ?? $data['turmas_id_turma'] ?? 0);
        } else {
            $sql = 'SELECT interclasses_id_interclasse FROM modalidades WHERE id_modalidade = ?';
            $id = (int) ($data['id_modalidade'] ?? $data['_contexto_offline']['modalidades_id_modalidade'] ?? 0);
        }
        $stmt = $this->connection->prepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();

        return $row === null ? null : (int) $row[0];
    }

    /** @return array{status:int,payload:array<string,mixed>}|null */
    public function receipt(string $route, MutationIdentity $identity, bool $current = false): ?array
    {
        $stmt = $this->connection->prepare('SELECT status_http, resposta_json, request_hash FROM sincronizacoes_idempotentes WHERE rota = ? AND chave_mutacao = ?' . ($current ? ' FOR UPDATE' : ''));
        $key = $identity->key;
        $stmt->bind_param('ss', $route, $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row === null) {
            return null;
        }
        if ($row['request_hash'] === null || !hash_equals($row['request_hash'], $identity->fingerprint)) {
            throw new MutationConflict('Identidade ou conteúdo do recibo divergente.');
        }

        return ['status' => (int) $row['status_http'], 'payload' => json_decode($row['resposta_json'], true, 512, JSON_THROW_ON_ERROR)];
    }

    /** @param array<string,mixed> $payload */
    public function complete(string $route, MutationIdentity $identity, int $status, array $payload): void
    {
        if (!$this->active) {
            throw new RuntimeException('Sincronização não iniciada.');
        }
        if ($identity->key !== null) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $stmt = $this->connection->prepare('INSERT INTO sincronizacoes_idempotentes (rota, chave_mutacao, status_http, resposta_json, request_hash) VALUES (?, ?, ?, ?, ?)');
            $key = $identity->key;
            $fingerprint = $identity->fingerprint;
            $stmt->bind_param('ssiss', $route, $key, $status, $json, $fingerprint);
            $stmt->execute();
            $stmt->close();
        }
        Transaction::commit($this->connection);
        $this->active = false;
        $this->release();
    }

    public function cancel(): void
    {
        if ($this->active) {
            Transaction::rollback($this->connection);
            $this->active = false;
        }
        $this->release();
    }

    private function release(): void
    {
        if ($this->lock === null) {
            return;
        }
        $stmt = $this->connection->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->bind_param('s', $this->lock);
        $stmt->execute();
        $stmt->close();
        $this->lock = null;
    }
}
