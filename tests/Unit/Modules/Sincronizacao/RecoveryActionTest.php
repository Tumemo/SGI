<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Sincronizacao;

use App\Modules\Sincronizacao\Domain\RecoveryAction;
use PHPUnit\Framework\TestCase;

final class RecoveryActionTest extends TestCase
{
    public function testOnlyActionsWithTransactionalReceiptsCanBeRecovered(): void
    {
        self::assertSame('ponto.post', RecoveryAction::route('POST', '/api/v1/pontos'));
        self::assertSame('ocorrencias.put', RecoveryAction::route('PUT', '/api/v1/ocorrencias'));
        $this->expectException(\InvalidArgumentException::class);
        RecoveryAction::route('POST', '/api/v1/usuarios');
    }
}
