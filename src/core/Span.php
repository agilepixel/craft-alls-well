<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * A stretch of time, in words.
 */
final class Span
{
    private function __construct() {}

    public static function ago(int $seconds): string
    {
        return $seconds < 60 ? 'just now' : self::words($seconds).' ago';
    }

    public static function soon(int $seconds): string
    {
        return $seconds < 60 ? 'now' : 'in '.self::words($seconds);
    }

    private static function words(int $seconds): string
    {
        [$size, $unit] = match (true) {
            $seconds < 3600 => [60, 'minute'],
            $seconds < 2 * 86400 => [3600, 'hour'],
            default => [86400, 'day'],
        };
        $many = intdiv($seconds, $size);

        return $many.' '.$unit.($many === 1 ? '' : 's');
    }
}
