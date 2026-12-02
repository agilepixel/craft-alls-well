<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\CraftAllsWell\core\Advice;

/**
 * Advice in Craft 5's words.
 */
final class CraftAdvice
{
    private function __construct() {}

    public static function make(): Advice
    {
        return new Advice(
            connect: '`php craft alls-well/connect`',
            disconnect: '`php craft alls-well/disconnect`',
            report: '`php craft alls-well/report`',
            screen: "under Utilities → All's Well",
            addressSetting: "the primary site's Base URL, or ALLS_WELL_SITE_URL,",
            securityKey: 'Set CRAFT_SECURITY_KEY',
            reinstall: 'Uninstall the plugin and install it again.',
            migrations: 'Run `php craft up`.',
            projectConfig: 'Run `php craft up` or `php craft project-config/apply`.',
            divertedEmail: 'testToEmailAddress sends all email to a test address.',
        );
    }
}
