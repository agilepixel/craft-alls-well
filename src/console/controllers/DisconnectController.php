<?php

namespace AgilePixel\CraftAllsWell\console\controllers;

use AgilePixel\CraftAllsWell\console\Command;
use craft\helpers\Console;
use yii\console\ExitCode;

/**
 * Stops the site reporting to All's Well.
 */
final class DisconnectController extends Command
{
    /**
     * @var bool Whether to do it without asking.
     */
    public bool $force = false;

    public function options($actionID): array
    {
        return [...parent::options($actionID), 'force'];
    }

    /**
     * @return array<string, string>
     */
    public function optionAliases(): array
    {
        return ['f' => 'force'] + parent::optionAliases();
    }

    /**
     * Tells All's Well the site is going, and stops reporting until it is
     * connected again. All's Well then marks it Down and alerts your team.
     */
    public function actionIndex(): int
    {
        if (! $this->force && ! $this->interactive) {
            $this->stderr('Use --force to disconnect without being asked.'.PHP_EOL, Console::FG_RED);

            return ExitCode::USAGE;
        }
        if (! $this->force && ! $this->confirm("Stop reporting to All's Well? It will mark the site Down and alert your team.")) {
            return ExitCode::OK;
        }

        return $this->say($this->wiring()->runner()->disconnect());
    }
}
