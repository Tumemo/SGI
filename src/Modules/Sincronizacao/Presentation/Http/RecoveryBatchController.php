<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Presentation\Http;

use App\Modules\Acesso\Presentation\Http\CompetitionAccess;
use App\Modules\Acesso\Presentation\Http\OfflineSession;
use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Application\RecoveryBatch;
use App\Modules\Sincronizacao\Domain\RecoveryAccessDenied;
use App\Modules\Sincronizacao\Domain\RecoveryOperation;
use App\Shared\Http\Request;
use App\Shared\Http\RequestHandler;
use App\Shared\Http\Response;

final class RecoveryBatchController
{
    public function __construct(
        private readonly RecoveryBatch $batch,
        private readonly CompetitionAccess $access,
        private readonly RequestHandler $actions,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (($denied = $this->access->authorize()) !== null) {
            return $denied;
        }
        try {
            $raw = $request->rawBody();
            if (strlen($raw) > 2 * 1024 * 1024) {
                return Response::json(['success' => false, 'message' => 'O arquivo de pendências excede o limite de 2 MB.'], 413);
            }
            $package = json_decode($raw, true, 96, JSON_THROW_ON_ERROR);
            $owner = OfflineSession::obterChaveCacheOffline();
            if (!is_array($package) || !in_array($package['schemaVersion'] ?? null, [1, 2, '1', '2'], true)
                || !is_array($package['items'] ?? null) || !array_is_list($package['items']) || count($package['items']) > 1000) {
                throw new \InvalidArgumentException('Versão, estrutura ou quantidade de operações inválida.');
            }
            if (isset($package['owner']) && $package['owner'] !== $owner) {
                return Response::json(['success' => false, 'message' => 'O arquivo pertence a outro operador ou a uma credencial anterior.'], 403);
            }
            $operations = RecoveryOperation::fromPackage($package['items'], $owner);
            $actor = $this->access->context()->userId;
            $preview = (string) $request->query('preview') === '1';

            $report = $this->batch->run(
                $operations,
                $actor,
                $owner,
                $preview,
                fn (int $edition): bool => $this->access->authorize($edition) === null,
                $this->dispatch(...),
            );
            return Response::json(['success' => true] + $report, 200, ['Cache-Control' => 'no-store']);
        } catch (RecoveryAccessDenied $exception) {
            return Response::json(['success' => false, 'message' => $exception->getMessage()], 403);
        } catch (MutationConflict $exception) {
            return Response::json(['success' => false, 'message' => $exception->getMessage()], 409);
        } catch (\InvalidArgumentException|\JsonException $exception) {
            return Response::json(['success' => false, 'message' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            error_log('Falha no lote de recuperação offline: ' . $exception->getMessage());
            return Response::json(['success' => false, 'message' => 'Falha ao verificar ou aplicar o lote de recuperação. Tente novamente.'], 503);
        }
    }

    private function dispatch(RecoveryOperation $operation, string $body): void
    {
        $response = $this->actions->handle(new Request(
            $operation->method,
            $operation->path,
            headers: ['Content-Type' => 'application/json', 'X-SGI-Mutation-Id' => $operation->key],
            rawBody: $body,
            fromRecoveryBatch: true,
        ));
        $result = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR);
        if ($response->status() >= 500) {
            throw new \RuntimeException('A operação do lote falhou com HTTP ' . $response->status());
        }
        if ($response->status() >= 300 || ($result['success'] ?? false) !== true || !empty($result['offline'])) {
            throw new MutationConflict((string) ($result['message'] ?? 'Uma operação do arquivo foi recusada.'));
        }
    }
}
