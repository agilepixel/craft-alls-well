<?php

namespace AgilePixel\CraftAllsWell\console\controllers;

use AgilePixel\CraftAllsWell\console\Command;
use yii\console\ExitCode;

/**
 * Reports to All's Well. Run it every hour from cron.
 */
final class ReportController extends Command
{
    /**
     * @var bool Whether to report even when none is due.
     */
    public bool $manual = false;

    /**
     * @var bool Whether to say how it went, even when nothing needs fixing.
     */
    public bool $verbose = false;

    public function options($actionID): array
    {
        return [...parent::options($actionID), 'manual', 'verbose'];
    }

    /**
     * @return array<string, string>
     */
    public function optionAliases(): array
    {
        return ['v' => 'verbose'] + parent::optionAliases();
    }

    /**
     * Reports to All's Well when a report is due. It prints nothing unless
     * something needs fixing, so that cron has nothing to email.
     */
    public function actionIndex(): int
    {
        $wiring = $this->wiring();
        if (! $this->manual && ! $this->isTerminal()) {
            $wiring->table->stampCron();
        }

        $result = $wiring->runner()->report($this->manual);

        if ($result->needsAttention() || $this->verbose || $this->isTerminal()) {
            return $this->say($result);
        }

        return $result->isSuccess() ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }
}
