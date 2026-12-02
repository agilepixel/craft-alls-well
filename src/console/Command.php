<?php

namespace AgilePixel\CraftAllsWell\console;

use AgilePixel\AllsWell\Result;
use AgilePixel\CraftAllsWell\craft\Wiring;
use craft\console\Controller;
use craft\helpers\Console;
use yii\console\ExitCode;

/**
 * What the plugin's commands share.
 */
abstract class Command extends Controller
{
    protected function wiring(): Wiring
    {
        return new Wiring;
    }

    /**
     * Whether a person is reading, rather than cron.
     */
    protected function isTerminal(): bool
    {
        return stream_isatty(STDOUT);
    }

    /**
     * Whether someone can answer.
     */
    protected function canAsk(): bool
    {
        return $this->interactive && $this->isTerminal() && stream_isatty(STDIN);
    }

    protected function say(Result $result): int
    {
        if ($result->isSuccess()) {
            $this->stdout($result->message().PHP_EOL, $result->outcome() === Result::SKIPPED ? Console::RESET : Console::FG_GREEN);

            return ExitCode::OK;
        }

        $this->stderr($result->message().PHP_EOL, Console::FG_RED);

        return ExitCode::UNSPECIFIED_ERROR;
    }
}
