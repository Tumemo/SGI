(function (global, document) {
    'use strict';

    if (!document || global.SGITour) return;

    // Cada entrada é um passo funcional. Seletores são alternativas de layout
    // para o mesmo controle; a resolução exige exatamente uma variante visível.
    function step(id, title, description, selectors, ready, placement, options) {
        options = options || {};
        return {
            id: id, title: title, description: description, targets: selectors,
            eligible: options.eligible || function () { return true; },
            ready: ready || function (_, element) { return !!element; },
            placement: placement || ['bottom', 'top', 'right', 'left'],
            required: !!options.required,
            missingPolicy: options.missingPolicy || 'omit',
            revision: 1
        };
    }
    var loaded = function () { return true; };
    var definitions = {
        '/edicoes': { id: 'edicoes', title: 'Edições', steps: [
            step('editions.list', 'Edições cadastradas', 'Consulte as edições disponíveis e abra a edição que deseja acompanhar.', ['#caixaListar', '#listaDesktop']),
            step('editions.create', 'Criar edição', 'Este controle abre o formulário para cadastrar uma edição.', ['main [data-bs-target="#exampleModal"]'])
        ] },
        '/painel': { id: 'painel', title: 'Painel da edição', steps: [
            step('dashboard.reports', 'Relatórios', 'Este atalho abre os relatórios da edição.', ['#linkRelatorios']),
            step('dashboard.shortcuts', 'Áreas da edição', 'Use estes atalhos para abrir as áreas disponíveis para seu perfil.', ['#conteudo-principal a[href]'])
        ] },
        '/categorias': { id: 'categorias', title: 'Categorias', steps: [step('categories.list', 'Categorias', 'Consulte as categorias cadastradas nesta edição.', ['#listaCategoriasMobile', '#listaCategoriasDesktop'])] },
        '/edicoes/categorias': { id: 'config-categorias', title: 'Categorias', steps: [
            step('edition-categories.list', 'Categorias', 'Revise as categorias disponíveis nesta edição.', ['#listaCategoriasMobile', '#listaCategoriasDesktop']),
            step('edition-categories.add-class', 'Adicionar turma', 'Este controle abre o cadastro de turma para a categoria selecionada.', ['#btnAdicionarTurmaMobile', '#btnAdicionarTurmaDesktop']),
            step('edition-categories.continue', 'Continuar configuração', 'Este controle avança para a próxima etapa da configuração.', ['#btnContinuarMobile', '#btnContinuarDesktop'])
        ] },
        '/turmas': { id: 'turmas', title: 'Turmas', steps: [step('classes.list', 'Turmas', 'Abra uma turma para consultar seus alunos e equipes.', ['#listaTurmasMobile', '#listaTurmas'])] },
        '/edicoes/turmas': { id: 'config-turmas', title: 'Turmas', steps: [
            step('edition-classes.category', 'Categoria', 'Escolha a categoria para consultar suas turmas.', ['#categoriaTurmasMobile', '#listaCategorias']),
            step('edition-classes.search', 'Buscar turma', 'Digite aqui para localizar uma turma pelo nome.', ['#inputBuscaTurmaMobile', '#inputBuscaTurma']),
            step('edition-classes.add', 'Adicionar turma', 'Este controle abre o cadastro de uma turma na categoria selecionada.', ['#btnAdicionarTurmaMobile', '#btnAdicionarTurmaDesktop'])
        ] },
        '/turmas/alunos': { id: 'turma-alunos', title: 'Alunos da turma', steps: [
            step('class-students.search', 'Buscar alunos', 'Filtre a lista de alunos desta turma pelo nome ou matrícula.', ['#buscaAlunoMob', '#buscaAlunoDesk']),
            step('class-students.import', 'Importar alunos', 'Este controle inicia a seleção de um arquivo para importar alunos.', ['#botaoPdfMob', '#botaoPdfDesk']),
            step('class-students.list', 'Alunos da turma', 'Consulte os alunos vinculados à turma.', ['#listaAlunosTurmaMob', '#listaAlunosTurmaDesk'])
        ] },
        '/modalidades': { id: 'modalidades', title: 'Modalidades', steps: [
            step('modalities.list', 'Modalidades', 'Consulte as modalidades disponíveis e abra uma para ver sua configuração.', ['#listaModalidadesMobile', '#listaModalidadesDesktop']),
            step('modalities.actions', 'Ações de modalidades', 'Estes controles permitem executar as ações disponíveis para seu perfil.', ['#acoesModalidadesMobile', '#acoesModalidadesDesktop'])
        ] },
        '/edicoes/modalidades': { id: 'config-modalidades', title: 'Modalidades', steps: [
            step('edition-modalities.list', 'Modalidades', 'Revise as modalidades configuradas para esta edição.', ['#listaModalidadesDesktop']),
            step('edition-modalities.create', 'Adicionar modalidade', 'Este controle abre o formulário de cadastro de modalidade.', ['main [data-bs-target="#exampleModal"]']),
            step('edition-modalities.continue', 'Continuar configuração', 'Este controle avança para a configuração da pontuação.', ['#btnContinuarDesktop'])
        ] },
        '/modalidades/detalhes': { id: 'modalidade-detalhes', title: 'Detalhes da modalidade', steps: [
            step('modality-details.summary', 'Regras da modalidade', 'Confira as regras e informações desta modalidade.', ['#resumoModalidadeDesktop']),
            step('modality-details.classes', 'Turmas participantes', 'Consulte as turmas vinculadas a esta modalidade.', ['#listaTurmasDesktop']),
            step('modality-details.teams', 'Equipes', 'Consulte as equipes e seus participantes.', ['#listaEquipesDesktop'])
        ] },
        '/edicoes/pontuacao': { id: 'config-pontuacao', title: 'Pontuação', steps: [
            step('scoring.edition', 'Edição', 'Confira a edição à qual estes valores de pontuação se aplicam.', ['#ptcEditionName']),
            step('scoring.values', 'Valores de pontuação', 'Revise os pontos definidos para as colocações.', ['input[type="number"]']),
            step('scoring.defaults', 'Restaurar padrão', 'Este controle restaura os valores padrão de pontuação.', ['#btnRestaurarPadrao']),
            step('scoring.save', 'Salvar pontuação', 'Este controle salva os valores de pontuação informados.', ['#btnSalvarPontuacao']),
            step('scoring.continue', 'Continuar configuração', 'Este controle avança para a próxima etapa da edição.', ['#btnContinuarPontuacao'])
        ] },
        '/edicoes/locais': { id: 'config-locais', title: 'Locais', steps: [
            step('venues.list', 'Locais cadastrados', 'Consulte os locais disponíveis para receber os jogos.', ['#listaLocaisDesktop']),
            step('venues.rules', 'Regulamento', 'Consulte as informações do regulamento disponíveis nesta etapa.', ['#infoRegulamentoDesk']),
            step('venues.pdf', 'Abrir regulamento', 'Este link abre o arquivo do regulamento.', ['#btnVerPdfDesk'])
        ] },
        '/edicoes/resumo': { id: 'resumo', title: 'Resumo da edição', steps: [
            step('edition-summary.modalities', 'Modalidades', 'Confira o resumo das modalidades desta edição.', ['#resumoModalidadesMobile', '#resumoModalidadesDesktop']),
            step('edition-summary.categories', 'Categorias', 'Confira as categorias incluídas nesta edição.', ['#resumoCategoriasMobile', '#resumoCategoriasDesktop']),
            step('edition-summary.action', 'Ação da edição', 'Este controle executa a ação indicada para o estado atual da edição.', ['#btnAcaoFinalizacaoResumoMobile', '#btnAcaoFinalizacaoResumoDesktop'])
        ] },
        '/edicoes/equipes': { id: 'config-equipes', title: 'Equipes', steps: [
            step('edition-teams.category', 'Filtrar por categoria', 'Use este filtro para consultar equipes de uma categoria.', ['#filtroCategoriaMobile', '#filtroCategoria']),
            step('edition-teams.list', 'Equipes', 'Consulte as equipes correspondentes aos filtros selecionados.', ['#listaEquipesMobile', '#listaEquipesDesktop']),
            step('edition-teams.create', 'Criar equipe', 'Este controle abre o cadastro de equipe, quando disponível para seu perfil.', ['#btnCriarEquipeMob', '#btnCriarEquipeDesk'])
        ] },
        '/equipes/alunos': { id: 'equipe-alunos', title: 'Alunos da equipe', steps: [
            step('team-students.search', 'Buscar alunos', 'Filtre os alunos elegíveis para esta equipe.', ['#buscaAlunosMobile', '#buscaAlunosDesktop']),
            step('team-students.list', 'Selecionar alunos', 'Revise os alunos disponíveis; o tutorial não altera a seleção.', ['#listaAlunosMobile', '#listaAlunosDesktop']),
            step('team-students.save', 'Salvar vínculos', 'Este controle salva as alterações de vínculo depois que você encerrar o guia.', ['#btnSalvarAlunosMobile', '#btnSalvarAlunosDesktop'])
        ] },
        '/equipes/elenco': { id: 'equipe-elenco', title: 'Elenco', steps: [
            step('roster.list', 'Elenco da equipe', 'Consulte os integrantes atualmente vinculados à equipe.', ['#listaElencoMob', '#tbodyElencoDesk']),
            step('roster.manage', 'Gerenciar elenco', 'Este link abre a gestão de alunos da equipe.', ['#linkGerenciarMob', '#linkGerenciarDesk'])
        ] },
        '/edicoes/agenda': { id: 'agenda', title: 'Agenda', steps: [
            step('schedule.progress', 'Etapas do cronograma', 'Acompanhe as etapas e o estado atual da preparação do cronograma.', ['#cronogramaStepper']),
            step('schedule.prepare', 'Preparar equipes', 'Esta ação prepara as equipes previstas para a edição.', ['#cronogramaPreparar']),
            step('schedule.generate', 'Gerar proposta', 'Esta ação gera uma proposta de horários para revisão.', ['#cronogramaGerar']),
            step('schedule.publish', 'Publicar agenda', 'Esta ação publica a proposta revisada quando todos os requisitos forem atendidos.', ['#cronogramaPublicar']),
            step('schedule.open', 'Abrir inscrições', 'Esta ação abre as inscrições conforme o estado do cronograma.', ['#cronogramaAbrir']),
            step('schedule.close', 'Encerrar inscrições', 'Esta ação encerra o período de inscrições.', ['#cronogramaFechar']),
            step('schedule.release', 'Liberar operação', 'Esta ação libera a operação da agenda publicada.', ['#cronogramaLiberar'])
        ] },
        '/edicoes/arrecadacao': { id: 'arrecadacao', title: 'Arrecadação', steps: [step('fundraising.list', 'Arrecadação por turma', 'Consulte os lançamentos e o histórico de arrecadação das turmas.', ['#listaArrecadacaoMobile', '#listaArrecadacaoDesktop'])] },
        '/colaboradores': { id: 'colaboradores', title: 'Colaboradores', steps: [
            step('collaborators.search', 'Buscar colaboradores', 'Localize um colaborador pelo nome ou dado disponível.', ['#buscaColabMob', '#buscaColabDesk']),
            step('collaborators.filters', 'Filtrar colaboradores', 'Use estes filtros para restringir a lista exibida.', ['#filtrosMob', '#filtrosDesk']),
            step('collaborators.list', 'Lista de colaboradores', 'Consulte os colaboradores disponíveis para sua edição.', ['#listaColaboradoresMobile', '#listaColaboradoresDesktop'])
        ] },
        '/jogos': { id: 'jogos', title: 'Jogos', steps: [step('games.list', 'Partidas', 'Localize uma partida e abra seus detalhes para consultar o estado atual.', ['#listaJogos'])] },
        '/jogos/placar': { id: 'placar', title: 'Placar', steps: [
            step('score.match', 'Partida', 'Confira a partida e as equipes exibidas no placar.', ['#placar-meta'], function (_, el) { return !!el && document.querySelector('.sgi-placar')?.dataset.sgiTourReady === 'true'; }),
            step('score.controls', 'Controles do placar', 'Os controles disponíveis registram as ações da partida depois que você encerrar o guia.', ['#placar-acoes'], function (_, el) { var root = document.querySelector('.sgi-placar'); return !!el && root?.dataset.sgiTourReady === 'true' && root.dataset.sgiTourStatus !== 'Iniciado' && root.dataset.sgiTourStatus !== 'Pausado' && root.dataset.sgiTourSyncPending !== 'true'; }),
            step('score.sync', 'Sincronização', 'Este indicador informa o estado de sincronização das alterações do placar.', ['#mc-sync-status'], function (_, el) { return !!el && document.querySelector('.sgi-placar')?.dataset.sgiTourReady === 'true'; })
        ] },
        '/chaveamento': { id: 'chaveamento', title: 'Chaveamento', steps: [
            step('bracket.modality', 'Modalidade', 'Escolha uma modalidade para consultar seu chaveamento.', ['#kvs-wrap-selectModalidadeMob', '#kvs-wrap-selectModalidadeDesk']),
            step('bracket.tree', 'Confrontos', 'Acompanhe os confrontos e o avanço das equipes nesta modalidade.', ['#bracketAreaMob', '#bracketAreaDesk']),
            step('bracket.games', 'Partidas', 'Consulte as partidas relacionadas ao chaveamento.', ['#secaoJogosMob', '#secaoJogosDesk'])
        ] },
        '/ocorrencias': { id: 'ocorrencias', title: 'Ocorrências', steps: [step('occurrences.list', 'Ocorrências', 'Consulte as ocorrências registradas para a edição.', ['#listaOcorrenciasMobile', '#listaOcorrenciasDesktop'])] },
        '/ranking': { id: 'ranking', title: 'Ranking', steps: [
            step('ranking.category', 'Filtrar por categoria', 'Use estas opções para consultar a classificação de cada categoria.', ['#filtrosDesk', '#filtrosMob'], function (_, el) { return !!el && el.querySelectorAll('button, [role="button"], option').length > 0; }, ['bottom', 'top'], { required: true, missingPolicy: 'defer' }),
            step('ranking.standings', 'Classificação da turma', 'Este cartão mostra a colocação e as pontuações bruta e líquida da turma na categoria selecionada.', ['#listaDesk [data-sgi-index="0"] .card-turma', '#listaMob [data-sgi-index="0"] .card-turma'], function (_, el) { return !!el && !!el.closest('[data-sgi-index="0"]'); }, ['right', 'bottom', 'top'], { required: true, missingPolicy: 'defer' }),
            step('ranking.history', 'Histórico de pontos', 'Depois de fechar o guia, use este botão para consultar a origem dos pontos e dos descontos.', ['#listaDesk [data-sgi-index="0"] [data-sgi-action="history-ranking"]', '#listaMob [data-sgi-index="0"] [data-sgi-action="history-ranking"]'], loaded, ['top', 'bottom']),
            step('ranking.print', 'Imprimir ranking', 'Use este botão para abrir a impressão da classificação consultada.', ['.sgi-ranking-page .btn-imprimir'], function (_, el) { return !!el && !!document.querySelector('#listaDesk [data-sgi-index="0"] .card-turma, #listaMob [data-sgi-index="0"] .card-turma'); }, ['bottom', 'top'], { eligible: function () { return Number(global.SGI_SESSION_NIVEL) !== 3; } })
        ] },
        '/aluno/ranking': { id: 'aluno-ranking', title: 'Ranking', steps: [
            step('student-ranking.filters', 'Categorias', 'Use estes filtros para consultar a classificação disponível para sua edição.', ['#filtrosMob', '#filtrosDesk']),
            step('student-ranking.list', 'Classificação', 'Consulte a classificação publicada que está disponível para você.', ['#listaMob', '#listaDesk'])
        ] },
        '/relatorios': { id: 'relatorios', title: 'Relatórios', steps: [
            step('reports.edition', 'Edição', 'Selecione a edição cujos resultados serão consultados.', ['#sgiRelatorioEdicao']),
            step('reports.content', 'Conteúdo do relatório', 'Confira o conteúdo disponível para a edição selecionada.', ['#sgiRelatorioConteudo']),
            step('reports.generate', 'Gerar relatório', 'Este controle prepara o documento do relatório.', ['#btnGerarRelatorio'])
        ] },
        '/perfil': { id: 'perfil', title: 'Perfil', steps: [
            step('profile.photo', 'Foto do perfil', 'Consulte a foto associada ao seu perfil.', ['#fotoCircleMob', '#fotoCircleDesk']),
            step('profile.camera', 'Alterar foto', 'Este controle permite escolher uma foto para o perfil.', ['#btnCameraMob', '#btnCameraDesk']),
            step('profile.edit', 'Editar perfil', 'Use as ações do perfil para alterar seus dados ou senha.', ['#btnEditarPerfil', '#btnAlterarSenha'])
        ] },
        '/aluno/perfil': { id: 'aluno-perfil', title: 'Perfil do aluno', steps: [
            step('student-profile.photo', 'Foto do perfil', 'Consulte a foto associada ao seu perfil de aluno.', ['#fotoCircleMob', '#fotoCircleDesk']),
            step('student-profile.camera', 'Alterar foto', 'Este controle permite escolher uma foto para o perfil.', ['#btnCameraMob', '#btnCameraDesk']),
            step('student-profile.edit', 'Dados e senha', 'Confira as ações disponíveis para atualizar seus dados e senha.', ['#btnEditarPerfil', '#btnAlterarSenha'])
        ] },
        '/aluno/inicio': { id: 'aluno-inicio', title: 'Início do aluno', steps: [
            step('student-home.filters', 'Edições', 'Use estes filtros para consultar as edições acessíveis.', ['#filterPills']),
            step('student-home.editions', 'Edições disponíveis', 'Consulte as edições e os atalhos apresentados para você.', ['#listaInterclassesAluno'])
        ] },
        '/aluno/jogos': { id: 'aluno-jogos', title: 'Agenda de jogos', steps: [
            step('student-games.modality', 'Modalidade', 'Filtre a agenda por modalidade.', ['#filtroModalidade']),
            step('student-games.category', 'Categoria', 'Filtre a agenda por categoria.', ['#filtroCategoria']),
            step('student-games.list', 'Jogos', 'Consulte as partidas disponíveis para sua turma.', ['#listaJogos'])
        ] },
        '/aluno/modalidades': { id: 'aluno-modalidades', title: 'Modalidades', steps: [
            step('student-modalities.eligibility', 'Elegibilidade', 'Confira as condições de elegibilidade exibidas para sua inscrição.', ['#inscricaoElegibilidade']),
            step('student-modalities.schedule', 'Horários', 'Revise os horários apresentados antes de escolher modalidades.', ['#agendaInscricaoPreview']),
            step('student-modalities.options', 'Modalidades', 'Consulte as opções disponíveis para inscrição.', ['#modalidadesGrid']),
            step('student-modalities.current', 'Inscrições atuais', 'Confira as modalidades em que você já está inscrito.', ['#inscricoesAtuais']),
            step('student-modalities.save', 'Salvar inscrição', 'Este controle envia as escolhas depois que você encerrar o guia.', ['#btnSalvar'])
        ] },
        '/aluno/termos': { id: 'aluno-termos', title: 'Regulamento', auto: false, steps: [
            step('student-terms.document', 'Regulamento', 'Leia o regulamento nesta área antes de registrar sua decisão.', ['#containerPdfRegulamento']),
            step('student-terms.actions', 'Ações dos termos', 'Estas opções registram sua decisão depois da leitura.', ['#acoesTermos'])
        ] },
        '/aluno/trocar-senha': { id: 'aluno-senha', title: 'Nova senha', auto: false, steps: [
            step('student-password.form', 'Primeiro acesso', 'Preencha a nova senha para continuar com o primeiro acesso.', ['#formPrimeiroAcesso']),
            step('student-password.save', 'Salvar senha', 'Este controle confirma a troca de senha ao ser acionado.', ['#btnSalvarSenhaPrimeiroAcesso'])
        ] }
    };

    var active = null;
    var pageIsReady = false;
    var readyWaiters = [];
    var memory = Object.create(null);
    var storage = null;
    try { storage = global.localStorage; } catch (_) { /* armazenamento opcional */ }
    var PREPARE_LIMIT = 8000;

    function route() {
        var path = global.location.pathname || '/';
        var base = String(global.SGI_BASE_PATH || '').replace(/\/$/, '');
        if (base && path.indexOf(base + '/') === 0) path = path.slice(base.length);
        return path.replace(/\/$/, '') || '/';
    }
    function config() { return definitions[route()] || null; }
    function keyFor(page) { return 'sgi:tour:' + String(global.SGI_BASE_PATH || '') + ':' + (Number(global.SGI_SESSION_ID || 0) || 'anon') + ':' + page.id; }
    function get(key) {
        try { var value = storage && storage.getItem(key); return value ? JSON.parse(value) : memory[key] || null; }
        catch (_) { return memory[key] || null; }
    }
    function put(key, value) {
        memory[key] = value;
        try { if (storage) storage.setItem(key, JSON.stringify(value)); } catch (_) { /* fallback em memória */ }
    }
    function visible(element) {
        if (!element || !element.isConnected || element.closest('[hidden], [aria-hidden="true"]')) return false;
        var style = global.getComputedStyle(element);
        var rect = element.getBoundingClientRect();
        return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 0 && rect.height > 0;
    }
    function resolve(item) {
        var found = [];
        item.targets.forEach(function (selector) {
            document.querySelectorAll(selector).forEach(function (element) {
                if (!visible(element) || /^(HTML|BODY)$/.test(element.tagName) || element.matches('main, [role="main"]')) return;
                if (!found.includes(element)) found.push(element);
            });
        });
        if (found.length !== 1) return { status: found.length ? 'ambiguous' : 'missing', element: null };
        return { status: 'ready', element: found[0] };
    }
    function routeIdentity() { return route() + '|' + String(global.location.search || '') + '|' + String(global.SGI_SESSION_ID || 'anon'); }
    function safeToOpen() {
        var focused = document.activeElement;
        if (focused && /^(INPUT|TEXTAREA|SELECT)$/.test(focused.tagName) && focused.value) return false;
        if (document.querySelector('.modal.show, .offcanvas.show, [role="alertdialog"]')) return false;
        var score = document.querySelector('.sgi-placar');
        if (score && (score.dataset.sgiTourReady !== 'true' || ['Iniciado', 'Pausado'].includes(score.dataset.sgiTourStatus) || score.dataset.sgiTourSyncPending === 'true')) return false;
        return true;
    }
    function settleReady() { pageIsReady = true; readyWaiters.splice(0).forEach(function (resolve) { resolve(); }); }
    document.addEventListener('sgi:page-ready', settleReady);
    function waitForPage(token) {
        if (pageIsReady) return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var done = false;
            var timer = global.setTimeout(function () { if (!done) { done = true; reject(new Error('readiness_timeout')); } }, PREPARE_LIMIT);
            var cancel = function () { if (done) return; done = true; global.clearTimeout(timer); reject(new Error('cancelled')); };
            token.cancelReady = cancel;
            readyWaiters.push(function () { if (done) return; done = true; global.clearTimeout(timer); resolve(); });
        });
    }
    function nextFrame() { return new Promise(function (resolve) { global.requestAnimationFrame(resolve); }); }
    function rectStable(element, token) {
        return new Promise(function (resolve, reject) {
            var previous = null;
            var count = 0;
            var started = Date.now();
            function measure() {
                if (active !== token || !visible(element)) { reject(new Error('target_changed')); return; }
                var r = element.getBoundingClientRect();
                var current = [r.left, r.top, r.width, r.height];
                if (previous && current.every(function (n, i) { return Math.abs(n - previous[i]) <= 1; })) count += 1;
                else count = 0;
                previous = current;
                if (count >= 2) { resolve(r); return; }
                if (Date.now() - started > 2000) { reject(new Error('layout_unstable')); return; }
                global.requestAnimationFrame(measure);
            }
            global.requestAnimationFrame(measure);
        });
    }
    function reveal(element) {
        var r = element.getBoundingClientRect();
        if (r.top < 16 || r.bottom > global.innerHeight - 16 || r.left < 8 || r.right > global.innerWidth - 8) {
            element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
        }
    }
    function makeSvg(name, className) {
        var el = document.createElementNS('http://www.w3.org/2000/svg', name);
        el.setAttribute('class', className);
        return el;
    }
    function framePath(x, y, w, h, r) {
        return 'M0 0H' + global.innerWidth + 'V' + global.innerHeight + 'H0Z M' + (x + r) + ' ' + y + 'H' + (x + w - r) + 'Q' + (x + w) + ' ' + y + ' ' + (x + w) + ' ' + (y + r) + 'V' + (y + h - r) + 'Q' + (x + w) + ' ' + (y + h) + ' ' + (x + w - r) + ' ' + (y + h) + 'H' + (x + r) + 'Q' + x + ' ' + (y + h) + ' ' + x + ' ' + (y + h - r) + 'V' + (y + r) + 'Q' + x + ' ' + y + ' ' + (x + r) + ' ' + y + 'Z';
    }
    function setGeometry(token, rect) {
        var margin = 16, gap = 14, width = Math.min(416, global.innerWidth - margin * 2);
        token.svg.setAttribute('viewBox', '0 0 ' + global.innerWidth + ' ' + global.innerHeight);
        token.cardWidth.setAttribute('width', width);
        token.cardWidth.setAttribute('height', Math.max(80, global.innerHeight - margin * 2));
        var height = token.card.getBoundingClientRect().height || token.card.scrollHeight;
        var target = { left: Math.max(0, rect.left - 6), top: Math.max(0, rect.top - 6), right: Math.min(global.innerWidth, rect.right + 6), bottom: Math.min(global.innerHeight, rect.bottom + 6) };
        if (![target.left, target.top, target.right, target.bottom].every(Number.isFinite) || target.right <= target.left || target.bottom <= target.top) throw new Error('target_invalid');
        token.shade.setAttribute('d', framePath(target.left, target.top, target.right - target.left, target.bottom - target.top, 10));
        token.frame.setAttribute('x', target.left); token.frame.setAttribute('y', target.top);
        token.frame.setAttribute('width', target.right - target.left); token.frame.setAttribute('height', target.bottom - target.top); token.frame.setAttribute('rx', 10);
        var candidates = token.current.placement || ['bottom', 'top', 'right', 'left'];
        var positions = {
            bottom: { x: target.left, y: target.bottom + gap }, top: { x: target.left, y: target.top - height - gap },
            right: { x: target.right + gap, y: target.top }, left: { x: target.left - width - gap, y: target.top }
        };
        var pos = null;
        candidates.some(function (side) { var p = positions[side]; if (p && p.x >= margin && p.y >= margin && p.x + width <= global.innerWidth - margin && p.y + height <= global.innerHeight - margin) { pos = p; return true; } return false; });
        if (!pos) pos = { x: Math.max(margin, Math.min(target.left, global.innerWidth - width - margin)), y: Math.max(margin, Math.min(global.innerHeight - height - margin, target.bottom + gap)) };
        token.card.style.removeProperty('width');
        token.cardWidth.setAttribute('height', Math.max(80, Math.min(height, global.innerHeight - margin * 2)));
        token.cardPosition.setAttribute('x', pos.x); token.cardPosition.setAttribute('y', pos.y);
    }
    function track(token) {
        if (!active || active !== token || !token.current) return;
        var now = resolve(token.current);
        if (now.status !== 'ready') { close('interrupted'); return; }
        if (now.element !== token.target) {
            token.target.classList.remove('sgi-tour-highlight');
            token.target = now.element; token.target.classList.add('sgi-tour-highlight');
        }
        setGeometry(token, token.target.getBoundingClientRect());
    }
    function installTracking(token) {
        if (token.schedule) {
            global.removeEventListener('resize', token.schedule);
            global.removeEventListener('scroll', token.schedule, true);
            if (global.visualViewport) { global.visualViewport.removeEventListener('resize', token.schedule); global.visualViewport.removeEventListener('scroll', token.schedule); }
        }
        var pending = false;
        token.schedule = function () { if (pending) return; pending = true; token.raf = global.requestAnimationFrame(function () { pending = false; try { track(token); } catch (_) { close('interrupted'); } }); };
        global.addEventListener('resize', token.schedule);
        global.addEventListener('scroll', token.schedule, true);
        if (global.visualViewport) { global.visualViewport.addEventListener('resize', token.schedule); global.visualViewport.addEventListener('scroll', token.schedule); }
        token.resizeObserver = new ResizeObserver(token.schedule); token.resizeObserver.observe(token.target); token.resizeObserver.observe(token.card);
        var main = document.querySelector('main') || document.body;
        token.mutationObserver = new MutationObserver(token.schedule); token.mutationObserver.observe(main, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden', 'aria-hidden'] });
    }
    function build(token) {
        var root = document.createElement('dialog');
        root.className = 'sgi-tour-root'; root.setAttribute('aria-labelledby', 'sgi-tour-title'); root.setAttribute('aria-describedby', 'sgi-tour-copy');
        root.addEventListener('cancel', function (event) { event.preventDefault(); });
        root.addEventListener('click', function (event) { if (event.target === root) { event.preventDefault(); event.stopPropagation(); } });
        var svg = makeSvg('svg', 'sgi-tour-backdrop');
        var shade = makeSvg('path', 'sgi-tour-shade'); shade.setAttribute('fill-rule', 'evenodd'); shade.setAttribute('pointer-events', 'none');
        var frame = makeSvg('rect', 'sgi-tour-frame'); frame.setAttribute('pointer-events', 'none');
        var fo = makeSvg('foreignObject', 'sgi-tour-card-position');
        var box = document.createElement('div'); box.className = 'sgi-tour-dialog'; box.setAttribute('xmlns', 'http://www.w3.org/1999/xhtml'); box.tabIndex = -1;
        box.innerHTML = '<p class="sgi-tour-count"></p><h2 id="sgi-tour-title"></h2><p id="sgi-tour-copy"></p><div class="sgi-tour-actions"><button type="button" class="sgi-tour-continue">Continuar</button><button type="button" class="sgi-tour-cancel">Cancelar</button><button type="button" class="sgi-tour-finish">Concluir</button></div>';
        fo.appendChild(box); svg.append(shade, frame, fo); root.appendChild(svg); document.body.appendChild(root);
        token.root = root; token.svg = svg; token.shade = shade; token.frame = frame; token.cardPosition = fo; token.cardWidth = fo; token.card = box;
        box.querySelector('.sgi-tour-continue').addEventListener('click', function () { advance(token); });
        box.querySelector('.sgi-tour-cancel').addEventListener('click', function () { close('skipped'); });
        box.querySelector('.sgi-tour-finish').addEventListener('click', function () { close('completed'); });
        root.showModal();
        document.documentElement.classList.add('sgi-tour-open');
        document.body.classList.add('sgi-tour-open');
        token.currentStep = 0;
    }
    async function present(token, index) {
        if (active !== token) throw new Error('cancelled');
        var item = token.steps[index];
        if (!item) { close('completed'); return; }
        token.card.querySelector('.sgi-tour-count').textContent = 'Etapa ' + (index + 1) + ' de ' + token.steps.length;
        token.card.querySelector('h2').textContent = item.title;
        token.card.querySelector('#sgi-tour-copy').textContent = item.description;
        var isLast = index === token.steps.length - 1;
        token.card.querySelector('.sgi-tour-continue').hidden = isLast;
        token.card.querySelector('.sgi-tour-cancel').hidden = isLast;
        token.card.querySelector('.sgi-tour-finish').hidden = !isLast;
        token.card.querySelector('.sgi-tour-actions').classList.toggle('sgi-tour-actions-last', isLast);
        var resolved = resolve(item);
        if (resolved.status !== 'ready' || !item.ready(token.context, resolved.element)) throw new Error('target_not_ready:' + item.id);
        token.current = item; token.target = resolved.element;
        reveal(token.target);
        await rectStable(token.target, token);
        if (active !== token || routeIdentity() !== token.identity) throw new Error('route_changed');
        token.target.classList.add('sgi-tour-highlight');
        setGeometry(token, token.target.getBoundingClientRect());
        installTracking(token);
        token.card.focus({ preventScroll: true });
    }
    function lockKey(key) { return key + ':open'; }
    function acquire(key) {
        if (!storage) return 'memory:' + Date.now();
        var name = lockKey(key), token = Date.now() + ':' + Math.random().toString(36).slice(2);
        try {
            var current = JSON.parse(storage.getItem(name) || 'null');
            if (current && current.expiresAt > Date.now()) return null;
            storage.setItem(name, JSON.stringify({ token: token, expiresAt: Date.now() + 30000 }));
            return JSON.parse(storage.getItem(name) || 'null')?.token === token ? token : null;
        } catch (_) { return 'memory:' + token; }
    }
    function release(token) {
        if (!token.lock) return;
        try { var name = lockKey(token.key), value = JSON.parse(storage.getItem(name) || 'null'); if (value?.token === token.lock) storage.removeItem(name); } catch (_) { /* lease expira */ }
    }
    function close(outcome) {
        var token = active;
        if (!token || token.closing) return;
        token.closing = true; active = null;
        if (token.cancelReady) token.cancelReady();
        if (token.raf) global.cancelAnimationFrame(token.raf);
        global.removeEventListener('resize', token.schedule); global.removeEventListener('scroll', token.schedule, true);
        if (global.visualViewport && token.schedule) { global.visualViewport.removeEventListener('resize', token.schedule); global.visualViewport.removeEventListener('scroll', token.schedule); }
        if (token.resizeObserver) token.resizeObserver.disconnect(); if (token.mutationObserver) token.mutationObserver.disconnect();
        if (token.target && token.target.isConnected) token.target.classList.remove('sgi-tour-highlight');
        document.documentElement.classList.remove('sgi-tour-open'); document.body.classList.remove('sgi-tour-open');
        if (token.root) { if (token.root.open) token.root.close(); token.root.remove(); }
        if (token.shown) put(token.key, { schemaVersion: 2, shown: true, outcome: outcome });
        release(token);
        if (token.returnFocus && token.returnFocus.isConnected && visible(token.returnFocus)) token.returnFocus.focus({ preventScroll: true });
    }
    async function advance(token) {
        if (!token || active !== token || token.transitioning) return;
        token.transitioning = true;
        token.card.querySelectorAll('button').forEach(function (button) { button.disabled = true; });
        if (token.target && token.target.isConnected) token.target.classList.remove('sgi-tour-highlight');
        if (token.resizeObserver) token.resizeObserver.disconnect(); if (token.mutationObserver) token.mutationObserver.disconnect();
        var next = token.currentStep + 1;
        try {
            while (next < token.steps.length) {
                var item = token.steps[next], target = resolve(item);
                if (target.status === 'ready' && item.eligible(token.context) && item.ready(token.context, target.element)) break;
                if (item.required || item.missingPolicy === 'defer') throw new Error('target_not_ready:' + item.id);
                next += 1;
            }
            if (next >= token.steps.length) { close('completed'); return; }
            token.currentStep = next;
            await present(token, next);
        } catch (_) { close('interrupted'); }
        finally {
            if (active === token) { token.transitioning = false; token.card.querySelectorAll('button').forEach(function (button) { button.disabled = false; }); }
        }
    }
    function selectedSteps(page, context) {
        return page.steps.filter(function (item) {
            if (!item.eligible(context)) return false;
            var resolved = resolve(item);
            return resolved.status === 'ready' && item.ready(context, resolved.element);
        });
    }
    async function start(options) {
        options = options || {};
        if (active) close('interrupted');
        var page = config();
        if (!page || (options.manual !== true && page.auto === false)) return false;
        var key = keyFor(page), manual = options.manual === true;
        if (!manual && get(key)?.shown) return false;
        var token = { id: Date.now() + ':' + Math.random().toString(36).slice(2), key: key, identity: routeIdentity(), page: page, returnFocus: document.activeElement, context: { route: route(), identity: routeIdentity(), user: Number(global.SGI_SESSION_ID || 0), profile: Number(global.SGI_SESSION_NIVEL || -1), edition: new URLSearchParams(global.location.search).get('id') }, steps: [], shown: false };
        if (!manual) { token.lock = acquire(key); if (!token.lock) return false; }
        active = token;
        try {
            await waitForPage(token);
            if (active !== token || routeIdentity() !== token.identity || !safeToOpen()) throw new Error('route_changed');
            token.steps = selectedSteps(page, token.context);
            if (!token.steps.length) { close('unavailable'); return false; }
            if (typeof document.createElement('dialog').showModal !== 'function') throw new Error('modal_unsupported');
            build(token);
            await present(token, 0);
            if (active !== token) return false;
            token.shown = true;
            return true;
        } catch (_) { close('interrupted'); return false; }
    }
    function ensureHelp() {
        if (!config() || document.getElementById('sgi-tour-help')) return;
        var button = document.createElement('button');
        button.id = 'sgi-tour-help'; button.type = 'button'; button.className = 'sgi-tour-help btn btn-outline-primary';
        button.textContent = 'Ver tutorial'; button.setAttribute('aria-label', 'Ver tutorial desta página');
        button.addEventListener('click', function () { start({ manual: true }); });
        document.body.appendChild(button);
    }
    function initialize() { if (config()) { ensureHelp(); if (!get(keyFor(config()))?.shown) start(); } }
    document.addEventListener('sgi:page-ready', initialize);
    document.addEventListener('show.bs.modal', function () { if (active) close('interrupted'); }, true);
    document.addEventListener('sgi:tour-state-change', function () { if (active && !safeToOpen()) close('interrupted'); else initialize(); });
    global.SGITour = {
        start: start,
        next: function () { var button = active && active.card.querySelector('.sgi-tour-continue'); if (button && !button.hidden) button.click(); },
        skip: function () { if (active && !active.card.querySelector('.sgi-tour-cancel').hidden) close('skipped'); },
        destroy: function () { close('interrupted'); },
        routes: Object.keys(definitions),
        definitions: definitions
    };
})(window, document);
