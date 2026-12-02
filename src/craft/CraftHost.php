<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\CraftAllsWell\Addon;
use AgilePixel\CraftAllsWell\core\Host;
use Craft;
use craft\elements\User;
use craft\helpers\App;
use PDO;
use Throwable;

/**
 * Who this site is, as Craft 5 answers.
 */
final class CraftHost implements Host
{
    public function env(string $name): ?string
    {
        $value = App::env($name);

        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => null,
        };
    }

    public function fileSettings(): array
    {
        return Craft::$app->getConfig()->getConfigFromFile(Addon::HANDLE);
    }

    public function address(): ?string
    {
        try {
            return SiteAddress::of(Craft::$app->getSites()->getPrimarySite());
        } catch (Throwable) {
            return null;
        }
    }

    public function siteName(): string
    {
        return Craft::$app->getSystemName();
    }

    /**
     * Craft falls back to the host name, which is one thing on the web and
     * another, or nothing, in the console.
     */
    public function environmentName(): ?string
    {
        $name = Craft::$app->env;
        $isGuessed = $this->env('CRAFT_ENVIRONMENT') === null
            && $this->env('ENVIRONMENT') === null
            && $name === ($_SERVER['SERVER_NAME'] ?? null);

        return $isGuessed || ! is_string($name) || trim($name) === '' ? null : trim($name);
    }

    public function version(): string
    {
        return Craft::$app->getVersion();
    }

    public function isMultisite(): bool
    {
        return Craft::$app->getIsMultiSite();
    }

    public function plugins(): iterable
    {
        foreach (Craft::$app->getPlugins()->getAllPluginInfo() as $handle => $plugin) {
            if ($plugin['isInstalled']) {
                yield [
                    'handle' => (string) $handle,
                    'name' => (string) $plugin['name'],
                    'version' => isset($plugin['version']) ? (string) $plugin['version'] : null,
                    'package' => (string) $plugin['packageName'],
                    'enabled' => (bool) $plugin['isEnabled'],
                ];
            }
        }
    }

    public function administrators(): iterable
    {
        foreach (User::find()->admin()->status(null)->all() as $user) {
            yield ['id' => (int) $user->id, 'login' => (string) ($user->username ?? $user->email), 'registered_at' => $user->dateCreated];
        }
    }

    public function pdo(): PDO
    {
        return Craft::$app->getDb()->getPrimaryPdo();
    }

    public function log(string $message): void
    {
        Craft::warning($message, Addon::HANDLE);
    }
}
