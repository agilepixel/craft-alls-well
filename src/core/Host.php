<?php

namespace AgilePixel\CraftAllsWell\core;

use PDO;

/**
 * Who this site is, as the Craft version it runs on answers. Everything under
 * core/ asks this and Facts rather than Craft, so that the next major version
 * of Craft needs other answers and nothing else.
 */
interface Host
{
    /**
     * An environment variable (or one of Craft's secrets) as text, whatever
     * type Craft makes of it. Null when it isn't set.
     */
    public function env(string $name): ?string;

    /**
     * @return array<mixed> config/alls-well.php.
     */
    public function fileSettings(): array;

    /**
     * The primary site's address, when it is the same in every request and in
     * the console. Null when it isn't, or is none the internet could use.
     */
    public function address(): ?string;

    public function siteName(): ?string;

    /**
     * The environment's name, if it was given one on purpose, and not one
     * guessed from the host name.
     */
    public function environmentName(): ?string;

    public function version(): string;

    public function isMultisite(): bool;

    /**
     * Every installed plugin, disabled ones too.
     *
     * @return iterable<array{handle: string, name: string, version: ?string, package: string, enabled: bool}>
     */
    public function plugins(): iterable;

    /**
     * @return iterable<array{id: int|string, login: string, registered_at?: mixed}>
     */
    public function administrators(): iterable;

    /**
     * The primary database, for its type and version.
     */
    public function pdo(): ?PDO;

    public function log(string $message): void;
}
