<?php

namespace AgilePixel\CraftAllsWell\craft;

/**
 * Hands the answer to the visitor while PHP goes on, where the server can:
 * PHP-FPM, LiteSpeed and FrankenPHP, and not Apache's own PHP. For the end of
 * the request, where Craft has closed the session: an open one would hold up
 * the visitor's next page.
 */
final class Hangup
{
    private const WAYS = ['fastcgi_finish_request', 'litespeed_finish_request'];

    private function __construct() {}

    public static function isPossible(): bool
    {
        return array_filter(self::WAYS, function_exists(...)) !== [];
    }

    public static function now(): void
    {
        ignore_user_abort(true);

        foreach (self::WAYS as $finish) {
            if (function_exists($finish)) {
                $finish();

                return;
            }
        }
    }
}
