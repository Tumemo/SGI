<?php

declare(strict_types=1);

namespace SGITests\Integration;

use App\Modules\Competicoes\Domain\EquipePadraoRepository;
use App\Modules\Eventos\Infrastructure\MysqliEdicaoRepository;
use App\Shared\Database\MigrationRunner;
use RuntimeException;
use SGITests\Support\Assertions;
use SGITests\Support\TestClient;
use SGITests\Support\TestDatabase;

final class DefaultModalitiesPlanningTest
{
    public static function run(): void
    {
        echo "\n  [Planejamento das modalidades automáticas]\n";
        $connection = TestDatabase::connect((string) getenv('SGI_TEST_DB_NAME'));
        (new MigrationRunner($connection, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
        $activeIds = $connection->query("SELECT id_interclasse FROM interclasses WHERE status_interclasse = '1'")->fetch_all(MYSQLI_NUM);
        $editionId = 0;
        try {
            $admin = new TestClient();
            $admin->login('admin', '123');
            $created = $admin->postJson('api/v1/edicoes', [
                'nome_interclasse' => 'Regressão modalidades automáticas',
                'ano_interclasse' => '2026-01-01',
            ]);
            Assertions::assertJsonSuccess('Edição com modalidades automáticas é criada pela API', $created);
            $editionId = (int) ($created['json']['id'] ?? 0);
            if ($editionId <= 0) {
                throw new RuntimeException('A regressão não recebeu o ID da edição.');
            }
            $response = $admin->get("api/v1/modalidades?id_interclasse={$editionId}");
            Assertions::assertStatus('Planejamento inicial pode ser consultado pela API', $response, 200);
            $modalities = $response['json'] ?? [];
            Assertions::assert('Nova edição contém dez modalidades nas duas categorias', count($modalities) === 10);
            $expected = [
                'Futsal - MA' => [1, 5, 10, 'equipe'],
                'Queimada - MI' => [1, 10, 20, 'equipe'],
                'Volei - MI' => [1, 6, 12, 'equipe'],
                'Corrida - FE' => [2, 1, 1, 'individual'],
                'Corrida - MA' => [2, 1, 1, 'individual'],
            ];
            $categoriesByName = [];
            foreach ($modalities as $modality) {
                $name = (string) $modality['nome_modalidade'];
                $categoriesByName[$name][] = (int) $modality['categorias_id_categoria'];
                $actual = [
                    (int) ($modality['equipes_planejadas'] ?? 0),
                    (int) ($modality['min_inscritos_equipe'] ?? 0),
                    (int) ($modality['max_inscritos_equipe'] ?? 0),
                    (string) ($modality['formato_participacao'] ?? ''),
                ];
                Assertions::assert("{$name} possui planejamento inicial completo na categoria {$modality['nome_categoria']}", $actual === ($expected[$name] ?? null));
                Assertions::assert("{$name} mantém os limites legados coerentes com o planejamento", (int) ($modality['max_equipes'] ?? 0) === $actual[0] && (int) $modality['max_inscrito_modalidade'] === $actual[2]);
            }
            foreach (array_keys($expected) as $name) {
                Assertions::assert("{$name} é configurada em duas categorias distintas", count(array_unique($categoriesByName[$name] ?? [])) === 2);
            }
        $bulkName = 'Todos-' . bin2hex(random_bytes(5));
        try {
            $bulkPayload = [
                'nome_modalidade' => $bulkName,
                'genero_modalidade' => 'MISTO',
                'tipos_modalidades_id_tipo_modalidade' => (int) ($modalities[0]['id_tipo_modalidade'] ?? 0),
                'interclasses_id_interclasse' => $editionId,
                'categorias_id_categoria' => 'todos',
                'planejamento_obrigatorio' => 1,
                'equipes_planejadas' => 2,
                'min_inscritos_equipe' => 1,
                'max_inscritos_equipe' => 4,
            ];
            $invalidBulk = $bulkPayload;
            unset($invalidBulk['equipes_planejadas']);
            Assertions::assertStatus('Todos exige planejamento', $admin->postJson('api/v1/modalidades', $invalidBulk), 400);
            $invalidSingle = [...$invalidBulk, 'categorias_id_categoria' => (int) $modalities[0]['categorias_id_categoria']];
            Assertions::assertStatus('Criação individual pela página exige planejamento', $admin->postJson('api/v1/modalidades', $invalidSingle), 400);
            $bulk = $admin->postJson('api/v1/modalidades', $bulkPayload);
            Assertions::assertStatus('Todos cria modalidades', $bulk, 201);
            Assertions::assert('Todos retorna duas modalidades', ($bulk['json']['total'] ?? null) === 2 && count($bulk['json']['ids'] ?? []) === 2);
            $statement = $connection->prepare('SELECT m.categorias_id_categoria, m.max_equipes, m.max_inscrito_modalidade, mp.equipes_planejadas FROM modalidades m INNER JOIN modalidade_planejamentos mp ON mp.id_modalidade = m.id_modalidade WHERE m.nome_modalidade = ? ORDER BY m.categorias_id_categoria');
            $statement->bind_param('s', $bulkName);
            $statement->execute();
            $created = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
            Assertions::assert('Todos persiste planejamento coerente nas duas categorias', count($created) === 2 && (int) $created[0]['categorias_id_categoria'] !== (int) $created[1]['categorias_id_categoria'] && (int) $created[0]['max_equipes'] === 2 && (int) $created[1]['max_inscrito_modalidade'] === 4 && (int) $created[1]['equipes_planejadas'] === 2);
            $statement->close();
        } finally {
            $cleanup = $connection->prepare('DELETE FROM modalidades WHERE nome_modalidade = ?');
            $cleanup->bind_param('s', $bulkName);
            $cleanup->execute();
            $cleanup->close();
        }

            $initial = $admin->get("api/v1/equipes?id_interclasse={$editionId}")['json'] ?? [];
            Assertions::assert('Criação preserva as 35 equipes padrão', count($initial) === 35);
            $prepared = $admin->postJson('api/v1/cronograma', ['acao' => 'preparar_equipes', 'id_interclasse' => $editionId]);
            Assertions::assertJsonSuccess('Modalidades automáticas permitem preparar equipes sem configuração manual', $prepared);
            Assertions::assert('Preparação reaproveita 35 equipes e cria somente as 14 entradas individuais faltantes', (int) ($prepared['json']['equipes_existentes'] ?? -1) === 35 && (int) ($prepared['json']['equipes_criadas'] ?? -1) === 14);
            $teams = $admin->get("api/v1/equipes?id_interclasse={$editionId}")['json'] ?? [];
            Assertions::assert('Planejamento padrão resulta em 49 equipes e entradas', count($teams) === 49);
            Assertions::assert('Preparação preserva os IDs das equipes padrão', array_diff(array_column($initial, 'id_equipe'), array_column($teams, 'id_equipe')) === []);
            $rows = $connection->query("SELECT m.id_modalidade, t.id_turma, mp.equipes_planejadas, mp.min_inscritos_equipe, mp.max_inscritos_equipe, COUNT(e.id_equipe) AS total, SUM(ep.planejada = 1 AND ep.min_inscritos = mp.min_inscritos_equipe AND ep.max_inscritos = mp.max_inscritos_equipe) AS configuradas FROM modalidades m INNER JOIN modalidade_planejamentos mp ON mp.id_modalidade = m.id_modalidade INNER JOIN turmas t ON t.categorias_id_categoria = m.categorias_id_categoria AND t.interclasses_id_interclasse = m.interclasses_id_interclasse LEFT JOIN equipes e ON e.modalidades_id_modalidade = m.id_modalidade AND e.turmas_id_turma = t.id_turma AND e.status_equipe = '1' LEFT JOIN equipe_planejamentos ep ON ep.id_equipe = e.id_equipe WHERE m.interclasses_id_interclasse = {$editionId} GROUP BY m.id_modalidade, t.id_turma, mp.equipes_planejadas, mp.min_inscritos_equipe, mp.max_inscritos_equipe")->fetch_all(MYSQLI_ASSOC);
            $valid = count($rows) === 35;
            foreach ($rows as $row) {
                $valid = $valid && (int) $row['total'] === (int) $row['equipes_planejadas'] && (int) $row['configuradas'] === (int) $row['total'];
            }
            Assertions::assert('Cada turma recebe exatamente a quantidade e os limites da própria modalidade e categoria', $valid);
            $repeated = $admin->postJson('api/v1/cronograma', ['acao' => 'preparar_equipes', 'id_interclasse' => $editionId]);
            Assertions::assertJsonSuccess('Preparação das modalidades iniciais pode ser repetida', $repeated);
            Assertions::assert('Repetição não cria equipes nem troca IDs', (int) ($repeated['json']['equipes_criadas'] ?? -1) === 0 && $teams === ($admin->get("api/v1/equipes?id_interclasse={$editionId}")['json'] ?? []));

            $failingTeams = new class () implements EquipePadraoRepository {
                public function findOrCreateDefault(int $modalityId, int $classId): ?int
                {
                    return null;
                }
                public function generateForEdition(int $editionId): array
                {
                    throw new RuntimeException('Falha simulada após criar modalidades');
                }
            };
            $before = $connection->query('SELECT COUNT(*) FROM modalidade_planejamentos')->fetch_column();
            $failed = false;
            try {
                (new MysqliEdicaoRepository($connection, $failingTeams))->create(['nome_interclasse' => 'Edição rollback modalidades', 'ano_interclasse' => '2026-01-01']);
            } catch (RuntimeException $exception) {
                $failed = $exception->getMessage() === 'Falha simulada após criar modalidades';
            }
            Assertions::assert('Falha posterior às modalidades reverte também o planejamento e a troca da edição ativa', $failed
                && $before === $connection->query('SELECT COUNT(*) FROM modalidade_planejamentos')->fetch_column()
                && (int) $connection->query("SELECT COUNT(*) FROM interclasses WHERE nome_interclasse = 'Edição rollback modalidades'")->fetch_column() === 0
                && (int) $connection->query("SELECT status_interclasse FROM interclasses WHERE id_interclasse = {$editionId}")->fetch_column() === 1);
        } finally {
            if ($editionId > 0) {
                $connection->query("DELETE e FROM equipes e INNER JOIN modalidades m ON m.id_modalidade = e.modalidades_id_modalidade WHERE m.interclasses_id_interclasse = {$editionId}");
                foreach (['locais', 'modalidades', 'turmas', 'categorias'] as $table) {
                    $connection->query("DELETE FROM {$table} WHERE interclasses_id_interclasse = {$editionId}");
                }
                $connection->query("DELETE FROM interclasses WHERE id_interclasse = {$editionId}");
            }
            foreach ($activeIds as [$activeId]) {
                $connection->query("UPDATE interclasses SET status_interclasse = '1' WHERE id_interclasse = " . (int) $activeId);
            }
            $connection->close();
        }
    }
}
