<?php

namespace AgilePixel\CraftAllsWell\core;

use Throwable;

/**
 * The one row the plugin keeps its state in, in the primary database.
 */
interface StateRow
{
    /**
     * @return array{data: string, token: ?string}|null Null when nothing was saved yet.
     *
     * @throws Throwable When it can't be read.
     */
    public function read(): ?array;

    /**
     * @param  string|null  $token  The sealed token; null for none.
     *
     * @throws Throwable When it can't be written.
     */
    public function write(string $data, ?string $token): void;

    /**
     * @return bool Whether the table isn't there.
     *
     * @throws Throwable When the database can't be asked.
     */
    public function isMissing(): bool;
}
