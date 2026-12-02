<?php

namespace AgilePixel\CraftAllsWell\craft;

use Craft;
use craft\models\Site;
use Throwable;

/**
 * The primary site's address, where it is one address. A base URL built on
 *
 * @web is whatever host a visitor asked for, and "/" in the console, unless
 * the alias is set in config/general.php.
 */
final class SiteAddress
{
    private const NOWHERE = 'https://web-alias.invalid';

    private function __construct() {}

    public static function of(Site $site): ?string
    {
        try {
            $address = trim((string) $site->getBaseUrl());
            if (self::dependsOnTheRequest($site)) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        if (str_starts_with($address, '//')) {
            $address = 'https:'.$address;
        }

        return preg_match('#^https?://[^/]#i', $address) === 1 ? $address : null;
    }

    /**
     * Read once more with @web set to nowhere: a base URL can reach it through
     * a variable, part of one, or another alias, and all of them show.
     */
    private static function dependsOnTheRequest(Site $site): bool
    {
        if (! Craft::$app->getRequest()->isWebAliasSetDynamically) {
            return false;
        }

        $web = Craft::getAlias('@web', false);
        Craft::setAlias('@web', self::NOWHERE);

        try {
            return str_contains((string) $site->getBaseUrl(), self::NOWHERE);
        } finally {
            Craft::setAlias('@web', $web === false ? null : $web);
        }
    }
}
