const { test, expect } = require('./fixtures.cjs');

async function entrarComoAdmin(page) {
    await page.goto('login', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#form_desktop')).toBeVisible();
    await expect(page.locator('#sgi-tour-help')).toHaveCount(0);
    await page.locator('#form_desktop .ipt-matricula').fill('admin');
    await page.locator('#form_desktop .ipt-senha').fill('123');
    await page.locator('#form_desktop button[type="submit"]').click();
    await page.waitForURL(/\/edicoes/, { timeout: 15_000 });
}

test.describe('product tour', () => {
    test('aguarda o ranking, destaca funções correspondentes e bloqueia a página', async ({ page }) => {
        await entrarComoAdmin(page);
        let liberarResposta;
        const respostaPendente = new Promise((resolve) => { liberarResposta = resolve; });
        await page.route('**/api/v1/ranking**', async (route) => {
            await respostaPendente;
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify([{
                    id_turma: 91,
                    nome_turma: 'Turma tutorial',
                    nome_fantasia_turma: 'Manhã',
                    nome_categoria: 'Categoria tutorial',
                    pontuacao_turma: 12,
                    pontuacao_bruta: 12,
                    pontuacao_liquida: 12,
                }]),
            });
        });
        await page.route('**/api/v1/categorias**', async (route) => route.fulfill({
            status: 200, contentType: 'application/json', body: JSON.stringify([{ nome_categoria: 'Categoria tutorial' }]),
        }));
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('ranking?id=999', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('.sgi-tour-root')).toHaveCount(0);
        liberarResposta();

        const root = page.locator('dialog.sgi-tour-root');
        const card = root.locator('.sgi-tour-dialog');
        await expect(root).toBeVisible();
        await expect(card).toContainText('Filtrar por categoria');
        await expect(card).toContainText('Use estas opções para consultar a classificação de cada categoria.');
        await expect(page.locator('#filtrosMob')).toHaveClass(/sgi-tour-highlight/);
        const bounds = await card.boundingBox();
        expect(bounds.x).toBeGreaterThanOrEqual(0);
        expect(bounds.x + bounds.width).toBeLessThanOrEqual(390);
        expect(bounds.y).toBeGreaterThanOrEqual(0);
        expect(bounds.y + bounds.height).toBeLessThanOrEqual(844);

        await page.evaluate(() => { window.__tourPrintCalls = 0; window.print = () => { window.__tourPrintCalls += 1; }; });
        const printBounds = await page.locator('.sgi-ranking-page .btn-imprimir:visible').boundingBox();
        await page.mouse.click(printBounds.x + printBounds.width / 2, printBounds.y + printBounds.height / 2);
        expect(await page.evaluate(() => window.__tourPrintCalls)).toBe(0);
        await expect(root).toBeVisible();

        await card.getByRole('button', { name: 'Continuar' }).click();
        await expect(card).toContainText('Classificação da turma');
        await expect(card).toContainText('pontuações bruta e líquida');
        await expect(page.locator('#listaMob [data-sgi-index="0"] .card-turma')).toHaveClass(/sgi-tour-highlight/);
        await card.getByRole('button', { name: 'Continuar' }).click();
        await expect(card).toContainText('Histórico de pontos');
        await expect(page.locator('#listaMob [data-sgi-index="0"] [data-sgi-action="history-ranking"]')).toHaveClass(/sgi-tour-highlight/);
        await card.getByRole('button', { name: 'Cancelar' }).click();
        await expect(root).toHaveCount(0);
        await expect(page.locator('html')).not.toHaveClass(/sgi-tour-open/);
        await expect(page.locator('#listaMob .btn-categoria')).toBeEnabled();

        await page.getByRole('button', { name: 'Ver tutorial desta página' }).click();
        await expect(card).toContainText('Filtrar por categoria');
        for (let i = 0; i < 3; i += 1) await card.getByRole('button', { name: 'Continuar' }).click();
        await expect(card.getByRole('button', { name: 'Concluir' })).toBeVisible();
        await expect(card.getByRole('button', { name: 'Continuar' })).toHaveCount(0);
        await expect(card.getByRole('button', { name: 'Cancelar' })).toHaveCount(0);
        await card.getByRole('button', { name: 'Concluir' }).click();
        await expect(root).toHaveCount(0);
    });

    test('login administrativo e login do aluno não mostram guia nem botão de ajuda', async ({ page }) => {
        for (const path of ['login', 'aluno/login']) {
            await page.goto(path, { waitUntil: 'domcontentloaded' });
            await expect(page.locator('#sgi-tour-help')).toHaveCount(0);
            await expect(page.locator('.sgi-tour-root')).toHaveCount(0);
        }
    });
});
