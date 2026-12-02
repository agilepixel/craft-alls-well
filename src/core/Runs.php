<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * What the plugin remembers about its own runs here: nothing of it is true of
 * a copy of the database somewhere else. None of these throws.
 */
interface Runs
{
    /**
     * Whether something changed that the next report should not wait to say.
     */
    public function isDue(): bool;

    public function markDue(): void;

    public function clearDue(): void;

    /**
     * @return int|null When cron last ran the report command, in unix seconds.
     */
    public function cronAt(): ?int;

    /**
     * @return int|null When cron began the runs without a long gap that cronAt() is the last of.
     */
    public function cronSince(): ?int;

    public function stampCron(): void;

    /**
     * @return int|null When a visit last sent a report, in unix seconds.
     */
    public function webAt(): ?int;

    public function stampWeb(): void;

    /**
     * @return string|null The PHP version web requests run, once one was seen.
     */
    public function webPhpVersion(): ?string;

    /**
     * @return bool|null Whether the web server lets a visit send a report, once one was seen.
     */
    public function visitsCanReport(): ?bool;

    /**
     * Keep what only a web request can see.
     */
    public function sawWeb(string $phpVersion, bool $visitsCanReport): void;
}
