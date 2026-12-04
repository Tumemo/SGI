<?php

declare(strict_types=1);

namespace App\Modules\Competicoes\Application;

use RuntimeException;

final class EquipeLimiteException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $vagasDisponiveis = null)
    {
        parent::__construct($message);
    }
}
