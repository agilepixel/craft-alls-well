<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\AllsWell\Support\ClassName;
use AgilePixel\CraftAllsWell\Addon;
use Closure;
use Craft;
use Throwable;

/**
 * What waits until the request, or the command, is over: nobody should wait
 * for it, and it must not be part of somebody else's transaction.
 */
final class Afterwards
{
    /** @var array<string, Closure(): mixed> */
    private static array $tasks = [];

    private function __construct() {}

    /**
     * @param  string  $name  A task with the same name is replaced.
     * @param  Closure(): mixed  $task
     */
    public static function do(string $name, Closure $task): void
    {
        if (self::$tasks === []) {
            register_shutdown_function(self::run(...));
        }

        self::$tasks[$name] = $task;
    }

    private static function run(): void
    {
        $tasks = self::$tasks;
        self::$tasks = [];

        foreach ($tasks as $task) {
            try {
                $task();
            } catch (Throwable $e) {
                Craft::warning("All's Well: unexpected error (".ClassName::of($e).').', Addon::HANDLE);
            }
        }
    }
}
