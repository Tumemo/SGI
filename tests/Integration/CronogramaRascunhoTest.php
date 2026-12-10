<?php

declare(strict_types=1);

namespace SGITests\Integration;

use App\Shared\Database\MigrationRunner;
use SGITests\Support\Assertions;
use SGITests\Support\TestClient;
use SGITests\Support\TestDatabase;

final class CronogramaRascunhoTest
{
    private const API = 'api/v1/cronograma';

    public static function run(): void
    {
        $db = TestDatabase::connect(getenv('SGI_TEST_DB_NAME') ?: 'sgi_test');
        (new MigrationRunner($db, dirname(__DIR__, 2) . '/database/migrations'))->migrate();

        $active = $db->query("SELECT id_interclasse FROM interclasses WHERE status_interclasse = '1' LIMIT 1")->fetch_column() === false ? '1' : '0';
        $db->query("INSERT INTO interclasses (nome_interclasse, ano_interclasse, regulamento_interclasse, status_interclasse) VALUES ('Fixture rascunho', '2032-01-01', '', '{$active}')");
        $edition = (int) $db->insert_id;
        $db->query("INSERT INTO interclasse_planejamentos (id_interclasse) VALUES ({$edition})");
        $db->query("INSERT INTO categorias (nome_categoria, status_categoria, interclasses_id_interclasse) VALUES ('Categoria rascunho', '1', {$edition})");
        $category = (int) $db->insert_id;
        $db->query("INSERT INTO turmas (nome_turma, turno_turma, status_turma, categorias_id_categoria, interclasses_id_interclasse) VALUES ('Turma rascunho', 'manha', '1', {$category}, {$edition})");
        $db->query("INSERT INTO modalidades (nome_modalidade, genero_modalidade, max_equipes, status_modalidade, tipos_modalidades_id_tipo_modalidade, categorias_id_categoria, interclasses_id_interclasse) VALUES ('Modalidade A', 'MASC', 4, '1', 1, {$category}, {$edition}), ('Modalidade B', 'MASC', 2, '1', 1, {$category}, {$edition})");
        [$first, $second] = array_map('intval', array_column($db->query("SELECT id_modalidade FROM modalidades WHERE interclasses_id_interclasse = {$edition} ORDER BY id_modalidade")->fetch_all(MYSQLI_ASSOC), 'id_modalidade'));
        $db->query("INSERT INTO modalidade_planejamentos (id_modalidade, equipes_planejadas, min_inscritos_equipe, max_inscritos_equipe, duracao_prevista_min, descanso_min) VALUES ({$first}, 4, 1, 4, 20, 10), ({$second}, 2, 1, 4, 20, 10)");
        $db->query("INSERT INTO locais (nome_local, status_local, disponivel_local, interclasses_id_interclasse) VALUES ('Quadra A', '1', '1', {$edition}), ('Quadra B', '1', '1', {$edition}), ('Quadra indisponível', '1', '0', {$edition})");
        [$courtA, $courtB, $unavailable] = array_map('intval', array_column($db->query("SELECT id_local FROM locais WHERE interclasses_id_interclasse = {$edition} ORDER BY id_local")->fetch_all(MYSQLI_ASSOC), 'id_local'));
        $db->query("INSERT INTO interclasses (nome_interclasse, ano_interclasse, regulamento_interclasse, status_interclasse) VALUES ('Outra edição rascunho', '2031-01-01', '', '0')");
        $otherEdition = (int) $db->insert_id;
        $db->query("INSERT INTO locais (nome_local, status_local, disponivel_local, interclasses_id_interclasse) VALUES ('Quadra de outra edição', '1', '1', {$otherEdition})");
        $foreign = (int) $db->insert_id;

        $admin = new TestClient();
        $collaborator = new TestClient();
        Assertions::assertJsonSuccess('Administrador autentica', $admin->login('admin', '123'));
        Assertions::assertJsonSuccess('Colaborador autentica', $collaborator->login('colab', '123'));
        Assertions::assertJsonSuccess('Prepara equipes pelo fluxo normal', $admin->postJson(self::API, [
            'acao' => 'preparar_equipes', 'id_interclasse' => $edition,
        ]));
        $generate = [
            'acao' => 'gerar_rascunho', 'id_interclasse' => $edition,
            'data_inicio' => '2032-09-01', 'data_fim' => '2032-09-02', 'hora_inicio' => '08:00', 'hora_fim' => '18:00',
            'id_locais' => [$courtA],
        ];
        $generated = $admin->postJson(self::API, $generate);
        Assertions::assertJsonSuccess('Gera rascunho na edição de teste', $generated);
        $draft = $generated['json'];
        if (count($draft['compromissos'] ?? []) !== 4 || empty($draft['id_rascunho'])) {
            throw new \RuntimeException('A geração não retornou os quatro compromissos e o identificador do rascunho.');
        }
        [$opening, , $final, $independent] = $draft['compromissos'];
        $move = [
            'id_modalidade' => $final['id_modalidade'], 'chave_tag' => $final['chave_tag'],
            'data_compromisso' => '2032-09-02', 'inicio_compromisso' => '14:00', 'id_local' => $courtB,
        ];
        $request = [
            'acao' => 'validar_ajustes', 'id_interclasse' => $edition, 'id_rascunho' => $draft['id_rascunho'],
            'cronograma_versao' => $draft['cronograma_versao'], 'ajustes' => [$move],
        ];
        $publish = array_replace($request, ['acao' => 'publicar']);
        Assertions::assertStatus('Colaborador não valida ajustes', $collaborator->postJson(self::API, $request), 403);
        Assertions::assertStatus('Colaborador não publica ajustes', $collaborator->postJson(self::API, $publish), 403);
        Assertions::assertStatus('Ajuste exige CSRF', $admin->postJson(self::API, $request, ['X-SGI-CSRF' => '']), 403);
        Assertions::assertStatus('Identificador de rascunho não pode ser usado em outra edição', $admin->postJson(self::API, array_replace($request, ['id_interclasse' => $otherEdition])), 422);
        $anotherSession = new TestClient();
        Assertions::assertJsonSuccess('Mesmo administrador abre outra sessão', $anotherSession->login('admin', '123'));
        Assertions::assertStatus('Identificador de rascunho não funciona em outra sessão', $anotherSession->postJson(self::API, $request), 422);

        $legacyDraft = $collaborator->postJson(self::API, $generate)['json'];
        $tampered = $legacyDraft['compromissos'];
        $tampered[2]['id_local'] = $courtB;
        Assertions::assertStatus('Colaborador não altera o corpo original usando o contrato anterior', $collaborator->postJson(self::API, [
            'acao' => 'publicar', 'id_interclasse' => $edition, 'cronograma_versao' => $legacyDraft['cronograma_versao'],
            'compromissos' => $tampered, 'nos' => $legacyDraft['nos'],
        ]), 422);

        $adjust = static fn (array $changes): array => $admin->postJson(self::API, array_replace($request, ['ajustes' => [array_replace($move, $changes)]]));
        Assertions::assertStatus('Recusa local de outra edição', $adjust(['id_local' => $foreign]), 422);
        Assertions::assertStatus('Recusa local indisponível', $adjust(['id_local' => $unavailable]), 422);
        $before = $adjust(['data_compromisso' => '2032-09-01', 'inicio_compromisso' => '08:00']);
        Assertions::assertStatus('Recusa final antes das origens mesmo em outra quadra', $before, 422);
        Assertions::assert('Explica a dependência entre as fases', str_contains($before['json']['message'] ?? '', 'descanso mínimo'));

        $concurrent = [
            'id_modalidade' => $independent['id_modalidade'], 'chave_tag' => $independent['chave_tag'],
            'data_compromisso' => $opening['data_compromisso'], 'inicio_compromisso' => $opening['inicio_compromisso'],
            'id_local' => $courtB,
        ];
        $check = static fn (array $edit): array => $admin->postJson(self::API, array_replace($request, ['ajustes' => [$edit]]));
        Assertions::assertJsonSuccess('Aceita simultaneidade de partidas independentes em quadras distintas', $check($concurrent));
        Assertions::assertStatus('Recusa sobreposição na mesma quadra', $check(array_replace($concurrent, ['id_local' => $courtA])), 422);
        $teamA = (int) $opening['id_equipe'];
        $teamB = (int) $independent['id_equipe'];
        $student = (int) $db->query("SELECT id_usuario FROM usuarios WHERE nivel_usuario = '3' ORDER BY id_usuario LIMIT 1")->fetch_column();
        $db->query("INSERT INTO equipes_has_usuarios (equipes_id_equipe, usuarios_id_usuario) VALUES ({$teamA}, {$student}), ({$teamB}, {$student})");
        $shared = $check($concurrent);
        Assertions::assertStatus('Recusa sobreposição para aluno inscrito em duas modalidades', $shared, 422);
        Assertions::assert('Explica o conflito do aluno sem expor sua identificação', str_contains($shared['json']['message'] ?? '', 'mesmo aluno'));
        $db->query("DELETE FROM equipes_has_usuarios WHERE usuarios_id_usuario = {$student} AND equipes_id_equipe IN ({$teamA}, {$teamB})");

        $db->query("INSERT INTO jogos (nome_jogo, data_jogo, inicio_jogo, termino_jogo, status_jogo, modalidades_id_modalidade, locais_id_local) VALUES ('Jogo ocupado', '2032-09-02', '13:30:00', '13:51:00', 'Agendado', {$first}, {$courtB})");
        $game = (int) $db->insert_id;
        Assertions::assertStatus('Recusa jogo existente dentro da margem de troca', $check($move), 422);
        $db->query("UPDATE jogos SET termino_jogo = '13:50:00' WHERE id_jogo = {$game}");
        $valid = $check($move);
        Assertions::assertJsonSuccess('Aceita ajuste no limite exato da margem de troca', $valid);

        $db->query("INSERT INTO agenda_reservas (id_interclasse, id_modalidade, chave_versao, chave_tag, data_reserva, inicio_reserva, termino_reserva, id_local) VALUES ({$edition}, {$first}, 'rascunho-teste', 'Reserva tardia', '2032-09-02', '14:00:00', '14:25:00', {$courtB})");
        $reservation = (int) $db->insert_id;
        Assertions::assertStatus('Prévia recusa a reserva criada após o ajuste', $check($move), 422);
        $lateConflict = $admin->postJson(self::API, $publish);
        Assertions::assertStatus('Publicação revalida a reserva criada após o ajuste', $lateConflict, 422);
        Assertions::assert('A mensagem identifica a reserva', str_contains($lateConflict['json']['message'] ?? '', 'Reserva tardia'));
        $state = $admin->get(self::API . '?id_interclasse=' . $edition)['json'];
        Assertions::assert('Recusa não grava compromissos nem avança a revisão', $state['cronograma_status'] === 'rascunho'
            && $state['cronograma_versao'] === $draft['cronograma_versao'] && $state['compromissos'] === []);
        $db->query("DELETE FROM agenda_reservas WHERE id_reserva = {$reservation}");

        $db->query("UPDATE interclasse_planejamentos SET cronograma_versao = cronograma_versao + 1 WHERE id_interclasse = {$edition}");
        Assertions::assertStatus('Prévia recusa revisão que mudou desde a geração', $check($move), 422);
        Assertions::assertStatus('Publicação recusa revisão que mudou desde a geração', $admin->postJson(self::API, $publish), 422);
        $newDraft = $admin->postJson(self::API, $generate)['json'];
        Assertions::assertStatus('Nova geração substitui o identificador anterior mesmo na revisão atual', $admin->postJson(self::API, array_replace($request, [
            'cronograma_versao' => $newDraft['cronograma_versao'],
        ])), 422);
        $publish['id_rascunho'] = $newDraft['id_rascunho'];
        $publish['cronograma_versao'] = $newDraft['cronograma_versao'];
        Assertions::assertJsonSuccess('Publica o ajuste após nova geração', $admin->postJson(self::API, $publish));

        $published = $admin->get(self::API . '?id_interclasse=' . $edition)['json'];
        $finalRow = array_values(array_filter($published['compromissos'], static fn (array $item): bool => $item['chave_tag'] === $move['chave_tag']))[0];
        Assertions::assert('Publicação persiste data, início, término calculado e local, preservando o compromisso', $finalRow['data_compromisso'] === '2032-09-02'
            && $finalRow['inicio_compromisso'] === '14:00:00' && $finalRow['termino_compromisso'] === '14:20:00'
            && (int) $finalRow['id_local'] === $courtB && $finalRow['id_equipe'] === $final['id_equipe'] && (int) $finalRow['condicional'] === 1);
        $publishedTags = array_column($published['nos'], 'chave_tag');
        $originalTags = array_column($newDraft['nos'], 'chave_tag');
        sort($publishedTags);
        sort($originalTags);
        Assertions::assert('Publicação preserva todos os nós do chaveamento', $publishedTags === $originalTags);
        Assertions::assertStatus('Rascunho publicado não aceita novos ajustes', $admin->postJson(self::API, array_replace($publish, ['acao' => 'validar_ajustes'])), 422);

        Assertions::assertJsonSuccess('Administrador reabre o cronograma para revisão', $admin->postJson(self::API, [
            'acao' => 'revisar', 'id_interclasse' => $edition, 'cronograma_versao' => $published['cronograma_versao'],
        ]));
        $legacy = $collaborator->postJson(self::API, $generate)['json'];
        Assertions::assertJsonSuccess('Colaborador continua publicando o rascunho original com o contrato anterior', $collaborator->postJson(self::API, [
            'acao' => 'publicar', 'id_interclasse' => $edition, 'cronograma_versao' => $legacy['cronograma_versao'],
            'compromissos' => $legacy['compromissos'], 'nos' => $legacy['nos'],
        ]));
        $db->close();
    }
}
