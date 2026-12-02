<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\State\State;
use AgilePixel\AllsWell\State\StateStore;
use RuntimeException;
use Throwable;

/**
 * Keeps the state in the plugin's row, with the site token sealed.
 *
 * Teams pull the live database into staging all the time, often with another
 * security key. A token that can't be opened is therefore a problem only at
 * the address and in the environment it was saved for, and not where
 * ALLS_WELL_TOKEN is set. Anywhere else it stands for a connection that is
 * another site's: the state still says whose, so the reporter sees a copy,
 * and the sealed token stays as it is until a connection replaces it.
 */
final class KeptState implements StateStore
{
    /**
     * Stands for a token that is there but can't be opened. It is no token,
     * so nothing would take it for one.
     */
    private const SEALED = 'sealed';

    private const NO_DATABASE = "The database couldn't be read.";

    /**
     * @param  string|null  $siteKey  The site's address, as Url::siteKey() has it.
     * @param  string|null  $environment  The environment's name.
     * @param  bool  $tokenIsSet  Whether ALLS_WELL_TOKEN is what the site reports with.
     */
    public function __construct(
        private readonly StateRow $row,
        private readonly Vault $vault,
        private readonly Advice $advice,
        private readonly ?string $siteKey,
        private readonly ?string $environment,
        private readonly bool $tokenIsSet,
    ) {}

    public function load(): State
    {
        try {
            return $this->open() ?? State::empty();
        } catch (Throwable) {
            return State::empty();
        }
    }

    public function save(State $state): void
    {
        $failed = true;

        try {
            $data = $state->toArray();
            $token = $data['site_token'];
            unset($data['site_token']);

            if ($token === self::SEALED) {
                $this->row->write(json_encode($data, JSON_THROW_ON_ERROR), $this->row->read()['token'] ?? null);
                $failed = false;
            } elseif ($token === null || $this->vault->hasKey()) {
                $this->row->write(json_encode($data, JSON_THROW_ON_ERROR), $token === null ? null : $this->vault->seal($token));
                $failed = false;
            }
        } catch (Throwable) {
            // Whatever it was may name the database or hold the token.
        }

        if ($failed) {
            throw new RuntimeException('The state could not be saved.');
        }
    }

    public function clear(): void
    {
        try {
            $this->row->write('[]', null);
        } catch (Throwable) {
            return;
        }
    }

    public function name(): string
    {
        return "the plugin's table";
    }

    public function isPersistent(): bool
    {
        return true;
    }

    public function problem(): ?string
    {
        try {
            if ($this->row->isMissing()) {
                return "The plugin's table is missing. ".$this->advice->reinstall;
            }
            if ($this->open() === null) {
                return "The saved connection can't be read, because the security key changed since it was made. Connect this site again {$this->advice->screen}.";
            }
        } catch (Throwable) {
            return self::NO_DATABASE;
        }

        return $this->vault->hasKey() ? null : $this->advice->securityKey.', so that the connection can be kept encrypted.';
    }

    public function isUnreadable(): bool
    {
        try {
            return ! $this->row->isMissing() && $this->open() === null;
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * @return State|null Null when a token is saved for this site that can't be opened.
     *
     * @throws Throwable When the row can't be read.
     */
    private function open(): ?State
    {
        $row = $this->row->read();
        $data = $row === null ? null : json_decode($row['data'], true);
        if (! is_array($data)) {
            return State::empty();
        }

        if ($row['token'] === null) {
            return State::fromArray($data);
        }

        $token = $this->vault->hasKey() ? $this->vault->open($row['token']) : null;
        if ($token !== null) {
            return State::fromArray(['site_token' => $token] + $data);
        }

        $saved = State::fromArray(['site_token' => self::SEALED] + $data);
        $isElsewhere = $saved->enrolledSiteKey() !== $this->siteKey || $saved->enrolledEnvironment() !== $this->environment;

        return $isElsewhere || $this->tokenIsSet ? $saved : null;
    }
}
