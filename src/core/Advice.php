<?php

namespace AgilePixel\CraftAllsWell\core;

/**
 * What messages tell people to do, in the words of the platform the site runs
 * on. The core has none of its own: commands and settings are named by it.
 */
final readonly class Advice
{
    /**
     * @param  string  $connect  The command that connects the site, in backticks.
     * @param  string  $disconnect  The command that stops reporting, in backticks.
     * @param  string  $report  The command cron runs, in backticks.
     * @param  string  $screen  Where the plugin's screen is: "Connect it again …".
     * @param  string  $addressSetting  Where the site's address is set: "Set … to the address …".
     * @param  string  $securityKey  How to set the key saved secrets are sealed with: "…, so that …".
     * @param  string  $reinstall  How to get the plugin's table back, as a sentence.
     * @param  string  $migrations  How to run pending migrations, as a sentence.
     * @param  string  $projectConfig  How to apply pending project config, as a sentence.
     * @param  string  $divertedEmail  What sends all email elsewhere, as a sentence.
     */
    public function __construct(
        public string $connect,
        public string $disconnect,
        public string $report,
        public string $screen,
        public string $addressSetting,
        public string $securityKey,
        public string $reinstall,
        public string $migrations,
        public string $projectConfig,
        public string $divertedEmail,
    ) {}
}
