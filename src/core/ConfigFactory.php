<?php

namespace AgilePixel\CraftAllsWell\core;

use AgilePixel\AllsWell\Config;
use AgilePixel\AllsWell\State\StateStore;
use AgilePixel\AllsWell\Support\Wording;
use AgilePixel\CraftAllsWell\Addon;

/**
 * Turns the site and its settings into the PHP package's Config.
 */
final class ConfigFactory
{
    private const CORE_PACKAGE = 'craftcms/cms';

    public function __construct(
        private readonly Host $host,
        private readonly Settings $settings,
        private readonly Advice $advice,
    ) {}

    /**
     * @param  array<string, mixed>  $checks  The plugin's own checks, by key.
     * @param  string|null  $phpVersion  The PHP version web requests run, where it is known to differ.
     * @param  int|null  $atMost  The most seconds a request may take, whatever is set.
     */
    public function make(StateStore $store, array $checks, ?string $phpVersion, ?int $atMost = null): Config
    {
        $timeout = $this->settings->timeout;

        return Config::fromArray([
            'platform' => 'craft',
            'addon_version' => Addon::VERSION,
            'platform_version' => $this->host->version(),
            'php_version' => $phpVersion,
            'multisite' => $this->host->isMultisite(),
            'token' => $this->settings->token,
            'key' => $this->settings->key,
            'origin' => $this->settings->origin,
            'site_url' => $this->settings->siteUrl,
            'site_name' => $this->settings->siteName,
            'environment' => $this->settings->environment,
            'enabled' => $this->settings->enabled,
            'timeout' => $atMost === null ? $timeout : min($atMost, $timeout ?? Config::DEFAULT_TIMEOUT),
            'state' => $store,
            'stored_connection' => true,
            'bind_environment' => $this->host->environmentName(),
            'components' => $this->components(...),
            'host_checks' => $checks,
            'checks' => $this->settings->checks,
            'administrators' => $this->settings->administrators ? $this->host->administrators(...) : null,
            'pdo' => $this->host->pdo(...),
            'logger' => $this->host->log(...),
            'wording' => $this->wording(),
        ]);
    }

    /**
     * Craft and its plugins. Composer's other packages are the PHP package's
     * to add, and it leaves out the ones named here.
     *
     * @return list<array<string, mixed>>
     */
    private function components(): array
    {
        $components = [[
            'type' => 'core',
            'slug' => 'craft',
            'name' => 'Craft CMS',
            'version' => $this->host->version(),
            'package' => ['ecosystem' => 'Packagist', 'name' => self::CORE_PACKAGE],
        ]];

        foreach ($this->host->plugins() as $plugin) {
            $components[] = [
                'type' => 'plugin',
                'slug' => $plugin['handle'],
                'name' => $plugin['name'],
                'version' => $plugin['version'],
                'active' => $plugin['enabled'],
                'package' => ['ecosystem' => 'Packagist', 'name' => $plugin['package']],
            ];
        }

        return $components;
    }

    private function wording(): Wording
    {
        $advice = $this->advice;

        return Wording::custom([
            'connect' => $advice->connect,
            'disconnect' => $advice->disconnect,
            'reconnect' => "Connect it again {$advice->screen}, or with {$advice->connect}.",
            'deleted_with_token' => "This site was deleted in All's Well. Set ALLS_WELL_TOKEN to a new site's token, or remove it to stop reporting.",
            'disconnect_not_kept' => "The plugin's table is missing, so a disconnect can't be kept. ".$advice->reinstall,
            'key_needs_state' => "The plugin's table is missing, so a connection can't be kept. ".$advice->reinstall,
            'address_setting' => $advice->addressSetting,
            'not_connected' => "This site isn't connected to All's Well. Connect it {$advice->screen}, or with {$advice->connect}.",
            'site_exists' => "This site is already connected and reporting. Paste its site token instead, or delete it in All's Well.",
            'disconnected' => 'Disconnected.',
        ]);
    }
}
