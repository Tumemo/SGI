<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Sincronizacao;

use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Domain\RecoveryOperation;
use PHPUnit\Framework\TestCase;

final class RecoveryOperationTest extends TestCase
{
    public function testLegacyReferenceCanBeRecoveredFromTheOriginalCreationInThePackage(): void
    {
        $operations = RecoveryOperation::fromPackage([
            $this->child(),
            $this->producer(),
        ], 'operador');
        $child = $operations['operador-child'];
        self::assertSame('operador-parent', $child->parent);
        self::assertSame('temp_7', $child->temporaryId);
        self::assertSame('{"id_ocorrencia":41,"descricao_ocorrencia":"edição"}', $child->dispatchedBody(41));
    }

    public function testLegacyReferenceWithTwoPossibleCreationsIsRefused(): void
    {
        $this->expectException(MutationConflict::class);
        RecoveryOperation::fromPackage([
            $this->child(),
            $this->producer(),
            array_replace($this->producer(), ['headers' => ['X-SGI-Mutation-Id' => 'operador-other']]),
        ], 'operador');
    }

    public function testReplayCannotSubstituteAnIdFromTheFileForAConfirmedId(): void
    {
        $operation = RecoveryOperation::fromPackage([
            array_replace($this->child(), ['dispatchBody' => '{"id_ocorrencia":99,"descricao_ocorrencia":"edição"}']),
            $this->producer(),
        ], 'operador')['operador-child'];
        $this->expectException(MutationConflict::class);
        $operation->dispatchedBody(41);
    }

    /** @return array<string,mixed> */
    private function child(): array
    {
        return [
            'method' => 'PUT', 'url' => '/api/v1/ocorrencias',
            'body' => '{"id_ocorrencia":"temp_7","descricao_ocorrencia":"edição"}',
            'headers' => ['X-SGI-Mutation-Id' => 'operador-child'],
            'dependsOn' => ['mutationId' => 7, 'field' => 'id_ocorrencia'],
        ];
    }

    /** @return array<string,mixed> */
    private function producer(): array
    {
        return [
            'id' => 7, 'method' => 'POST', 'url' => '/api/v1/ocorrencias',
            'body' => '{"descricao_ocorrencia":"original"}',
            'headers' => ['X-SGI-Mutation-Id' => 'operador-parent'],
        ];
    }
}
