<?php

namespace AgilePixel\CraftAllsWell\core;

use Throwable;

/**
 * The right to use the reporter, which one process holds at a time.
 */
interface Claim
{
    /**
     * @return bool Whether it is now held here. Never waits.
     *
     * @throws NoTable When there is nothing to keep the claim in.
     * @throws Throwable When it couldn't be found out.
     */
    public function take(): bool;

    /**
     * Whether it is still held here: one that lapsed may be another's by now.
     */
    public function holds(): bool;

    public function release(): void;
}
