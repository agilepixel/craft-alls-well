<?php

namespace AgilePixel\CraftAllsWell\listeners;

use AgilePixel\AllsWell\Result;
use AgilePixel\CraftAllsWell\Addon;
use AgilePixel\CraftAllsWell\craft\Afterwards;
use AgilePixel\CraftAllsWell\craft\Hangup;
use AgilePixel\CraftAllsWell\craft\Wiring;
use Closure;
use Craft;
use craft\events\ConfigEvent;
use craft\events\PluginEvent;
use craft\services\Plugins;
use craft\services\ProjectConfig;
use Throwable;
use yii\base\Event;

/**
 * Tells All's Well when the plugin itself comes and goes, once it has, and
 * without keeping anyone for long.
 */
final class Lifecycle
{
    /**
     * The most seconds it may take.
     */
    private const AT_MOST = 5;

    private static bool $isLeaving = false;

    /** @var Closure(): Result|null */
    private static ?Closure $farewell = null;

    private function __construct() {}

    /**
     * Whether the plugin was disabled or uninstalled in this request.
     */
    public static function isLeaving(): bool
    {
        return self::$isLeaving;
    }

    /**
     * Project config says when it is enabled and disabled, however that came
     * about: a deploy does it without any plugin event.
     */
    public static function listen(): void
    {
        Craft::$app->getProjectConfig()->onUpdate(ProjectConfig::PATH_PLUGINS.'.'.Addon::HANDLE, function (ConfigEvent $event): void {
            $was = ! empty($event->oldValue['enabled']);
            $is = ! empty($event->newValue['enabled']);

            if ($was !== $is) {
                $is ? self::enabled() : self::disabled();
            }
        });

        Event::on(Plugins::class, Plugins::EVENT_BEFORE_UNINSTALL_PLUGIN, function (PluginEvent $event): void {
            if ($event->plugin->id === Addon::HANDLE) {
                self::uninstalling();
            }
        });
        Event::on(Plugins::class, Plugins::EVENT_AFTER_UNINSTALL_PLUGIN, function (PluginEvent $event): void {
            if ($event->plugin->id === Addon::HANDLE) {
                self::uninstalled();
            }
        });
    }

    private static function enabled(): void
    {
        self::$isLeaving = false;

        Afterwards::do('lifecycle', function (): void {
            Hangup::now();
            (new Wiring)->runner(self::AT_MOST)->announce('activated');
        });
    }

    private static function disabled(): void
    {
        self::$isLeaving = true;

        Afterwards::do('lifecycle', function (): void {
            Hangup::now();
            $wiring = new Wiring;
            $outcome = $wiring->runner(self::AT_MOST)->announce('deactivated')->outcome();
            if (in_array($outcome, [Result::SENT, Result::FAILED], true)) {
                // So that the first run after it is enabled again doesn't wait for the hour.
                $wiring->table->markDue();
            }
        });
    }

    private static function uninstalling(): void
    {
        try {
            self::$farewell = (new Wiring)->farewell(self::AT_MOST);
        } catch (Throwable) {
            self::$farewell = null;
        }
    }

    private static function uninstalled(): void
    {
        self::$isLeaving = true;
        $farewell = self::$farewell;

        if ($farewell !== null) {
            Afterwards::do('lifecycle', function () use ($farewell): void {
                Hangup::now();
                $farewell();
            });
        }
    }
}
