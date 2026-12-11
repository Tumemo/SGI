<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Sincronizacao;

use App\Modules\Sincronizacao\Domain\RecoveryAction;
use PHPUnit\Framework\TestCase;

final class RecoveryActionTest extends TestCase
{
    public function testCanonicalPathUsesOnlyTheOperationFromTheFile(): void
    {
        self::assertSame('/api/v1/resultados', RecoveryAction::canonicalPath('http://anterior.test:8081/sgi/api/lancar_resultado.php'));
        self::assertSame('/api/v1/pontos', RecoveryAction::canonicalPath('/api/v1/pontos'));
        self::assertSame('partidas.snapshot', RecoveryAction::route('PUT', RecoveryAction::canonicalPath('/api/partidas.php')));
        $this->expectException(\InvalidArgumentException::class);
        RecoveryAction::canonicalPath('https://anterior.test/sgi/api/v1/pontos?id_jogo=5');
    }

    public function testOnlyActionsWithTransactionalReceiptsCanBeRecovered(): void
    {
        self::assertSame('ponto.post', RecoveryAction::route('POST', '/api/v1/pontos'));
        self::assertSame('ocorrencias.put', RecoveryAction::route('PUT', '/api/v1/ocorrencias'));
        self::assertSame('chaveamentos.post', RecoveryAction::route('POST', '/api/v1/chaveamentos'));
        $this->expectException(\InvalidArgumentException::class);
        RecoveryAction::route('POST', '/api/v1/usuarios');
    }
}
