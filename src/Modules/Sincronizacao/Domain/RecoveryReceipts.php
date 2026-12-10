<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Domain;

interface RecoveryReceipts
{
    /** @return array{status:int,payload:array<string,mixed>}|null */
    public function receipt(string $route, MutationIdentity $identity, bool $current = false): ?array;

    /** @param array<string,mixed>|null $expected */
    public function guardRecovery(string $route, string $body, ?array $expected): void;

    public function recordMatchSnapshot(MutationIdentity $identity): void;
}
