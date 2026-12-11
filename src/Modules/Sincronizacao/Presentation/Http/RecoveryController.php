<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Presentation\Http;

use App\Shared\Http\AccessGuard;
use App\Modules\Acesso\Presentation\Http\CompetitionAccess;
use App\Modules\Sincronizacao\Domain\MutationConflict;
use App\Modules\Sincronizacao\Domain\MutationIdentity;
use App\Modules\Sincronizacao\Domain\RecoveryAction;
use App\Modules\Sincronizacao\Infrastructure\MysqliMutationStore;
use App\Shared\Http\Request;
use App\Shared\Http\Response;
use App\Shared\Http\Url;

final class RecoveryController
{
    public function __construct(private readonly MysqliMutationStore $store, private readonly CompetitionAccess $access)
    {
    }

    public function __invoke(Request $request): Response
    {
        if (($denied = AccessGuard::authorize([0, 1, 2])) !== null) {
            return $denied;
        }
        try {
            $data = $request->allInput();
            $body = $data['body'] ?? null;
            if (!is_string($body) || strlen($body) > 2 * 1024 * 1024) {
                throw new \InvalidArgumentException('Corpo de recuperação inválido.');
            }
            $path = (string) ($data['path'] ?? '');
            $base = Url::basePath();
            if ($base !== '' && str_starts_with($path, $base . '/')) {
                $path = substr($path, strlen($base));
            }
            $route = RecoveryAction::route((string) ($data['method'] ?? ''), $path);
            $identity = MutationIdentity::create(
                (string) ($data['operationId'] ?? ''),
                (int) ($_SESSION['id_usuario'] ?? $_SESSION['id'] ?? 0),
                $body,
            );
            if ($identity->key === null) {
                throw new \InvalidArgumentException('Identidade de recuperação ausente.');
            }
            $edition = $this->store->recoveryEdition($route, $body);
            if ($edition === null) {
                return Response::json(['success' => false, 'message' => 'Referência da operação ausente ou sem edição verificável.'], 409);
            }
            if (($denied = $this->access->authorize($edition)) !== null) {
                return $denied;
            }
            $receipt = $this->store->receipt($route, $identity);

            return Response::json(['success' => true, 'committed' => $receipt !== null, 'receipt' => $receipt], 200, ['Cache-Control' => 'no-store']);
        } catch (MutationConflict $exception) {
            return Response::json(['success' => false, 'message' => $exception->getMessage()], 409);
        } catch (\InvalidArgumentException|\JsonException $exception) {
            return Response::json(['success' => false, 'message' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            error_log('Falha ao consultar recibo de recuperação: ' . $exception->getMessage());

            return Response::json(['success' => false, 'message' => 'Recibo temporariamente indisponível.'], 503);
        }
    }
}
