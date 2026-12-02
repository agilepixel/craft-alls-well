<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\CraftAllsWell\core\Vault;
use Craft;

/**
 * Seals with Craft's security key.
 */
final class CraftVault implements Vault
{
    public function hasKey(): bool
    {
        return trim((string) Craft::$app->getConfig()->getGeneral()->securityKey) !== '';
    }

    public function seal(string $secret): string
    {
        return base64_encode(Craft::$app->getSecurity()->encryptByKey($secret));
    }

    public function open(string $sealed): ?string
    {
        $bytes = base64_decode($sealed, true);
        $secret = $bytes === false || $bytes === '' ? false : Craft::$app->getSecurity()->decryptByKey($bytes);

        return $secret === false ? null : $secret;
    }
}
