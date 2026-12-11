const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const routesSource = fs.readFileSync('config/routes/web.php', 'utf8');
const tourSource = fs.readFileSync('resources/js/shared/product-tour.js', 'utf8');
const scoreSource = fs.readFileSync('resources/js/pages/competicoes/placar.js', 'utf8');
const scoreView = fs.readFileSync('resources/views/pages/competicoes/placar.php', 'utf8');

test('cada rota funcional possui roteiro explícito e os logins não possuem tutorial', () => {
    const routes = Array.from(routesSource.matchAll(/^\s*'([^']+)'\s*=>/gm), match => match[1]);
    const tourRoutes = Array.from(tourSource.matchAll(/^\s*'([^']+)'\s*:\s*\{/gm), match => match[1]);
    const uncovered = routes.filter(route => !['/login', '/aluno/login'].includes(route) && !tourRoutes.includes(route));
    assert.deepEqual(uncovered, []);
    assert.ok(!tourRoutes.includes('/login'));
    assert.ok(!tourRoutes.includes('/aluno/login'));
    assert.match(tourSource, /targets:\s*selectors/);
    assert.match(tourSource, /eligible:/);
    assert.match(tourSource, /ready:/);
    assert.match(tourSource, /placement:/);
    assert.match(tourSource, /missingPolicy:/);
});

test('ranking associa cada descrição ao seu seletor e usa somente os controles definidos', () => {
    assert.match(tourSource, /ranking\.category/);
    assert.match(tourSource, /#filtrosDesk', '#filtrosMob'/);
    assert.match(tourSource, /ranking\.standings/);
    assert.match(tourSource, /#listaDesk \[data-sgi-index="0"\] \.card-turma/);
    assert.match(tourSource, /ranking\.history/);
    assert.match(tourSource, /\[data-sgi-action="history-ranking"\]/);
    assert.match(tourSource, /ranking\.print/);
    assert.match(tourSource, /\.sgi-ranking-page \.btn-imprimir/);
    assert.doesNotMatch(tourSource, /querySelectorAll\('\[data-sgi-tour-target\], section, \.card, table, form/);
    assert.doesNotMatch(tourSource, /main \|\| document\.body/);
});

test('tour bloqueia a aplicação em modal e oferece apenas Continuar/Cancelar ou Concluir', () => {
    assert.match(tourSource, /createElement\('dialog'\)/);
    assert.match(tourSource, /root\.showModal\(\)/);
    assert.match(tourSource, /event\.preventDefault\(\); \}\);/);
    assert.match(tourSource, /class="sgi-tour-continue">Continuar/);
    assert.match(tourSource, /class="sgi-tour-cancel">Cancelar/);
    assert.match(tourSource, /class="sgi-tour-finish">Concluir/);
    assert.doesNotMatch(tourSource, /Anterior|Próximo|Cancelar tutorial/);
    assert.match(tourSource, /sgi-tour-backdrop/);
    assert.match(tourSource, /aria-labelledby/);
    assert.match(tourSource, /localStorage/);
    assert.match(tourSource, /function acquire\(key\)/);
});

test('tour do placar aguarda o carregamento e a checagem da fila do mesário', () => {
    assert.match(scoreView, /data-sgi-tour-ready="false"/);
    assert.match(scoreSource, /sgiTourStatus = String\(st \|\| ''\)/);
    assert.match(scoreSource, /sgiTourReady\s*=\s*precisaChecarFila\s*\?\s*'false'\s*:\s*'true'/);
    assert.match(scoreSource, /sgi:tour-state-change/);
    assert.match(tourSource, /\['Iniciado', 'Pausado'\]\.includes\(score\.dataset\.sgiTourStatus\)/);
    assert.match(tourSource, /score\.dataset\.sgiTourSyncPending === 'true'/);
});
