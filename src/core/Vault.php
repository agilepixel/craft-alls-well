<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * Encrypts what must not be read from a database dump.
 */
interface Vault
{
    public function hasKey(): bool;

    public function seal(string $secret): string;

    /**
     * @return string|null Null when it was sealed with another key.
     */
    public function open(string $sealed): ?string;
}
