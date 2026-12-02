<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Checks\CheckResult;

/**
 * What sends this site's reports: cron, as it should be, or visits until it does.
 */
final class Schedule
{
    /**
     * Cron runs hourly, so three missed runs, as All's Well waits for.
     */
    public const LATE = 3 * 3600;

    /**
     * How long visits leave a report that is due to a cron that is there.
     */
    public const GRACE = 3600;

    /**
     * Cron is there once it has run over longer than this. A single run may
     * have been a deploy's.
     */
    private const ESTABLISHED = 1800;

    /**
     * @param  int|null  $cronAt  When cron last ran the report command.
     * @param  int|null  $cronSince  When those runs began.
     * @param  int|null  $webAt  When a visit last sent a report.
     * @param  bool|null  $visits  Whether visits can send reports here; null while nobody knows.
     */
    public function __construct(
        private readonly ?int $cronAt,
        private readonly ?int $cronSince,
        private readonly ?int $webAt,
        private readonly ?bool $visits,
        private readonly int $now,
        private readonly Advice $advice,
    ) {}

    public function hasCron(): bool
    {
        return $this->cronAt !== null
            && ($this->now - $this->cronAt < self::LATE || $this->cronAt - ($this->cronSince ?? $this->cronAt) >= self::ESTABLISHED);
    }

    public function visitsCanReport(): ?bool
    {
        return $this->visits;
    }

    /**
     * Whether nothing reports until cron does.
     */
    public function needsCron(): bool
    {
        return $this->visits === false && ! $this->hasCron();
    }

    /**
     * What is still to be done so that reports go on.
     */
    public function step(): ?string
    {
        if ($this->hasCron()) {
            return null;
        }

        return "Run {$this->advice->report} from cron every hour. ".match ($this->visits) {
            true => 'Until then, reports go out after visits, and a site with none for three hours is marked Down.',
            false => "Nothing else sends reports here, so All's Well will mark the site Down three hours after the last one.",
            null => 'Until then, reports depend on visits, not every server can send them then, and a site with none for three hours is marked Down.',
        };
    }

    /**
     * What sends reports here, in words.
     */
    public function sender(): string
    {
        $cron = $this->cronAt === null || ! $this->hasCron() ? null : Span::ago($this->now - $this->cronAt);
        $isLate = $this->cronAt === null || $this->now - $this->cronAt >= self::LATE;
        $hasVisits = $this->webAt !== null && ($cron === null || $this->webAt > $this->cronAt);

        if ($hasVisits && $isLate) {
            return 'visits, last report '.Span::ago($this->now - $this->webAt).($cron === null ? '' : '; cron last ran '.$cron);
        }

        return $cron === null ? 'nothing yet' : 'cron, last run '.$cron;
    }

    public function check(): CheckResult
    {
        $label = 'Reports are sent by cron';
        $report = $this->advice->report;

        if (! $this->hasCron()) {
            if ($this->visits === false) {
                return CheckResult::warn($label, 'medium', null, "No cron job runs {$report} yet, and visits cannot send reports here, so none follow until one does.");
            }

            $until = $this->visits === null && $this->webAt === null
                ? 'reports depend on visits, and not every server can send them then.'
                : 'reports go out after visits, so a quiet or fully cached site can miss them.';

            return CheckResult::info($label, 'medium', $this->webAt === null ? null : 'visits', "No cron job runs {$report} yet. Until one does, {$until}");
        }
        if ($this->now - $this->cronAt >= self::LATE) {
            return CheckResult::warn($label, 'medium', 'cron', "Cron last ran {$report} at ".gmdate('Y-m-d\TH:i:s\Z', $this->cronAt).'. Check that the cron job is still there and runs every hour.');
        }

        return CheckResult::pass($label, 'medium', 'cron');
    }
}
