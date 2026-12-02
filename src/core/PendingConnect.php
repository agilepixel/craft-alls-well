<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Connect\AuthorizationRequest;
use JsonException;

/**
 * A connection someone started in the browser, as their session keeps it
 * until they come back. One piece of text, so that a log of the session can
 * leave it out as one secret.
 */
final class PendingConnect
{
    private function __construct() {}

    /**
     * @throws JsonException
     */
    public static function keep(AuthorizationRequest $request, int|string $person): string
    {
        return json_encode(['person' => (string) $person, 'request' => $request->toArray()], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  mixed  $kept  What keep() gave.
     * @return AuthorizationRequest|null Null when there is none, or it is another person's.
     */
    public static function of(mixed $kept, int|string|null $person): ?AuthorizationRequest
    {
        $kept = is_string($kept) ? json_decode($kept, true) : null;

        return is_array($kept) && $person !== null && ($kept['person'] ?? null) === (string) $person && is_array($kept['request'] ?? null)
            ? AuthorizationRequest::fromArray($kept['request'])
            : null;
    }
}
