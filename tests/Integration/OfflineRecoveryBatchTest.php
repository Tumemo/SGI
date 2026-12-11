<?php

declare(strict_types=1);

namespace SGITests\Integration;

use SGITests\Support\Assertions;
use SGITests\Support\AuditFixtures;
use SGITests\Support\TestClient;
use SGITests\Support\TestDatabase;

final class OfflineRecoveryBatchTest
{
    public static function run(): void
    {
        $db = TestDatabase::connect(getenv('SGI_TEST_DB_NAME') ?: 'sgi_test');
        $previous = AuditFixtures::activeEditionId($db);
        $fixture = AuditFixtures::createAuthorizationFixture($db);
        try {
            self::verify($db, $fixture['by_edition']['A'], $fixture['by_edition']['B']);
        } finally {
            AuditFixtures::restoreAndRemove($db, $fixture, $previous);
            $db->close();
        }
    }

    /** @param array<string,mixed> $reference
     *  @param array<string,mixed> $outside
     */
    private static function verify(\mysqli $db, array $reference, array $outside): void
    {
        $referenceModality = (int) $reference['modalidade_id'];
        $referenceGame = (int) $reference['jogo_ids'][0];
        $edition = (int) $reference['interclasse_id'];
        $db->query("INSERT INTO categorias (nome_categoria, status_categoria, interclasses_id_interclasse)
            VALUES ('Recuperação offline', '1', {$edition})");
        $category = (int) $db->insert_id;
        $games = [];
        foreach (['Primeira', 'Segunda'] as $name) {
            $db->query("INSERT INTO modalidades (nome_modalidade, genero_modalidade, status_modalidade,
                tipos_modalidades_id_tipo_modalidade, categorias_id_categoria, interclasses_id_interclasse)
                SELECT '{$name} recuperação', 'MISTO', '1', tipos_modalidades_id_tipo_modalidade, {$category}, {$edition}
                FROM modalidades WHERE id_modalidade = {$referenceModality}");
            $modality = (int) $db->insert_id;
            $db->query("INSERT INTO jogos (nome_jogo, data_jogo, inicio_jogo, termino_jogo, status_jogo, modalidades_id_modalidade, locais_id_local)
                SELECT '{$name} recuperação', '2032-01-01', '10:00:00', '11:00:00', 'Agendado', {$modality}, locais_id_local
                FROM jogos WHERE id_jogo = {$referenceGame}");
            $games[] = (int) $db->insert_id;
        }
        [$first, $second] = $games;
        $user = $db->query("SELECT id_usuario, senha_usuario FROM usuarios WHERE matricula_usuario = 'mesario'")->fetch_assoc();
        $owner = hash('sha256', 'sgi-cache-v2|' . $user['id_usuario'] . '|' . $user['senha_usuario']);
        $client = new TestClient();
        Assertions::assertJsonSuccess('Mesário autenticado para recuperação', $client->login('mesario', '123'));

        $endpoint = 'api/v1/sincronizacao/importar';
        $package = ['schemaVersion' => 2, 'owner' => $owner, 'items' => [
            self::clock($owner . '-recuperacao-1', $first),
            self::clock($owner . '-recuperacao-2', $second),
        ]];
        $outsideGame = (int) $outside['jogo_ids'][0];
        $outsidePackage = array_replace($package, ['items' => [self::clock($owner . '-recuperacao-fora', $outsideGame)]]);
        Assertions::assertStatus('Mesário não importa para edição diferente da ativa', $client->postJson($endpoint, $outsidePackage), 403);
        $preview = $client->postJson($endpoint . '?preview=1', $package);
        Assertions::assertJsonSuccess('Prévia aceita JSON legado com endereço da instalação anterior', $preview);
        Assertions::assert('Prévia não grava alterações no cronômetro', self::status($db, $first) === 'Agendado');
        Assertions::assertStatus('Importação em lote exige CSRF', $client->postJson($endpoint, $package, ['X-SGI-CSRF' => 'invalid']), 403);
        Assertions::assertStatus('Importação recusa arquivo de outro operador', $client->postJson($endpoint, array_replace($package, ['owner' => 'outra-chave'])), 403);

        $db->query("UPDATE jogos SET status_jogo = 'Iniciado' WHERE id_jogo = {$second}");
        $onlyFirst = array_replace($package, ['items' => [$package['items'][0]]]);
        Assertions::assertStatus('Bloqueia jogo agendado se outra modalidade da categoria iniciou após a prévia', $client->postJson($endpoint, $onlyFirst), 409);
        Assertions::assert('Lote bloqueado preserva o jogo agendado', self::status($db, $first) === 'Agendado');
        $executedModality = (int) $db->query("SELECT modalidades_id_modalidade FROM jogos WHERE id_jogo = {$second}")->fetch_column();
        $discordant = $onlyFirst;
        $discordant['items'][0]['body'] = json_encode([
            'id_jogo' => -7, 'id_modalidade' => $referenceModality, 'nome_jogo' => 'MM:4:0:N', 'status_jogo' => 'Pausado',
            '_contexto_offline' => ['modalidades_id_modalidade' => $executedModality, 'nome_jogo' => 'MM:4:1:N'],
        ], JSON_THROW_ON_ERROR);
        $blocked = $client->postJson($endpoint . '?preview=1', $discordant);
        Assertions::assert('Prévia verifica a modalidade que de fato resolve o jogo temporário', ($blocked['code'] ?? 0) === 409
            && str_contains((string) ($blocked['json']['message'] ?? ''), 'categoria já possui'));

        $db->query("UPDATE jogos SET status_jogo = 'Agendado', tempo_restante_jogo = 200 WHERE id_jogo = {$second}");
        Assertions::assertStatus('Bloqueia evidência de execução mesmo com status agendado', $client->postJson($endpoint, $onlyFirst), 409);
        $db->query("UPDATE jogos SET tempo_restante_jogo = NULL WHERE id_jogo = {$second}");

        $invalid = $package;
        $invalid['items'][1]['expectedState'] = ['status_jogo' => 'Pausado'];
        Assertions::assertStatus('Falha na segunda operação reverte todo o lote', $client->postJson($endpoint, $invalid), 409);
        Assertions::assert('Rollback preserva ambos os jogos agendados', self::status($db, $first) === 'Agendado' && self::status($db, $second) === 'Agendado');
        $receipts = (int) $db->query("SELECT COUNT(*) FROM sincronizacoes_idempotentes WHERE chave_mutacao LIKE '{$owner}-recuperacao-%'")->fetch_row()[0];
        Assertions::assert('Rollback também remove recibos do lote', $receipts === 0);

        $imported = $client->postJson($endpoint, $package);
        Assertions::assertJsonSuccess('Aplica todos os itens da categoria sem execução anterior', $imported);
        Assertions::assert('Persiste os dois cronômetros e confirma o lote', ($imported['json']['applied'] ?? null) === 2
            && self::status($db, $first) === 'Iniciado' && self::status($db, $second) === 'Iniciado');
        $retry = $client->postJson($endpoint, $package);
        Assertions::assert('Reimportação após iniciar a categoria reconhece o lote inteiro como confirmado',
            ($retry['json']['confirmed'] ?? null) === 2 && ($retry['json']['applied'] ?? null) === 0);
        $changedKey = $package;
        $changedKey['items'][1]['headers']['X-SGI-Mutation-Id'] = $owner . '-recuperacao-nova';
        Assertions::assertStatus('Lote parcialmente confirmado preserva as operações já gravadas e recusa a inédita',
            $client->postJson($endpoint, $changedKey), 409);

        $db->query("DELETE FROM jogos WHERE id_jogo IN ({$first}, {$second})");
        $db->query("DELETE FROM modalidades WHERE categorias_id_categoria = {$category}");
        $db->query("DELETE FROM categorias WHERE id_categoria = {$category}");
        $atleta = (int) $reference['atleta_ids'][0];
        $turma = (int) $reference['turma_ids'][0];
        $team = (int) $reference['equipe_ids'][0];
        $db->query("INSERT INTO jogos (nome_jogo, status_jogo, modalidades_id_modalidade)
            VALUES ('MM:4:1:B', 'Concluido', {$referenceModality})");
        $bye = (int) $db->insert_id;
        $db->query("INSERT INTO partidas (jogos_id_jogo, equipes_id_equipe, resultado_partida, status_partida)
            VALUES ({$bye}, {$team}, 0, '1')");
        $depends = ['schemaVersion' => 2, 'owner' => $owner, 'items' => [
            [
                'method' => 'PUT', 'url' => '/api/v1/ocorrencias',
                'body' => '{"id_ocorrencia":"temp_7","descricao_ocorrencia":"Edição do arquivo"}',
                'headers' => ['X-SGI-Mutation-Id' => $owner . '-recuperacao-filho'],
                'dependsOn' => ['operationId' => $owner . '-recuperacao-pai', 'field' => 'id_ocorrencia'],
            ], [
                'method' => 'POST', 'url' => '/api/v1/ocorrencias',
                'body' => json_encode(['titulo_ocorrencia' => 'Amarelo', 'descricao_ocorrencia' => 'Criação do arquivo',
                    'data_ocorrencia' => '2032-01-01', 'id_jogo' => $referenceGame,
                    'id_turma' => $turma, 'usuarios_id_usuario' => $atleta], JSON_THROW_ON_ERROR),
                'headers' => ['X-SGI-Mutation-Id' => $owner . '-recuperacao-pai'], 'sourceTemporaryId' => 'temp_7',
            ],
        ]];
        $dependency = $client->postJson($endpoint, $depends);
        Assertions::assertJsonSuccess('Criação e edição temporária são aplicadas juntas em categoria apenas com BYE estrutural', $dependency);
        $description = (string) $db->query("SELECT descricao_ocorrencia FROM ocorrencias WHERE usuarios_id_usuario = {$atleta}")->fetch_row()[0];
        Assertions::assert('A edição aponta para a ocorrência criada pela operação original', str_ends_with($description, 'Edição do arquivo'));
        $retryDependency = $client->postJson($endpoint, $depends);
        Assertions::assert('Recibos confirmam novamente a cadeia dependente sem gravar', ($retryDependency['json']['confirmed'] ?? null) === 2);
        $db->query("DELETE FROM ocorrencias WHERE usuarios_id_usuario = {$atleta}");
        $db->query("DELETE FROM partidas WHERE jogos_id_jogo = {$bye}");
        $db->query("DELETE FROM jogos WHERE id_jogo = {$bye}");
        $db->query("DELETE FROM sincronizacoes_idempotentes WHERE chave_mutacao LIKE '{$owner}-recuperacao-%'");

        self::verifyLegacyScore($db, $outside);
    }

    /** @param array<string,mixed> $fixture */
    private static function verifyLegacyScore(\mysqli $db, array $fixture): void
    {
        $user = $db->query("SELECT id_usuario, senha_usuario FROM usuarios WHERE matricula_usuario = 'admin'")->fetch_assoc();
        $owner = hash('sha256', 'sgi-cache-v2|' . $user['id_usuario'] . '|' . $user['senha_usuario']);
        $client = new TestClient();
        $client->login('admin', '123');
        $game = (int) $fixture['jogo_ids'][0];
        $part = (int) $fixture['partida_ids'][0];
        $result = [
            'id_jogo' => $game, 'id_modalidade' => $fixture['modalidade_id'],
            'resultados' => array_map(static fn (int $team): array => ['id_equipe' => $team, 'gols' => 0], $fixture['equipe_ids']),
            'vencedor_wo_id' => $fixture['equipe_ids'][0],
        ];
        $package = ['schemaVersion' => 1, 'items' => [
            [
                'method' => 'PUT', 'url' => '/api/partidas.php',
                'body' => json_encode(['id_partida' => $part, 'resultado_partida' => 1], JSON_THROW_ON_ERROR),
                'headers' => ['X-SGI-Mutation-Id' => $owner . '-recuperacao-snapshot'],
            ], [
                'method' => 'POST', 'url' => '/api/lancar_resultado.php', 'body' => json_encode($result, JSON_THROW_ON_ERROR),
                'headers' => ['X-SGI-Mutation-Id' => $owner . '-recuperacao-wo'],
            ],
        ]];
        $endpoint = 'api/v1/sincronizacao/importar';
        Assertions::assertStatus('Placar legado divergente reverte até o resultado completo do lote', $client->postJson($endpoint, $package), 409);
        Assertions::assert('W.O. não permanece gravado após rejeição do placar legado', self::status($db, $game) === 'Agendado');
        $package['items'][0]['body'] = json_encode(['id_partida' => $part, 'resultado_partida' => 0], JSON_THROW_ON_ERROR);
        Assertions::assertJsonSuccess('Placar legado idêntico ao W.O. do lote é confirmado sem editar a partida', $client->postJson($endpoint, $package));
        Assertions::assert('Lote legado persistiu o W.O. pelo caso de uso de resultado', self::status($db, $game) === 'Concluido');
        Assertions::assert('Reenvio legado verifica os dois recibos', ($client->postJson($endpoint, $package)['json']['confirmed'] ?? null) === 2);
        $db->query("DELETE FROM pontuacoes_podio WHERE id_jogo = {$game}");
        $db->query("DELETE FROM sincronizacoes_idempotentes WHERE chave_mutacao LIKE '{$owner}-recuperacao-%'");
    }

    /** @return array<string,mixed> */
    private static function clock(string $key, int $game): array
    {
        return [
            'method' => 'PUT', 'url' => 'http://origem.sgi.test:8090/antigo/api/jogos.php',
            'body' => json_encode(['id_jogo' => $game, 'status_jogo' => 'Iniciado', 'duracao_jogo' => 1200], JSON_THROW_ON_ERROR),
            'headers' => ['X-SGI-Mutation-Id' => $key], 'expectedState' => ['status_jogo' => 'Agendado'],
        ];
    }

    private static function status(\mysqli $db, int $game): string
    {
        return (string) $db->query("SELECT status_jogo FROM jogos WHERE id_jogo = {$game}")->fetch_row()[0];
    }
}
