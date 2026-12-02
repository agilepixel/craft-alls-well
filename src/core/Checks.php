<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Checks\CheckResult;
use Closure;

/**
 * The plugin's own checks. A fail at high alerts the team, so only what is
 * dangerous fails; what usually means something was forgotten warns.
 */
final class Checks
{
    private const NAMES_LIMIT = 250;

    private function __construct() {}

    /**
     * @return array<string, Closure(): CheckResult>
     */
    public static function make(Facts $facts, Settings $settings, Schedule $schedule, Advice $advice): array
    {
        $production = $settings->isProduction();

        return [
            'craft.dev_mode' => fn () => self::off('Dev mode is off', 'high', $facts->devMode(), $production ? 'fail' : 'info'),
            'craft.security_key' => fn () => $facts->hasSecurityKey()
                ? CheckResult::pass('Security key is set', 'high', true)
                : CheckResult::fail('Security key is set', 'high', false, $advice->securityKey.'. It signs cookies and encrypts saved secrets.'),
            'craft.critical_updates' => fn () => self::criticalUpdates($facts->criticalUpdates()),
            'craft.registration' => fn () => self::off('Registration does not open the control panel', 'high', $facts->openRegistration(), 'fail', 'Anyone can register, and the default user group can open the control panel.'),
            'craft.admin_changes' => fn () => self::off('Admin changes are not allowed', 'medium', $facts->allowsAdminChanges(), $production ? 'warn' : 'info'),
            'craft.test_email' => fn () => self::off('Email goes to its recipients', 'medium', $facts->divertsEmail(), $production ? 'warn' : 'info', $advice->divertedEmail),
            'craft.https' => fn () => self::off('The site is served over https', 'medium', ! str_starts_with(strtolower((string) $settings->siteUrl), 'https://'), 'warn'),
            'craft.migrations' => fn () => self::off('Migrations are up to date', 'medium', $facts->migrationsPending(), 'warn', $advice->migrations),
            'craft.project_config' => fn () => self::off('Project config is applied', 'medium', $facts->projectConfigPending(), 'warn', $advice->projectConfig),
            'craft.queue' => fn () => self::failedJobs($facts->failedJobs()),
            'craft.licences' => fn () => self::licences($facts->licenceIssues()),
            'addon.schedule' => fn () => $schedule->check(),
            'craft.live' => fn () => CheckResult::info('Site is online', 'low', $facts->isLive()),
            'craft.environment' => fn () => CheckResult::info('Environment', 'low', $settings->environment),
            'craft.backup' => fn () => self::backup($facts->newestBackup()),
        ];
    }

    private static function off(string $label, string $severity, bool $on, string $status, ?string $detail = null): CheckResult
    {
        if (! $on) {
            return CheckResult::pass($label, $severity, false);
        }

        return match ($status) {
            'fail' => CheckResult::fail($label, $severity, true, $detail),
            'warn' => CheckResult::warn($label, $severity, true, $detail),
            default => CheckResult::info($label, $severity, true, $detail),
        };
    }

    /**
     * @param  list<string>|null  $names
     */
    private static function criticalUpdates(?array $names): CheckResult
    {
        $label = 'No critical updates are waiting';

        if ($names === null) {
            return CheckResult::info($label, 'high', null, 'Nothing has looked for updates here lately.');
        }

        return $names === []
            ? CheckResult::pass($label, 'high')
            : CheckResult::fail($label, 'high', self::list($names), 'Update these soon: their authors marked the waiting update as critical.');
    }

    private static function failedJobs(?int $failed): CheckResult
    {
        $label = 'No queue jobs have failed';

        if ($failed === null) {
            return CheckResult::info($label, 'medium', null, 'This queue does not say how many have.');
        }

        return $failed > 0 ? CheckResult::warn($label, 'medium', $failed) : CheckResult::pass($label, 'medium', 0);
    }

    /**
     * @param  list<string>  $names
     */
    private static function licences(array $names): CheckResult
    {
        $label = 'Licences are in order';

        return $names === []
            ? CheckResult::pass($label, 'medium')
            : CheckResult::warn($label, 'medium', self::list($names));
    }

    private static function backup(?int $at): CheckResult
    {
        return CheckResult::info('Newest database backup', 'low', $at === null ? null : gmdate('Y-m-d', $at), $at === null ? 'None was made here. Backups made elsewhere are not seen.' : null);
    }

    /**
     * @param  list<string>  $names
     */
    private static function list(array $names): string
    {
        $list = implode(', ', $names);

        return strlen($list) > self::NAMES_LIMIT ? mb_strcut($list, 0, self::NAMES_LIMIT).'…' : $list;
    }
}
