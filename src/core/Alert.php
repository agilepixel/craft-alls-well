<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\State\State;

/**
 * What an administrator should hear of wherever they are in the control panel.
 */
final class Alert
{
    private function __construct() {}

    /**
     * A copy is paused on purpose, and everyone who works on one knows what it
     * is. Where the live site should be, the same pause means it moved.
     *
     * @param  array<string, mixed>  $status  As Reporter::status() has it.
     * @param  bool  $isUnreadable  Whether a connection is saved for this site that can't be read.
     */
    public static function for(array $status, Settings $settings, Schedule $schedule, Advice $advice, bool $isUnreadable, int $now): ?string
    {
        if ($status['paused'] !== null) {
            return self::paused($status, $settings);
        }
        if (StatusView::isTokenRefused($status)) {
            return "All's Well does not recognise this site's token, so reports are not arriving.";
        }

        $wrong = $isUnreadable ? end($status['errors']) : ($status['errors'][0] ?? null);
        $wasSetUp = $isUnreadable || $status['connected'] || $status['mode'] !== 'stored';
        if ($wrong !== null && $wrong !== false && $wasSetUp) {
            return $settings->isProduction() ? "All's Well reporting has stopped. ".$wrong : null;
        }

        return $status['connected'] ? self::silent($status, $schedule, $advice, $now) : null;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private static function paused(array $status, Settings $settings): ?string
    {
        return match ($status['paused']) {
            State::PAUSED_DISCONNECTED => null,
            State::PAUSED_DELETED => "This site was deleted in All's Well, so it has stopped reporting.",
            State::PAUSED_MOVED => $settings->isProduction() ? "All's Well reporting is paused, because this site was connected at another address." : null,
            State::PAUSED_ENVIRONMENT => $settings->isProduction() ? "All's Well reporting is paused, because this site was connected in another environment." : null,
            default => "All's Well refused this site's reports: ".($status['last_error'] ?? 'its address is another.'),
        };
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private static function silent(array $status, Schedule $schedule, Advice $advice, int $now): ?string
    {
        $since = $status['last_report_at'] === null ? 0 : $now - $status['last_report_at'];
        if ($since >= Schedule::LATE) {
            $why = $status['last_error'] ?? $schedule->step() ?? "Check the cron job that runs {$advice->report}.";

            return "All's Well last had a report from this site ".Span::ago($since).'. '.$why;
        }

        return $schedule->needsCron()
            ? "All's Well gets no more reports from this site until cron runs {$advice->report} every hour."
            : null;
    }
}
