<?php

namespace AgilePixel\CraftAllsWell\listeners;

use AgilePixel\CraftAllsWell\Addon;
use AgilePixel\CraftAllsWell\craft\Afterwards;
use AgilePixel\CraftAllsWell\craft\Wiring;
use craft\db\Query;
use craft\db\Table;
use craft\elements\User;
use craft\events\PluginEvent;
use craft\services\Plugins;
use craft\services\ProjectConfig;
use yii\base\Event;

/**
 * Makes the next report due when plugins, project config or administrators change.
 */
final class Changes
{
    private const PLUGINS = [
        Plugins::EVENT_AFTER_INSTALL_PLUGIN,
        Plugins::EVENT_AFTER_ENABLE_PLUGIN,
        Plugins::EVENT_AFTER_DISABLE_PLUGIN,
        Plugins::EVENT_AFTER_UNINSTALL_PLUGIN,
    ];

    private function __construct() {}

    public static function listen(): void
    {
        foreach (self::PLUGINS as $change) {
            Event::on(Plugins::class, $change, function (PluginEvent $event): void {
                if ($event->plugin->id !== Addon::HANDLE) {
                    self::mark();
                }
            });
        }

        // A deploy enables and disables plugins without the events above.
        Event::on(ProjectConfig::class, ProjectConfig::EVENT_AFTER_APPLY_CHANGES, fn () => self::mark());

        Event::on(User::class, User::EVENT_BEFORE_SAVE, fn (Event $event) => self::saving($event->sender));
        foreach ([User::EVENT_AFTER_DELETE, User::EVENT_AFTER_RESTORE] as $change) {
            Event::on(User::class, $change, fn (Event $event) => self::changed($event->sender));
        }
    }

    private static function saving(User $user): void
    {
        if (! $user->propagating && ! $user->resaving && ($user->admin || self::wasAdministrator($user))) {
            self::mark();
        }
    }

    private static function changed(User $user): void
    {
        if ($user->admin) {
            self::mark();
        }
    }

    /**
     * A question about Craft's own table, so nothing of the plugin's can make it fail.
     */
    private static function wasAdministrator(User $user): bool
    {
        return $user->id !== null && (new Query)->from(Table::USERS)->where(['id' => $user->id, 'admin' => true])->exists();
    }

    /**
     * Later, since these can be inside a transaction, which on PostgreSQL a
     * statement that fails would take with it.
     */
    private static function mark(): void
    {
        Afterwards::do('changed', fn () => (new Wiring)->table->markDue());
    }
}
