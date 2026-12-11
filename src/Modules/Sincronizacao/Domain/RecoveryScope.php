<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Domain;

interface RecoveryScope
{
    /**
     * @param array<string,mixed> $data
     * @return array{edition:int,category:int}|null
     */
    public function resolve(string $route, array $data, bool $current = false): ?array;

    public function lock(int $category): void;

    public function assertAvailable(int $edition, int $category): void;

    /** @param array<string,mixed> $data */
    public function gameOfMatchSnapshot(array $data): int;
}
