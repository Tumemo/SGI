<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Competicoes;

use App\Modules\Competicoes\Domain\CronogramaDraftEdits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CronogramaDraftEditsTest extends TestCase
{
    public function testMovePreservaDuracaoEIdentidadeDoCompromisso(): void
    {
        $draft = self::draft();
        $items = CronogramaDraftEdits::apply($draft, [self::move('final', '2032-09-02', '08:00')]);

        self::assertSame($draft['compromissos'][0], $items[0]);
        self::assertSame(array_replace($draft['compromissos'][1], [
            'data_compromisso' => '2032-09-02',
            'inicio_compromisso' => '08:00:00',
            'termino_compromisso' => '08:30:00',
            'id_local' => 2,
        ]), $items[1]);
    }

    #[DataProvider('invalidMoves')]
    public function testRecusaAjustesInvalidos(array $move, string $message): void
    {
        $this->expectExceptionMessage($message);
        CronogramaDraftEdits::apply(self::draft(), [$move]);
    }

    public static function invalidMoves(): iterable
    {
        yield 'dia inexistente' => [self::move('final', '2032-09-31', '08:00'), 'Data ou horário inválido'];
        yield 'fim fora da janela' => [self::move('final', '2032-09-02', '17:31'), 'fora da janela'];
        yield 'dia fora da geração' => [self::move('final', '2032-09-03', '08:00'), 'fora da janela'];
        yield 'bye sem horário' => [self::move('bye', '2032-09-01', '08:00'), 'Compromisso não encontrado'];
        yield 'final antes da origem por meio do bye' => [self::move('final', '2032-09-01', '08:00'), 'descanso mínimo'];
        yield 'fim da origem sem descanso' => [self::move('final', '2032-09-01', '09:30'), 'descanso mínimo'];
        yield 'origem movida para depois da final' => [self::move('origem', '2032-09-02', '09:00'), 'descanso mínimo'];
    }

    public function testAceitaLimitesExatosDeDescansoEJanela(): void
    {
        $items = CronogramaDraftEdits::apply(self::draft(), [self::move('final', '2032-09-01', '09:45')]);
        self::assertSame('10:15:00', $items[1]['termino_compromisso']);

        $items = CronogramaDraftEdits::apply(self::draft(), [self::move('final', '2032-09-02', '17:30')]);
        self::assertSame('18:00:00', $items[1]['termino_compromisso']);
    }

    private static function move(string $tag, string $day, string $start): array
    {
        return ['id_modalidade' => 7, 'chave_tag' => $tag, 'data_compromisso' => $day, 'inicio_compromisso' => $start, 'id_local' => 2];
    }

    private static function draft(): array
    {
        $commitment = ['id_modalidade' => 7, 'id_equipe' => 4, 'id_local' => 1, 'data_compromisso' => '2032-09-01'];
        return [
            'janela' => ['data_inicio' => '2032-09-01', 'data_fim' => '2032-09-02', 'hora_inicio' => '08:00:00', 'hora_fim' => '18:00:00'],
            'descansos' => [7 => 15],
            'compromissos' => [
                $commitment + ['chave_tag' => 'origem', 'inicio_compromisso' => '09:00:00', 'termino_compromisso' => '09:30:00'],
                $commitment + ['chave_tag' => 'final', 'inicio_compromisso' => '11:00:00', 'termino_compromisso' => '11:30:00'],
            ],
            'nos' => [
                ['id_modalidade' => 7, 'chave_tag' => 'origem'],
                ['id_modalidade' => 7, 'chave_tag' => 'bye', 'origem_a_tag' => 'origem'],
                ['id_modalidade' => 7, 'chave_tag' => 'final', 'origem_b_tag' => 'bye'],
            ],
        ];
    }
}
