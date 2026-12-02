<?php

namespace AgilePixel\CraftAllsWell;

use AgilePixel\CraftAllsWell\listeners\AfterVisits;
use AgilePixel\CraftAllsWell\listeners\Changes;
use AgilePixel\CraftAllsWell\listeners\ControlPanel;
use AgilePixel\CraftAllsWell\listeners\Lifecycle;
use AgilePixel\CraftAllsWell\utilities\AllsWellUtility;
use Craft;
use craft\base\Plugin as BasePlugin;
use craft\web\Application as WebApplication;

/**
 * The Craft 5 side of the plugin: what it adds to Craft, and nothing else.
 */
final class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    /**
     * There are none, but the link in Craft's plugin list leads to the screen.
     */
    public bool $hasCpSettings = true;

    /**
     * Where admin changes are not allowed too, as in production.
     */
    public bool $hasReadOnlyCpSettings = true;

    private static bool $listens = false;

    public function init(): void
    {
        parent::init();

        // Craft makes the plugin again when it is enabled.
        if (! self::$listens) {
            self::$listens = true;
            $this->listen();
        }
    }

    /**
     * Craft hands over config/alls-well.php here. The plugin reads that file
     * itself and keeps no settings, so there is nothing to set, and saying so
     * would fill the site's log.
     *
     * @param  array<mixed>  $settings
     */
    public function setSettings(array $settings): void {}

    public function getSettingsResponse(): mixed
    {
        return Craft::$app->getResponse()->redirect(AllsWellUtility::url());
    }

    public function getReadOnlySettingsResponse(): mixed
    {
        return $this->getSettingsResponse();
    }

    private function listen(): void
    {
        Changes::listen();
        Lifecycle::listen();
        ControlPanel::register();

        if (Craft::$app instanceof WebApplication) {
            AfterVisits::listen();
            if (Craft::$app->getRequest()->getIsCpRequest()) {
                ControlPanel::listen();
            }
        }
    }
}
