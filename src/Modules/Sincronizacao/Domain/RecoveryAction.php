<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Domain;

use InvalidArgumentException;

final class RecoveryAction
{
    public static function canonicalPath(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['scheme']) && !in_array($parts['scheme'], ['http', 'https'], true))) {
            throw new InvalidArgumentException('Endereço de operação incompatível com a recuperação.');
        }
        $path = $parts['path'] ?? '';
        $position = strpos($path, '/api/');
        if ($position === false) {
            throw new InvalidArgumentException('Rota de recuperação ausente.');
        }
        $path = substr($path, $position);
        return [
            '/api/lancar_resultado.php' => '/api/v1/resultados',
            '/api/ocorrencias.php' => '/api/v1/ocorrencias',
            '/api/ocorrencias_turmas.php' => '/api/v1/ocorrencias-turmas',
            '/api/jogos.php' => '/api/v1/jogos',
            '/api/partidas.php' => '/api/v1/partidas',
            '/api/sincronizar_chaveamento.php' => '/api/v1/sincronizacao/chaveamento',
        ][$path] ?? $path;
    }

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
            'PUT /api/v1/partidas' => 'partidas.snapshot',
            'POST /api/v1/sincronizacao/chaveamento' => 'sincronizar_chaveamento',
            'POST /api/v1/chaveamentos' => 'chaveamentos.post',
        ];

        return $routes[$method . ' ' . $path] ?? throw new InvalidArgumentException('Operação sem recibo de recuperação.');
    }
}
