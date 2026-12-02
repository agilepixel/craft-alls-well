<?php

namespace AgilePixel\CraftAllsWell\console\controllers;

use AgilePixel\AllsWell\Support\StatusLines;
use AgilePixel\CraftAllsWell\console\Command;
use yii\console\ExitCode;

/**
 * Shows how the site reports to All's Well.
 */
final class StatusController extends Command
{
    /**
     * Shows the connection, the last result and what needs fixing. It sends nothing.
     */
    public function actionIndex(): int
    {
        $wiring = $this->wiring();
        $status = $wiring->runner()->status();

        foreach (StatusLines::lines($status) as [$name, $value]) {
            $this->stdout($name.': '.$value.PHP_EOL);
        }
        $cronAt = $wiring->table->cronAt();
        $this->stdout('environment: '.($wiring->host->environmentName() ?? '-').PHP_EOL);
        $visits = $wiring->schedule()->visitsCanReport();
        $this->stdout('visits can report: '.($visits === null ? '-' : ($visits ? 'yes' : 'no')).PHP_EOL);
        $this->stdout('cron last ran: '.($cronAt === null ? '-' : gmdate('Y-m-d\TH:i:s\Z', $cronAt)).PHP_EOL);

        $errors = $status['errors'];
        $this->stdout('errors:'.($errors === [] ? ' -' : '').PHP_EOL);
        foreach ($errors as $error) {
            $this->stdout('  - '.$error.PHP_EOL);
        }

        return ExitCode::OK;
    }
}
