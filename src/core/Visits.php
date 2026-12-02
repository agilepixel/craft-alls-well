<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * Whether a visit should send a report. Visits stand in for cron until there
 * is one, and for a cron that has missed a run.
 */
final class Visits
{
    /**
     * How long after All's Well refused a report visits try another, where
     * nothing else says to wait.
     */
    private const REFUSED = 3600;

    public function __construct(
        private readonly Runs $runs,
        private readonly Schedule $schedule,
        private readonly Settings $settings,
        private readonly int $now,
    ) {}

    /**
     * @param  array<string, mixed>  $status  As Reporter::status() has it.
     */
    public function areDue(array $status): bool
    {
        $next = $status['next_report_at'];
        if ($next === null || ! $this->settings->webFallback || $this->wasRefused($status)) {
            return false;
        }
        if ($this->schedule->hasCron()) {
            return $this->now >= $next + Schedule::GRACE;
        }

        return $this->now >= ($this->runs->isDue() ? $status['backoff_until'] : $next);
    }

    /**
     * A refused report has no back-off, and stays due: cron tries it again
     * once an hour, and visits would every minute.
     *
     * @param  array<string, mixed>  $status
     */
    private function wasRefused(array $status): bool
    {
        $at = $status['last_attempt_at'];

        return $at !== null
            && intdiv((int) $status['last_status'], 100) !== 2
            && $status['backoff_until'] <= $at
            && $this->now - $at < self::REFUSED;
    }
}
