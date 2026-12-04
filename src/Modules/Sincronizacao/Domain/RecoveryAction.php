<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Domain;

use InvalidArgumentException;

final class RecoveryAction
{
    public static function route(string $method, string $path): string
    {
        $routes = [
            'POST /api/v1/resultados' => 'lancar_resultado',
            'POST /api/v1/pontos' => 'ponto.post',
            'PUT /api/v1/pontos' => 'ponto.put',
            'POST /api/v1/ocorrencias' => 'ocorrencias.post',
            'PUT /api/v1/ocorrencias' => 'ocorrencias.put',
            'POST /api/v1/ocorrencias-turmas' => 'ocorrencias_turmas.post',
            'PUT /api/v1/jogos' => 'jogos.put',
            'POST /api/v1/sincronizacao/chaveamento' => 'sincronizar_chaveamento',
        ];

        return $routes[$method . ' ' . $path] ?? throw new InvalidArgumentException('Operação sem recibo de recuperação.');
    }
}
