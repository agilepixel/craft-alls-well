<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Http\Response;
use AgilePixel\AllsWell\Http\Transport;

/**
 * Sends nothing once another process has taken over. A report that was slow
 * to build would otherwise go out after a disconnect, as if nothing had happened.
 */
final class ClaimedTransport implements Transport
{
    public function __construct(
        private readonly Claim $claim,
        private readonly Transport $transport,
    ) {}

    /**
     * @param  array<mixed>  $body
     */
    public function post(string $url, string $bearer, array $body, int $timeout): Response
    {
        return $this->claim->holds()
            ? $this->transport->post($url, $bearer, $body, $timeout)
            : new Response(0, [], null, 'this took so long that another process took over');
    }
}
