<?php

namespace AgilePixel\CraftAllsWell\console\controllers;

use AgilePixel\CraftAllsWell\console\Command;
use craft\helpers\Console;
use SensitiveParameter;
use yii\console\ExitCode;

/**
 * Connects the site to All's Well.
 */
final class ConnectController extends Command
{
    /**
     * Connects the site, or resumes a connection it has.
     *
     * @param  string|null  $credential  A site token or your team's enrolment key. Leave it out to be asked,
     *                                   which keeps it out of the shell's history.
     */
    public function actionIndex(#[SensitiveParameter] ?string $credential = null): int
    {
        $wiring = $this->wiring();
        $runner = $wiring->runner();
        $status = $runner->status();

        if ($credential === null && $status['mode'] === 'stored' && ! $status['connected'] && $status['errors'] === [] && $this->canAsk()) {
            $credential = $this->passwordPrompt(['label' => 'Site token or enrolment key:', 'confirm' => false]);
        }

        $code = $this->say($credential === null ? $runner->connect() : $runner->connectWithCredential($credential));
        $step = $wiring->schedule()->step();
        if ($code === ExitCode::OK && $step !== null) {
            $this->stdout($step.PHP_EOL, Console::FG_YELLOW);
        }

        return $code;
    }
}
