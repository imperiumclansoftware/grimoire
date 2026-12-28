<?php

declare(strict_types=1);

namespace App\Support;

/** Lecture typée d'une ligne SQL (DBAL renvoie du « mixed »). */
final readonly class Row
{
    /** @param array<string, mixed> $data */
    public function __construct(private array $data)
    {
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<self>
     */
    public static function all(array $rows): array
    {
        return array_map(static fn (array $row): self => new self($row), $rows);
    }

    public function str(string $key): string
    {
        return $this->strOrNull($key) ?? '';
    }

    public function strOrNull(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return \is_scalar($value) ? (string) $value : null;
    }

    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    public function bool(string $key): bool
    {
        return \in_array($this->data[$key] ?? null, [true, 1, '1', 't'], true);
    }

    public function float(string $key): float
    {
        return $this->floatOrNull($key) ?? 0.0;
    }

    public function floatOrNull(string $key): ?float
    {
        $value = $this->data[$key] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /** @return array<mixed> */
    public function json(string $key): array
    {
        $value = json_decode($this->str($key), true);

        return \is_array($value) ? $value : [];
    }
}
