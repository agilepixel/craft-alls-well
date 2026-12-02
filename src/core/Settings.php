<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * The plugin's settings: the environment first, then config/alls-well.php,
 * then what Craft knows. Nothing is kept in project config, so the same code
 * can be one site in each place it runs.
 */
final class Settings
{
    /**
     * @param  array<mixed>  $checks  The owner's own checks, by key.
     */
    private function __construct(
        public readonly ?string $token,
        public readonly ?string $key,
        public readonly ?string $origin,
        public readonly ?string $siteUrl,
        public readonly ?string $siteName,
        public readonly ?string $environment,
        public readonly bool $enabled,
        public readonly ?int $timeout,
        public readonly array $checks,
        public readonly bool $administrators,
        public readonly bool $webFallback,
    ) {}

    public static function from(Host $host): self
    {
        $file = $host->fileSettings();
        $text = fn (string $variable, string $setting): ?string => self::text($host->env($variable)) ?? self::text($file[$setting] ?? null);

        return new self(
            token: $text('ALLS_WELL_TOKEN', 'token'),
            key: $text('ALLS_WELL_KEY', 'key'),
            origin: $text('ALLS_WELL_URL', 'url'),
            siteUrl: $text('ALLS_WELL_SITE_URL', 'siteUrl') ?? self::text($host->address()),
            siteName: $text('ALLS_WELL_SITE_NAME', 'siteName') ?? self::text($host->siteName()),
            environment: $text('ALLS_WELL_ENVIRONMENT', 'environment') ?? self::text($host->environmentName()),
            enabled: self::isOn(self::text($host->env('ALLS_WELL_ENABLED')) ?? $file['enabled'] ?? null),
            timeout: is_int($file['timeout'] ?? null) ? $file['timeout'] : null,
            checks: is_array($file['checks'] ?? null) ? $file['checks'] : [],
            administrators: self::isOn($file['administrators'] ?? null),
            webFallback: self::isOn($file['webFallback'] ?? null),
        );
    }

    /**
     * Whether this is a place visitors use. A site that names no environment
     * is taken to be one.
     */
    public function isProduction(): bool
    {
        return $this->environment === null || in_array(strtolower($this->environment), ['production', 'prod', 'live'], true);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Craft turns "false" into false and "0" into 0 before anyone sees them,
     * and leaves "off" and "no" as text.
     */
    private static function isOn(mixed $value): bool
    {
        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), ['0', 'false', 'off', 'no'], true);
        }

        return $value !== false && $value !== 0;
    }
}
