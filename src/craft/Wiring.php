<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\AllsWell\Client;
use AgilePixel\AllsWell\Config;
use AgilePixel\AllsWell\Connect\AuthorizationRequest;
use AgilePixel\AllsWell\Http\CurlTransport;
use AgilePixel\AllsWell\Reporter;
use AgilePixel\AllsWell\Result;
use AgilePixel\AllsWell\State\MemoryStateStore;
use AgilePixel\AllsWell\State\StateStore;
use AgilePixel\AllsWell\Support\Credentials;
use AgilePixel\AllsWell\Support\Url;
use AgilePixel\CraftAllsWell\core\Advice;
use AgilePixel\CraftAllsWell\core\Alert;
use AgilePixel\CraftAllsWell\core\Checks;
use AgilePixel\CraftAllsWell\core\ClaimedTransport;
use AgilePixel\CraftAllsWell\core\ConfigFactory;
use AgilePixel\CraftAllsWell\core\KeptState;
use AgilePixel\CraftAllsWell\core\ReadOnce;
use AgilePixel\CraftAllsWell\core\Runner;
use AgilePixel\CraftAllsWell\core\Schedule;
use AgilePixel\CraftAllsWell\core\Settings;
use AgilePixel\CraftAllsWell\core\StateRow;
use AgilePixel\CraftAllsWell\core\StatusView;
use AgilePixel\CraftAllsWell\core\Visits;
use AgilePixel\CraftAllsWell\listeners\AfterVisits;
use AgilePixel\CraftAllsWell\state\StateTable;
use Closure;
use Craft;

/**
 * Puts the core and the Craft 5 layer together.
 */
final class Wiring
{
    public readonly CraftHost $host;

    public readonly StateTable $table;

    /**
     * The address and environment this is, as one word.
     */
    public readonly string $place;

    private readonly Advice $advice;

    private readonly Settings $settings;

    public function __construct()
    {
        $this->host = new CraftHost;
        $this->advice = CraftAdvice::make();
        $this->settings = Settings::from($this->host);
        // A token is one site's whatever the environment is called, and cron may not see the web server's name for it.
        $this->place = hash('sha256', $this->siteKey().'|'.($this->isTokenSet() ? '' : $this->host->environmentName()));
        $this->table = new StateTable($this->place);
    }

    /**
     * @param  int|null  $atMost  The most seconds a request may take, whatever is set.
     */
    public function runner(?int $atMost = null): Runner
    {
        return new Runner(
            fn () => new Reporter($this->config($this->state(), $atMost), new Client(new ClaimedTransport($this->table, new CurlTransport))),
            $this->table,
            $this->table,
        );
    }

    /**
     * The goodbye of a plugin that is being uninstalled. Get it while its
     * table is there, and send it once the table is gone.
     *
     * @param  int  $atMost  The most seconds it may take.
     * @return Closure(): Result
     */
    public function farewell(int $atMost): Closure
    {
        $kept = new MemoryStateStore;
        $kept->save($this->state()->load());
        $reporter = new Reporter($this->config($kept, $atMost), new Client(new CurlTransport));

        return fn (): Result => $reporter->report('uninstalled');
    }

    public function schedule(): Schedule
    {
        return new Schedule(
            $this->table->cronAt(),
            $this->table->cronSince(),
            $this->table->webAt(),
            $this->settings->webFallback ? $this->table->visitsCanReport() : false,
            time(),
            $this->advice,
        );
    }

    /**
     * @param  string  $returnUrl  Where the browser would come back to from All's Well.
     */
    public function statusView(string $returnUrl): StatusView
    {
        $runner = $this->looking();

        return StatusView::make(
            $runner->status(),
            $this->settings,
            $this->schedule(),
            $runner->connectProblem(),
            AuthorizationRequest::canReturnTo($returnUrl, (string) $this->settings->siteUrl),
            time(),
        );
    }

    public function alert(): ?string
    {
        $row = new ReadOnce($this->table);

        return Alert::for($this->looking($row)->status(), $this->settings, $this->schedule(), $this->advice, $this->state($row)->isUnreadable(), time());
    }

    public function visitsAreOn(): bool
    {
        return $this->settings->enabled && $this->settings->webFallback;
    }

    /**
     * Keep what only a web request can see.
     */
    public function sawWeb(): void
    {
        $this->table->sawWeb(PHP_VERSION, AfterVisits::arePossible());
    }

    /**
     * @return string The host people sign in to, such as alls-well.io.
     */
    public function originHost(): string
    {
        return (string) preg_replace('#^https?://#', '', (string) $this->looking()->status()['origin']);
    }

    /**
     * The line for a crontab, on a minute of the site's own.
     */
    public function cronLine(): string
    {
        $script = Craft::getAlias('@root').DIRECTORY_SEPARATOR.'craft';
        $isPlain = preg_match('#^[\w./-]+$#', $script) === 1;

        return (hexdec(substr($this->place, 0, 4)) % 60).' * * * * php '.($isPlain ? $script : escapeshellarg($script)).' alls-well/report';
    }

    public function cronCommand(): string
    {
        return trim($this->advice->report, '`');
    }

    public function visits(): Visits
    {
        return new Visits($this->table, $this->schedule(), $this->settings, time());
    }

    private function config(StateStore $store, ?int $atMost): Config
    {
        return (new ConfigFactory($this->host, $this->settings, $this->advice))->make(
            $store,
            Checks::make(new CraftFacts, $this->settings, $this->schedule(), $this->advice),
            $this->table->webPhpVersion(),
            $atMost,
        );
    }

    /**
     * For what is shown, with fewer questions to the database.
     */
    private function looking(?StateRow $row = null): Runner
    {
        $row ??= new ReadOnce($this->table);

        return new Runner(fn () => new Reporter($this->config($this->state($row), null), new Client(new ClaimedTransport($this->table, new CurlTransport))), $this->table, $this->table);
    }

    private function isTokenSet(): bool
    {
        return Credentials::fromValues($this->settings->token, $this->settings->key)->siteToken() !== null;
    }

    private function state(?StateRow $row = null): KeptState
    {
        return new KeptState(
            $row ?? $this->table,
            new CraftVault,
            $this->advice,
            $this->siteKey(),
            $this->host->environmentName(),
            $this->isTokenSet(),
        );
    }

    private function siteKey(): ?string
    {
        return Url::siteKey((string) $this->settings->siteUrl);
    }
}
