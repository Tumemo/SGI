<?php

declare(strict_types=1);

namespace App\Modules\Sincronizacao\Domain;

use InvalidArgumentException;

final readonly class RecoveryOperation
{
    public const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** @param array<string,mixed> $data
     *  @param array<string,mixed>|null $expected
     *  @param array<string,mixed>|null $receipt
     */
    private function __construct(
        public string $key,
        public string $method,
        public string $path,
        public string $route,
        public string $body,
        public array $data,
        public ?string $dispatchBody,
        public ?array $expected,
        public ?string $parent,
        public ?array $receipt,
        public ?string $temporaryId,
        public ?string $sourceId,
    ) {
    }

    /**
     * @param list<mixed> $items
     * @return array<string, self>
     */
    public static function fromPackage(array $items, string $owner): array
    {
        $creations = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Operação inválida no arquivo.');
            }
            if (strtoupper((string) ($item['method'] ?? '')) !== 'POST' || !is_array($item['headers'] ?? null)) {
                continue;
            }
            $source = self::sourceId($item);
            $key = array_change_key_case($item['headers'])['x-sgi-mutation-id'] ?? null;
            if ($source !== null && is_string($key)) {
                $creations[$source][] = $key;
            }
        }
        $operations = [];
        foreach ($items as $item) {
            $dependency = $item['dependsOn'] ?? null;
            if (is_array($dependency) && !isset($dependency['operationId'])) {
                $source = self::sourceId(['id' => $dependency['mutationId'] ?? null]);
                $matches = $creations[$source] ?? [];
                if (count($matches) === 1) {
                    $item['dependsOn']['operationId'] = $matches[0];
                }
            }
            $operation = self::fromFile($item, $owner);
            if (isset($operations[$operation->key])) {
                throw new MutationConflict('Identidade de operação repetida no arquivo.');
            }
            $operations[$operation->key] = $operation;
        }
        return $operations;
    }

    /** @param array<string,mixed> $item */
    public static function fromFile(array $item, string $owner): self
    {
        $method = $item['method'] ?? null;
        $url = $item['url'] ?? null;
        $body = $item['body'] ?? null;
        $headers = $item['headers'] ?? [];
        $key = is_array($headers) ? (array_change_key_case($headers)['x-sgi-mutation-id'] ?? null) : null;
        if (!is_string($method) || !is_string($url) || !is_string($body) || !is_string($key)
            || !str_starts_with($key, $owner . '-')) {
            throw new InvalidArgumentException('Operação sem corpo JSON ou sem identidade do operador atual.');
        }
        $method = strtoupper($method);
        $path = RecoveryAction::canonicalPath($url);
        $route = RecoveryAction::route($method, $path);
        $data = self::decode($body);
        $dependency = $item['dependsOn'] ?? null;
        $field = self::targetField($route);
        $parent = is_array($dependency) ? ($dependency['operationId'] ?? null) : null;
        $temporaryId = $field !== null && is_string($data[$field] ?? null)
            && preg_match('/^temp_[1-9][0-9]*$/D', $data[$field]) === 1 ? $data[$field] : null;
        if (($temporaryId !== null || $dependency !== null) && ($temporaryId === null || !is_string($parent)
            || !str_starts_with($parent, $owner . '-') || ($dependency['field'] ?? null) !== $field)) {
            throw new MutationConflict('Dependência temporária sem identidade comprovável da criação original.');
        }
        $dispatch = $item['dispatchBody'] ?? null;
        if ($dispatch !== null && !is_string($dispatch)) {
            throw new InvalidArgumentException('Corpo de reenvio inválido.');
        }
        $expected = $item['expectedState'] ?? null;
        if ($expected !== null && !is_array($expected)) {
            throw new InvalidArgumentException('Estado anterior inválido.');
        }
        $receipt = is_array($dependency) ? ($dependency['receipt'] ?? null) : null;
        if ($receipt !== null && !is_array($receipt)) {
            throw new InvalidArgumentException('Recibo de dependência inválido.');
        }
        return new self(
            $key,
            $method,
            $path,
            $route,
            $body,
            $data,
            $dispatch,
            $expected,
            $parent,
            $receipt,
            $temporaryId,
            self::sourceId($item),
        );
    }

    /** @param array<string,mixed> $item */
    private static function sourceId(array $item): ?string
    {
        $source = $item['sourceTemporaryId'] ?? null;
        if (is_string($source) && preg_match('/^temp_[1-9][0-9]*$/D', $source) === 1) {
            return $source;
        }
        $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
        return $id !== false && $id > 0 ? 'temp_' . $id : null;
    }

    public function dispatchedBody(?int $id): string
    {
        $replacement = $this->data;
        if ($this->parent !== null) {
            if ($id === null || $id <= 0) {
                throw new MutationConflict('A criação da dependência ainda não possui recibo verificável.');
            }
            $replacement[self::targetField($this->route)] = $id;
        }
        if ($this->dispatchBody !== null && $this->dispatchBody !== $this->body) {
            if (self::decode($this->dispatchBody) !== $replacement) {
                throw new MutationConflict('O corpo reenviado altera dados além da dependência confirmada.');
            }
            return $this->dispatchBody;
        }
        return $id === null ? $this->body : json_encode((object) $replacement, self::JSON_FLAGS);
    }

    public function producerRoute(): string
    {
        return $this->route === 'ponto.put' ? 'ponto.post' : 'ocorrencias.post';
    }

    private static function targetField(string $route): ?string
    {
        return match ($route) {
            'ponto.put' => 'id_ponto',
            'ocorrencias.put' => 'id_ocorrencia',
            default => null,
        };
    }

    /** @return array<string,mixed> */
    private static function decode(string $body): array
    {
        $decoded = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || !str_starts_with(ltrim($body), '{')) {
            throw new InvalidArgumentException('O corpo da operação deve ser um objeto JSON.');
        }
        return $decoded;
    }
}
