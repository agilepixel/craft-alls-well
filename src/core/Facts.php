<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * What the checks look at, as the Craft version the site runs on answers. Any
 * of these may throw: the check that asked fails, and the report still goes.
 */
interface Facts
{
    public function devMode(): bool;

    public function hasSecurityKey(): bool;

    public function allowsAdminChanges(): bool;

    /**
     * Whether all email goes to a test address instead of its recipients.
     */
    public function divertsEmail(): bool;

    public function isLive(): bool;

    public function migrationsPending(): bool;

    public function projectConfigPending(): bool;

    /**
     * @return int|null Null when the queue keeps no count.
     */
    public function failedJobs(): ?int;

    /**
     * What has a critical update waiting, by name.
     *
     * @return list<string>|null Null when Craft hasn't looked yet. Never asks Craft's servers.
     */
    public function criticalUpdates(): ?array;

    /**
     * @return list<string> The names of what has a licence problem.
     */
    public function licenceIssues(): array;

    /**
     * Whether anyone can register themselves into the control panel.
     */
    public function openRegistration(): bool;

    /**
     * @return int|null When Craft last backed its database up, in unix seconds.
     */
    public function newestBackup(): ?int;
}
