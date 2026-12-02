<?php

namespace AgilePixel\CraftAllsWell\craft;

use AgilePixel\CraftAllsWell\core\Facts;
use Craft;
use craft\db\Connection;
use craft\db\Query;
use craft\enums\CmsEdition;
use craft\helpers\App;
use craft\models\Update;
use craft\models\Updates;
use craft\queue\Queue;

/**
 * What the checks look at, as Craft 5 answers. It only looks: several of
 * Craft's own methods for these write files or rows, or ask Craft's servers.
 */
final class CraftFacts implements Facts
{
    /**
     * The group every user of a Team edition is in. UserGroups::getTeamGroup() makes it when it isn't there.
     */
    private const TEAM_GROUP = 'c55ca0a9-4bd6-409b-afd8-c1884dafecd0';

    /**
     * App::CACHE_KEY_LICENSE_INFO, which early Craft 5 has no name for.
     */
    private const LICENCES = 'licenseInfo';

    /**
     * Licence problems that are the same in the console as on the web. The
     * others depend on whether the address is a development one.
     */
    private const LICENCE_PROBLEMS = ['invalid', 'mismatched', 'astray'];

    public function devMode(): bool
    {
        return App::devMode();
    }

    public function hasSecurityKey(): bool
    {
        return (new CraftVault)->hasKey();
    }

    public function allowsAdminChanges(): bool
    {
        return Craft::$app->getConfig()->getGeneral()->allowAdminChanges;
    }

    public function divertsEmail(): bool
    {
        return Craft::$app->getConfig()->getGeneral()->getTestToEmailAddress() !== [];
    }

    public function isLive(): bool
    {
        return Craft::$app->getIsLive();
    }

    public function migrationsPending(): bool
    {
        return Craft::$app->getUpdates()->getAreMigrationsPending(true);
    }

    /**
     * Craft writes the YAML files when they are missing or couldn't be
     * written before, which would be taken for what a deploy brought.
     */
    public function projectConfigPending(): bool
    {
        $config = Craft::$app->getProjectConfig();
        if (! $config->getDoesExternalConfigExist() || $config->getHadFileWriteIssues()) {
            return false;
        }

        $writes = $config->writeYamlAutomatically;
        $config->writeYamlAutomatically = false;

        try {
            return $config->areChangesPending();
        } finally {
            $config->writeYamlAutomatically = $writes;
        }
    }

    /**
     * Counted here, because Queue::getTotalFailed() moves expired jobs first.
     */
    public function failedJobs(): ?int
    {
        $queue = Craft::$app->getQueue();
        if (! $queue instanceof Queue) {
            return null;
        }

        return (int) $queue->db->usePrimary(
            fn (Connection $db) => (new Query)->from($queue->tableName)->where(['fail' => true])->count('*', $db)
        );
    }

    /**
     * From the cache alone, which is up to a day old: what has been updated
     * or taken away since is not waiting any more.
     */
    public function criticalUpdates(): ?array
    {
        $cached = Craft::$app->getCache()->get(Craft::$app->getUpdates()->cacheKey);
        if (! is_array($cached) || $cached === []) {
            return null;
        }

        $updates = new Updates($cached);
        $names = self::isCritical($updates->cms, Craft::$app->getVersion()) ? ['Craft CMS'] : [];
        foreach ($updates->plugins as $handle => $update) {
            $plugin = Craft::$app->getPlugins()->getPlugin((string) $handle);
            if ($plugin !== null && self::isCritical($update, $plugin->getVersion())) {
                $names[] = (string) $plugin->name;
            }
        }

        return $names;
    }

    /**
     * From the cache that Craft's own licence alerts read: the issues in
     * Plugins::getPluginInfo() are always empty in Craft 5.
     */
    public function licenceIssues(): array
    {
        $cached = Craft::$app->getCache()->get(self::LICENCES);
        $names = [];

        foreach (is_array($cached) ? $cached : [] as $key => $licence) {
            $handle = str_starts_with((string) $key, 'plugin-') ? substr((string) $key, 7) : null;
            $plugin = $handle === null ? null : Craft::$app->getPlugins()->getPlugin($handle);
            if ($plugin !== null && is_array($licence) && in_array($licence['status'] ?? null, self::LICENCE_PROBLEMS, true)) {
                $names[] = (string) $plugin->name;
            }
        }

        return $names;
    }

    /**
     * The Solo edition has no registration, and an account that is inactive
     * until an administrator activates it opens nothing.
     */
    public function openRegistration(): bool
    {
        $settings = Craft::$app->getProjectConfig()->get('users');
        $edition = Craft::$app->edition;

        if (! is_array($settings) || $edition === CmsEdition::Solo || empty($settings['allowPublicRegistration']) || ! empty($settings['deactivateByDefault'])) {
            return false;
        }

        $uid = $edition === CmsEdition::Team ? self::TEAM_GROUP : ($settings['defaultGroup'] ?? null);
        $group = is_string($uid) && $uid !== '' ? Craft::$app->getUserGroups()->getGroupByUid($uid) : null;

        return $group !== null && in_array('accesscp', Craft::$app->getUserPermissions()->getPermissionsByGroupId((int) $group->id), true);
    }

    public function newestBackup(): ?int
    {
        $folder = Craft::$app->getPath()->getDbBackupPath(false);
        $files = is_dir($folder) ? (scandir($folder) ?: []) : [];
        $times = [];

        foreach ($files as $file) {
            $path = $folder.DIRECTORY_SEPARATOR.$file;
            if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['sql', 'zip', 'dump', 'gz'], true) && is_file($path)) {
                $times[] = (int) filemtime($path);
            }
        }

        return $times === [] ? null : max($times);
    }

    private static function isCritical(Update $update, string $installed): bool
    {
        foreach ($update->releases as $release) {
            if ($release->critical && version_compare($release->version, $installed, '>')) {
                return true;
            }
        }

        return false;
    }
}
