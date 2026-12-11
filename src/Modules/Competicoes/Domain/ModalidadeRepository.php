<?php

declare(strict_types=1);

namespace App\Modules\Competicoes\Domain;

interface ModalidadeRepository
{
    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function list(array $filters): array;

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int;

    /** @param array<string, mixed> $data @return list<int> */
    public function createInAllCategories(array $data): array;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool;

    public function deactivate(int $id): bool;
}
