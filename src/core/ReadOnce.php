<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * The state row as it was when first read, for looking at it and no more:
 * what is decided on it may be old.
 */
final class ReadOnce implements StateRow
{
    /** @var array{data: string, token: ?string}|false|null */
    private array|false|null $seen = false;

    private ?bool $isMissing = null;

    public function __construct(private readonly StateRow $row) {}

    public function read(): ?array
    {
        if ($this->seen === false) {
            $this->seen = $this->row->read();
        }

        return $this->seen;
    }

    public function write(string $data, ?string $token): void
    {
        $this->row->write($data, $token);
        $this->seen = false;
    }

    public function isMissing(): bool
    {
        return $this->isMissing ??= $this->row->isMissing();
    }
}
