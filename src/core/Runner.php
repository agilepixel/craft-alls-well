<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Connect\AuthorizationRequest;
use AgilePixel\AllsWell\Reporter;
use AgilePixel\AllsWell\Result;
use AgilePixel\AllsWell\Support\ClassName;
use Closure;
use SensitiveParameter;
use Throwable;

/**
 * Uses the reporter, one process at a time. A report that finds another under
 * way leaves it to that one; connecting and disconnecting wait a little. Only
 * authorizationRequest() can throw.
 */
final class Runner
{
    /**
     * How often to try for the claim, a quarter of a second apart.
     */
    public const PATIENCE = 40;

    /**
     * The same where someone may be waiting for a page.
     */
    private const SHORT_PATIENCE = 8;

    private const PAUSE = 250_000;

    private const UNDER_WAY = 'Another report is under way.';

    private const NOTHING_SENT = "The database couldn't be used, so nothing was sent.";

    private readonly Closure $pause;

    /**
     * @param  Closure(): Reporter  $reporter
     * @param  Closure(): mixed|null  $pause  Waits between tries.
     */
    public function __construct(
        private readonly Closure $reporter,
        private readonly Claim $claim,
        private readonly Runs $runs,
        ?Closure $pause = null,
    ) {
        $this->pause = $pause ?? fn () => usleep(self::PAUSE);
    }

    /**
     * Report if one is due, or if something changed since the last one.
     *
     * @param  bool  $manual  Whether someone asked for it, due or not.
     */
    public function report(bool $manual = false): Result
    {
        return $this->alone(
            0,
            new Result(Result::SKIPPED, self::UNDER_WAY),
            new Result(Result::FAILED, self::NOTHING_SENT),
            fn (Reporter $reporter) => $this->sayingEverything(fn (bool $changed) => $reporter->report(match (true) {
                $manual => 'manual',
                $changed => 'changed',
                default => 'scheduled',
            })),
        );
    }

    public function connect(): Result
    {
        return $this->connecting(fn (Reporter $reporter) => $reporter->connect());
    }

    public function connectWithCredential(#[SensitiveParameter] string $credential): Result
    {
        return $this->connecting(fn (Reporter $reporter) => $reporter->connectWithCredential($credential));
    }

    /**
     * Why this site can't be connected from a screen, or null when it can.
     */
    public function connectProblem(): ?string
    {
        try {
            return ($this->reporter)()->connectProblem();
        } catch (Throwable $e) {
            return self::unexpected($e)->message();
        }
    }

    /**
     * @param  string  $returnUrl  Where the browser comes back to.
     *
     * @throws Throwable When PHP has no source of randomness.
     */
    public function authorizationRequest(string $returnUrl): AuthorizationRequest
    {
        return ($this->reporter)()->authorizationRequest($returnUrl);
    }

    /**
     * @param  mixed  $state  As it came back.
     * @param  mixed  $code  As it came back.
     */
    public function connectWithCode(AuthorizationRequest $request, mixed $state, #[SensitiveParameter] mixed $code): Result
    {
        return $this->connecting(fn (Reporter $reporter) => $reporter->connectWithCode($request, $state, $code));
    }

    public function disconnect(): Result
    {
        return $this->byHand(fn (Reporter $reporter) => $reporter->disconnect());
    }

    /**
     * Say that the plugin was turned on or off.
     *
     * @param  string  $reason  activated or deactivated.
     */
    public function announce(string $reason): Result
    {
        return $this->alone(
            self::SHORT_PATIENCE,
            new Result(Result::SKIPPED, self::UNDER_WAY),
            new Result(Result::FAILED, self::NOTHING_SENT),
            fn (Reporter $reporter) => $reason === 'activated'
                ? $this->sayingEverything(fn () => $reporter->report($reason))
                : $reporter->report($reason),
        );
    }

    /**
     * @return array<string, mixed> As Reporter::status() has it.
     */
    public function status(): array
    {
        try {
            return ($this->reporter)()->status();
        } catch (Throwable $e) {
            return [
                'mode' => null, 'site_url' => null, 'origin' => null, 'dashboard_url' => null, 'connected' => false, 'paused' => null,
                'last_report_at' => null, 'last_attempt_at' => null, 'last_status' => null, 'last_error' => null, 'backoff_until' => 0,
                'next_report_at' => null, 'errors' => [self::unexpected($e)->message()], 'persistent' => true,
            ];
        }
    }

    /**
     * Send a report that says everything, so that nothing is due after it.
     *
     * @param  Closure(bool): Result  $send  Is told whether something was.
     */
    private function sayingEverything(Closure $send): Result
    {
        $changed = $this->runs->isDue();
        if ($changed) {
            // Before it is sent, so a change made meanwhile isn't cleared with it.
            $this->runs->clearDue();
        }

        $result = $send($changed);

        if ($changed && $result->outcome() !== Result::SENT) {
            $this->runs->markDue();
        }

        return $result;
    }

    /**
     * @param  Closure(Reporter): Result  $use
     */
    private function connecting(Closure $use): Result
    {
        return $this->byHand(fn (Reporter $reporter) => $this->sayingEverything(fn () => $use($reporter)));
    }

    /**
     * @param  Closure(Reporter): Result  $use
     */
    private function byHand(Closure $use): Result
    {
        return $this->alone(
            self::PATIENCE,
            new Result(Result::FAILED, 'A report is under way. Try again in a minute.', null, true),
            new Result(Result::FAILED, self::NOTHING_SENT, null, true),
            $use,
        );
    }

    /**
     * @param  Closure(Reporter): Result  $use
     */
    private function alone(int $patience, Result $busy, Result $broken, Closure $use): Result
    {
        try {
            if (! $this->take($patience)) {
                return $busy;
            }
        } catch (NoTable) {
            // Which the reporter knows how to say.
            return $this->safely($use);
        } catch (Throwable) {
            return $broken;
        }

        try {
            return $this->safely($use);
        } finally {
            $this->release();
        }
    }

    /**
     * @throws Throwable
     */
    private function take(int $patience): bool
    {
        while (! $this->claim->take()) {
            if ($patience-- <= 0) {
                return false;
            }
            ($this->pause)();
        }

        return true;
    }

    private function release(): void
    {
        try {
            $this->claim->release();
        } catch (Throwable) {
            return;
        }
    }

    /**
     * @param  Closure(Reporter): Result  $use
     */
    private function safely(Closure $use): Result
    {
        try {
            return $use(($this->reporter)());
        } catch (Throwable $e) {
            return self::unexpected($e);
        }
    }

    private static function unexpected(Throwable $e): Result
    {
        return new Result(Result::FAILED, 'Unexpected error ('.ClassName::of($e).').', null, true);
    }
}
