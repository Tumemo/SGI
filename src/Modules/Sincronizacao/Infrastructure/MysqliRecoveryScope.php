<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Infrastructure;

use App\Modules\Competicoes\Domain\ChaveamentoRules;
use App\Modules\Disciplina\Domain\OcorrenciaDescricao;
use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Domain\RecoveryScope;
use mysqli;

final class MysqliRecoveryScope implements RecoveryScope
{
    private const GAME_SCOPE = 'SELECT m.interclasses_id_interclasse, m.categorias_id_categoria
        FROM jogos j JOIN modalidades m ON m.id_modalidade = j.modalidades_id_modalidade WHERE j.id_jogo = ?';
    private const CLASS_SCOPE = 'SELECT interclasses_id_interclasse, categorias_id_categoria FROM turmas WHERE id_turma = ?';

    public function __construct(private readonly mysqli $connection)
    {
    }

    /** @param array<string,mixed> $data
     *  @return array{edition:int,category:int}|null
     */
    public function resolve(string $route, array $data, bool $current = false): ?array
    {
        $game = match ($route) {
            'ponto.post' => (int) ($data['jogos_id_jogo'] ?? $data['id_jogo'] ?? 0),
            'sincronizar_chaveamento', 'chaveamentos.post' => 0,
            default => (int) ($data['id_jogo'] ?? 0),
        };
        $context = is_array($data['_contexto_offline'] ?? null) ? $data['_contexto_offline'] : [];
        $modality = $route === 'jogos.put'
            ? (int) ($context['modalidades_id_modalidade'] ?? $context['id_modalidade'] ?? 0)
            : (int) ($data['id_modalidade'] ?? 0);
        if ($route === 'ponto.put') {
            return $this->scope(
                'SELECT m.interclasses_id_interclasse, m.categorias_id_categoria
                FROM artilheiros a JOIN jogos j ON j.id_jogo = a.jogos_id_jogo
                JOIN modalidades m ON m.id_modalidade = j.modalidades_id_modalidade WHERE a.id_artilheiro = ?',
                (int) ($data['id_ponto'] ?? $data['id_artilheiro'] ?? 0),
                $current,
            );
        }
        if ($route === 'partidas.snapshot') {
            return $this->scope(
                'SELECT m.interclasses_id_interclasse, m.categorias_id_categoria
                FROM partidas p JOIN jogos j ON j.id_jogo = p.jogos_id_jogo
                JOIN modalidades m ON m.id_modalidade = j.modalidades_id_modalidade WHERE p.id_partida = ?',
                (int) ($data['id_partida'] ?? 0),
                $current,
            );
        }
        if ($route === 'ocorrencias_turmas.post') {
            return $this->scope(self::CLASS_SCOPE, (int) ($data['id_turma'] ?? $data['turmas_id_turma'] ?? 0), $current);
        }
        if ($route === 'ocorrencias.put') {
            $occurrence = $this->one(
                'SELECT descricao_ocorrencia, usuarios_id_usuario FROM ocorrencias WHERE id_ocorrencia = ?',
                (int) ($data['id_ocorrencia'] ?? 0),
                $current,
            );
            if ($occurrence === null) {
                return null;
            }
            $data = $occurrence;
            $game = 0;
            $modality = 0;
        }
        if ($route === 'ocorrencias.post' || $route === 'ocorrencias.put') {
            $references = OcorrenciaDescricao::fromStored((string) ($data['descricao_ocorrencia'] ?? ''));
            $game = $game ?: $references['gameId'];
            if ($game === 0) {
                $class = (int) ($data['id_turma'] ?? $references['classId']);
                return $class > 0
                    ? $this->scope(self::CLASS_SCOPE, $class, $current)
                    : $this->scope(
                        'SELECT u.interclasses_id_interclasse, t.categorias_id_categoria
                        FROM usuarios u JOIN turmas t ON t.id_turma = u.turmas_id_turma WHERE u.id_usuario = ?',
                        (int) ($data['usuarios_id_usuario'] ?? 0),
                        $current,
                    );
            }
        }
        if ($game > 0) {
            return $this->scope(self::GAME_SCOPE, $game, $current);
        }

        return $this->scope('SELECT interclasses_id_interclasse, categorias_id_categoria
            FROM modalidades WHERE id_modalidade = ?', $modality, $current);
    }

    public function lock(int $category): void
    {
        if ($this->one('SELECT id_categoria FROM categorias WHERE id_categoria = ? FOR UPDATE', $category) === null) {
            throw new MutationConflict('Categoria da recuperação não encontrada.');
        }
    }

    public function assertAvailable(int $edition, int $category): void
    {
        $podium = $this->one('SELECT p.id_pontuacao FROM pontuacoes_podio p
            JOIN modalidades m ON m.id_modalidade = p.id_modalidade
            WHERE m.categorias_id_categoria = ? AND p.id_interclasse = m.interclasses_id_interclasse LIMIT 1', $category, true);
        if ($podium !== null) {
            throw new MutationConflict('A categoria já possui dados de execução no pódio. A importação inteira foi recusada.');
        }
        $statement = $this->connection->prepare(
            "SELECT j.nome_jogo, j.status_jogo,
                (SELECT COUNT(*) FROM partidas p WHERE p.jogos_id_jogo = j.id_jogo) AS partidas,
                (j.data_inicio_real IS NOT NULL OR j.tempo_restante_jogo IS NOT NULL OR j.tempo_extra_jogo <> 0
                 OR j.vencedor_wo_equipe_id IS NOT NULL
                 OR EXISTS (SELECT 1 FROM partidas p WHERE p.jogos_id_jogo = j.id_jogo AND p.resultado_partida <> 0 FOR UPDATE)
                 OR EXISTS (SELECT 1 FROM artilheiros a WHERE a.jogos_id_jogo = j.id_jogo FOR UPDATE)
                 OR EXISTS (SELECT 1 FROM ocorrencias o
                            WHERE o.descricao_ocorrencia LIKE CONCAT('%[JOGO:', j.id_jogo, ']%'))) AS executado
             FROM modalidades m JOIN jogos j ON j.modalidades_id_modalidade = m.id_modalidade
             WHERE m.interclasses_id_interclasse = ? AND m.categorias_id_categoria = ?
             FOR UPDATE",
        );
        $statement->bind_param('ii', $edition, $category);
        $statement->execute();
        $games = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
        foreach ($games as $game) {
            $bye = $game['status_jogo'] === 'Concluido' && (int) $game['partidas'] === 1
                && (ChaveamentoRules::parse((string) $game['nome_jogo'])['kind'] ?? null) === 'B';
            if ((int) $game['executado'] === 1 || ($game['status_jogo'] !== 'Agendado' && !$bye)) {
                throw new MutationConflict('A categoria já possui jogo iniciado ou dados de execução. A importação inteira foi recusada.');
            }
        }
    }

    /** @param array<string,mixed> $data */
    public function gameOfMatchSnapshot(array $data): int
    {
        $score = filter_var($data['resultado_partida'] ?? null, FILTER_VALIDATE_INT);
        if ($score === false || $score < 0 || array_diff(array_keys($data), ['id_partida', 'resultado_partida']) !== []) {
            throw new MutationConflict('O placar legado deve acompanhar um resultado completo com o mesmo placar.');
        }
        $row = $this->one("SELECT p.resultado_partida, p.jogos_id_jogo FROM partidas p JOIN jogos j ON j.id_jogo = p.jogos_id_jogo
            WHERE p.id_partida = ? AND j.status_jogo = 'Concluido'", (int) ($data['id_partida'] ?? 0), true);
        if ($row === null || (int) $row['resultado_partida'] !== $score) {
            throw new MutationConflict('O placar legado diverge do resultado completo ou o resultado está ausente.');
        }
        return (int) $row['jogos_id_jogo'];
    }

    /** @return array{edition:int,category:int}|null */
    private function scope(string $sql, int $id, bool $current): ?array
    {
        $row = $this->one($sql, $id, $current);
        return $row === null ? null : [
            'edition' => (int) $row['interclasses_id_interclasse'],
            'category' => (int) $row['categorias_id_categoria'],
        ];
    }

    /** @return array<string,mixed>|null */
    private function one(string $sql, int $id, bool $current = false): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $statement = $this->connection->prepare($sql . ($current ? ' FOR UPDATE' : ''));
        $statement->bind_param('i', $id);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();
        return $row;
    }
}
