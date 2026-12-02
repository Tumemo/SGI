# Execução da correção do tutorial

Plano: [plano-correcao-tutorial-alvos-bloqueio.md](plano-correcao-tutorial-alvos-bloqueio.md)

## Identificação e estado inicial

- Data/hora: 02/12/2026 (America/Sao_Paulo); baseline iniciado em 14:32 local.
- Revisão: `eb8bcc33cbc0f2d669c8a6d6aaf1da8c0a35b3cd`, branch `corrigindo-erros`.
- Checkout já continha modificações e arquivos não rastreados de outras tarefas e do tutorial. Nenhum arquivo foi descartado.
- Ambiente: Windows, Docker Compose, MariaDB 10.11, PHP 8.4, Playwright/Chromium da imagem do projeto.
- Registro anterior `relatorio-execucao-correcao-tutorial.md` referia-se a uma árvore diferente para o resultado de `npm test`; foi mantido, mas não adotado como evidência deste baseline.

## Etapas A–G

| Etapa | Estado | Evidência / próxima ação |
| --- | --- | --- |
| A — baseline e regressões | IMPLEMENTADO | Baseline terminou com falhas reais descritas abaixo; o spec antigo do tour falhou. Foram acrescentadas regressões de ranking e login. |
| B — passos explícitos e login | IMPLEMENTADO | Registro explícito com seletores por rota; os dois logins não possuem passos nem botão de ajuda. |
| C — prontidão e corridas | IMPLEMENTADO | `sgi:page-ready` aguarda as Promises do runtime; ranking e Edições retornam suas inicializações; execução cancelável e limite de 8 s. |
| D — modal e bloqueio | IMPLEMENTADO | Usa `<dialog>.showModal()`, controles acessíveis, Escape cancelado, estado de scroll e encerramento compartilhado. |
| E — geometria | IMPLEMENTADO | Coordenadas SVG, medição estável, rolagem do alvo e atualização em resize/scroll/mutações. |
| F — demais rotas | EM EXECUÇÃO | Registro cobre as rotas funcionais; ainda falta validar alvos, perfil e apresentação no navegador em cada família. |
| G — gate final | PENDENTE | O usuário pediu para pular novas execuções de teste; o gate pós-implementação completo não foi executado. |

## Baseline executado

Comando: `powershell -ExecutionPolicy Bypass -File tools/test-docker.ps1 -Database mariadb -IncludeVisual`.

- `composer verify`/qualidade: aprovado; PHPUnit 421/421, lint e checagens concluídos.
- `npm test`: 163/163 aprovado.
- Integração HTTP/banco/recuperação: 1.146/1.146 asserções aprovadas.
- Playwright: 169 aprovados; 8 falhas finais e 2 flaky; a execução levou 53 minutos. O wrapper encerrou com código 1 antes da etapa visual.
- O `product-tour.spec.cjs` do checkout falhou duas vezes porque exige tour no `/login`, contrariando o contrato decidido no plano. Outros fluxos também ficaram bloqueados pelo tour automático e seus testes falharam ao clicar na interface exterior. Um exemplo registrado no output: `e04-profile-accessibility.spec.cjs:401`, clique de “Abrir menu” interceptado pelo `section.sgi-tour-dialog`.
- Timeouts confirmados em specs de fotos e recuperação de listas (fora do escopo funcional do tour); os relatórios/screenshots do wrapper ficam em `tests/browser/test-results` e `tests/browser/playwright-report` quando preservados pela execução. Manifesto: `test-results/docker-20261202_173248_f3ce9a/run-manifest.json`.
- Regressão observada dos três problemas: alvo/texto genéricos verificados no código (`chooseTargets()` escolhe `main`, primeiro botão ou seção); carregamento do ranking só anuncia prontidão antes de `init()` completar se callback não retornar a Promise; clique externo interceptado pelo diálogo do tour sem controles de navegação acessíveis ao fluxo antigo do spec.

## Implementação e verificações realizadas

- `resources/js/shared/product-tour.js`: roteiro explícito por rota e passo, exclusão dos logins, persistência por usuário/página, aguardo do runtime, resolução estrita de alvo, modal, controles solicitados, limpeza e medição/atualização geométrica.
- `resources/css/source/utilities.css`: estilos compartilhados para superfície modal, recorte, destaque, controles e bloqueio de rolagem.
- `resources/js/shared/page-runtime.js`, scripts do ranking/Edições e placar/templates: prontidão assíncrona e guardas existentes do placar.
- Testes atualizados: regressões unitárias do contrato e Playwright para ranking lento, relação texto/alvo, bloqueio e logins. A fixture de navegador encerra o tour automático nos specs funcionais gerais.
- `node --test tests/javascript/product-tour.test.cjs tests/javascript/page-runtime.test.cjs`: aprovado, 11/11 (executado antes do último ajuste de geometria).
- `npm run check`: aprovado, 48 arquivos JavaScript válidos (antes do último ajuste geométrico).
- `npm run build`: aprovado, 108 assets (antes do último ajuste geométrico).
- `git diff --check`: sem erros no momento da revisão.
- Não foi executado Playwright focal nem o gate completo depois da implementação. O último baseline completo terminou com falhas e a inspeção visual não chegou a executar. Portanto, as etapas ainda não estão VALIDADO; por instrução posterior do usuário, o commit/push foi feito sem nova bateria de testes.
- Publicação: commit `9932382` (`fix: corrigir alvos e bloqueio do tutorial`) enviado para `origin/corrigindo-erros`.

Próxima ação técnica: executar o teste Playwright do tour e, quando autorizado, o gate completo com visual; inspecionar e completar as condições de perfil/DOM do inventário.
