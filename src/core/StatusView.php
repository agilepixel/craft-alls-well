<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\State\State;

/**
 * What the plugin's screen says and offers. It only words what it is given.
 */
final readonly class StatusView
{
    public const GOOD = 'good';

    public const WARNING = 'warning';

    public const BAD = 'bad';

    public const OFF = 'off';

    private const NOT_CONNECTED = 'Not connected';

    /**
     * Connect in the browser, or with a token or key someone types.
     */
    private const CONNECT = ['connect', 'credential'];

    /**
     * @param  string  $tone  GOOD, WARNING, BAD or OFF.
     * @param  list<string>  $problems  What must be put right first.
     * @param  list<array{label: string, text: string, url: ?string, at: ?int}>  $facts
     * @param  list<string>  $actions  Of connect, credential, enrol, resume, report, disconnect and dismiss.
     * @param  string|null  $buttonProblem  Why connecting can't be done in the browser, where it otherwise could.
     * @param  string|null  $step  What is still to be done so that reports go on.
     * @param  bool  $isStepUrgent  Whether no report follows until it is done.
     */
    private function __construct(
        public string $tone,
        public string $headline,
        public ?string $explanation,
        public array $problems,
        public array $facts,
        public array $actions,
        public ?string $buttonProblem,
        public ?string $step,
        public bool $isStepUrgent,
    ) {}

    /**
     * @param  array<string, mixed>  $status  As Reporter::status() has it.
     * @param  string|null  $connectProblem  As Reporter::connectProblem() has it.
     * @param  bool  $canReturn  Whether the browser can come back here from All's Well.
     */
    public static function make(array $status, Settings $settings, Schedule $schedule, ?string $connectProblem, bool $canReturn, int $now): self
    {
        [$tone, $headline, $explanation, $actions] = self::state($status, $settings, $now);
        $problems = $status['errors'];

        $isConnecting = array_intersect($actions, self::CONNECT) !== [];
        if ($isConnecting && $connectProblem !== null) {
            $actions = array_diff($actions, [...self::CONNECT, 'enrol']);
            $problems = array_unique([...$problems, $connectProblem]);
            $tone = self::BAD;
        }

        $buttonProblem = null;
        if (in_array('connect', $actions, true) && ! $canReturn) {
            $actions = array_diff($actions, ['connect']);
            $buttonProblem = "The Connect button needs the control panel to be at this site's own address, {$status['site_url']}. Connect with a site token or enrolment key instead.";
        }

        $sends = $settings->enabled && $status['paused'] === null && $problems === [];
        $step = $sends ? $schedule->step() : null;

        return new self(
            $tone,
            $headline,
            $explanation,
            array_values($problems),
            self::facts($status, $settings, $schedule, $explanation, $now),
            array_values($actions),
            $buttonProblem,
            $step,
            $step !== null && $schedule->needsCron(),
        );
    }

    /**
     * Whether All's Well doesn't know the site's token. A key it doesn't know
     * answers the same, but only a report that was refused is held back for it.
     *
     * @param  array<string, mixed>  $status
     */
    public static function isTokenRefused(array $status): bool
    {
        return $status['connected'] && $status['last_status'] === 401 && $status['backoff_until'] > (int) $status['last_attempt_at'];
    }

    /**
     * For someone who may look and not change anything.
     */
    public function forReaders(): self
    {
        return new self(
            $this->tone,
            $this->headline,
            match (true) {
                $this->problems !== [] => 'An administrator has to put its settings right.',
                $this->headline === self::NOT_CONNECTED => 'An administrator can connect this site.',
                default => $this->explanation,
            },
            [],
            $this->facts,
            [],
            null,
            null,
            false,
        );
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{string, string, ?string, list<string>}
     */
    private static function state(array $status, Settings $settings, int $now): array
    {
        if (! $settings->enabled) {
            return [self::OFF, 'Turned off', 'Reporting is turned off here, by ALLS_WELL_ENABLED or the config file.', []];
        }
        if ($status['paused'] !== null) {
            return self::paused($status);
        }
        if ($status['errors'] !== []) {
            return $status['connected']
                ? [self::BAD, 'Not set up', null, []]
                : [self::BAD, $status['site_url'] === null ? 'Not set up' : self::NOT_CONNECTED, null, self::CONNECT];
        }

        return $status['connected'] ? self::connected($status, $now) : self::unconnected($status);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{string, string, ?string, list<string>}
     */
    private static function connected(array $status, int $now): array
    {
        $actions = ['report', 'disconnect'];
        $since = $status['last_report_at'] === null ? null : $now - $status['last_report_at'];

        return match (true) {
            self::isTokenRefused($status) && $status['mode'] === 'token' => [
                self::BAD, 'Reports are refused', "All's Well does not recognise the token in ALLS_WELL_TOKEN. Set it to this site's token.", ['disconnect'],
            ],
            self::isTokenRefused($status) => [
                self::BAD, 'Reports are refused', "All's Well does not recognise this site's token. Connect this site again.", [...self::CONNECT, 'disconnect'],
            ],
            $since === null => [self::WARNING, 'Connected', 'No report has arrived yet.', $actions],
            $status['last_status'] === 422 => [self::WARNING, 'Connected', $status['last_error'], $actions],
            $since >= Schedule::LATE => [self::WARNING, 'Reports have stopped', "All's Well last had a report ".Span::ago($since).'.', $actions],
            default => [self::GOOD, 'Connected', null, $actions],
        };
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{string, string, ?string, list<string>}
     */
    private static function unconnected(array $status): array
    {
        if ($status['mode'] !== 'key') {
            return [self::OFF, self::NOT_CONNECTED, "Connect this site to All's Well to report its versions, plugins, security checks and administrators.", self::CONNECT];
        }

        return $status['last_error'] === null
            ? [self::OFF, self::NOT_CONNECTED, 'ALLS_WELL_KEY connects this site with the next report.', ['enrol', ...self::CONNECT]]
            : [self::BAD, self::NOT_CONNECTED, $status['last_error'], ['enrol', ...self::CONNECT]];
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{string, string, ?string, list<string>}
     */
    private static function paused(array $status): array
    {
        $isToken = $status['mode'] === 'token';
        $connect = $status['mode'] === 'key' ? ['enrol', ...self::CONNECT] : self::CONNECT;
        $deleted = "This site was deleted in All's Well, so nothing is sent. ";

        return match ($status['paused']) {
            State::PAUSED_DELETED => $isToken
                ? [self::BAD, "Deleted in All's Well", $deleted."Set ALLS_WELL_TOKEN to a new site's token, or remove it.", ['dismiss']]
                : [self::BAD, "Deleted in All's Well", $deleted.'Connect it again to add it as a new site.', [...$connect, 'dismiss']],
            State::PAUSED_DISCONNECTED => $isToken
                ? [self::OFF, 'Disconnected', 'Nothing is sent until reporting is turned back on.', ['resume']]
                : [self::OFF, 'Disconnected', 'Nothing is sent until this site is connected again.', $connect],
            State::PAUSED_MOVED => [
                self::WARNING, 'Paused', 'This site was connected at another address, so this may be a copy, and nothing is sent. If the site moved here, connect it again.', self::CONNECT,
            ],
            State::PAUSED_ENVIRONMENT => [
                self::WARNING, 'Paused', 'This site was connected in another environment, so this may be a copy, and nothing is sent. If the environment was only renamed, connect it again.', self::CONNECT,
            ],
            default => [self::BAD, 'Paused', $status['last_error'] ?? "All's Well refused a report from this site's address.", ['resume', 'disconnect']],
        };
    }

    /**
     * @param  array<string, mixed>  $status
     * @return list<array{label: string, text: string, url: ?string, at: ?int}>
     */
    private static function facts(array $status, Settings $settings, Schedule $schedule, ?string $explanation, int $now): array
    {
        $facts = [];
        $add = function (string $label, ?string $text, ?string $url = null, ?int $at = null) use (&$facts): void {
            if ($text !== null) {
                $facts[] = ['label' => $label, 'text' => $text, 'url' => $url, 'at' => $at];
            }
        };

        $add("Site in All's Well", $status['dashboard_url'], $status['dashboard_url']);
        $add('Address', $status['site_url']);
        $add('Environment', $settings->environment ?? 'not named');

        if ($status['connected']) {
            $add('Connected with', match ($status['mode']) {
                'token' => 'ALLS_WELL_TOKEN',
                'key' => 'ALLS_WELL_KEY',
                default => null,
            });

            $last = $status['last_report_at'];
            $next = $status['next_report_at'];
            $add('Last report', $last === null ? 'not yet' : Span::ago($now - $last), null, $last);
            $add('Next report', match (true) {
                $next === null || $schedule->needsCron() => null,
                $next <= $now => 'now due',
                default => Span::soon($next - $now),
            }, null, $next);
            $add('Scheduled by', $schedule->sender());
            $add('Last problem', $status['last_error'] === $explanation ? null : $status['last_error']);
        }

        return $facts;
    }
}
