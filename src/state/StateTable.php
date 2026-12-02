<?php

namespace AgilePixel\CraftAllsWell\state;

use AgilePixel\CraftAllsWell\core\Claim;
use AgilePixel\CraftAllsWell\core\NoTable;
use AgilePixel\CraftAllsWell\core\Runs;
use AgilePixel\CraftAllsWell\core\Schedule;
use AgilePixel\CraftAllsWell\core\StateRow;
use Craft;
use craft\db\Connection;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use RuntimeException;
use Throwable;
use yii\db\Exception as DbException;

/**
 * The plugin's row: its state, the claim on the reporter, and its runs. It is
 * read from the primary database, since a replica can be behind.
 */
final class StateTable implements Claim, Runs, StateRow
{
    public const NAME = '{{%allswell_state}}';

    public const ID = 1;

    /**
     * Longer than a report takes, so a process that died holding the claim
     * keeps no other waiting for long.
     */
    private const CLAIM_SECONDS = 180;

    private const NO_SUCH_TABLE = ['42P01', '42S02'];

    /**
     * What the getters below give, but for `due`, which others may have cleared meanwhile.
     */
    private const RECORD = ['place', 'cronAt', 'cronSince', 'webAt', 'webPhp', 'webVisits'];

    private ?string $claim = null;

    /** @var array<string, mixed>|null */
    private ?array $record = null;

    /**
     * @param  string  $place  The address and environment this is, which the record of runs belongs to.
     */
    public function __construct(private readonly string $place) {}

    public function read(): ?array
    {
        $row = $this->row(['data', 'token']);

        return $row === null ? null : ['data' => (string) $row['data'], 'token' => $row['token'] === null ? null : (string) $row['token']];
    }

    /**
     * While the claim is held, only its holder writes: a process that was slow
     * must not put back what another has since changed.
     */
    public function write(string $data, ?string $token): void
    {
        $columns = ['data' => $data, 'token' => $token];

        if ($this->claim === null) {
            Db::upsert(self::NAME, ['id' => self::ID] + $columns, $columns);

            return;
        }

        // MySQL counts the rows that changed, so nothing changed is not nothing matched.
        $written = $this->update($columns + ['claimedUntil' => time() + self::CLAIM_SECONDS], ['claim' => $this->claim]);
        if ($written === 0 && ! $this->holds()) {
            throw new RuntimeException('Another process has the claim.');
        }
    }

    public function isMissing(): bool
    {
        try {
            $this->row(['id']);

            return false;
        } catch (DbException $e) {
            return self::isNoSuchTable($e) ? true : throw $e;
        }
    }

    /**
     * One statement, so of two processes only one changes the row. Craft's
     * mutex would do, but on MySQL its names are shared by the whole server.
     */
    public function take(): bool
    {
        $claim = StringHelper::UUID();
        $now = time();

        try {
            $taken = $this->update(
                ['claim' => $claim, 'claimedUntil' => $now + self::CLAIM_SECONDS],
                ['or', ['claimedUntil' => null], ['<', 'claimedUntil', $now]],
            );
            if ($taken === 0 && $this->row(['id']) === null) {
                $this->write('[]', null);

                return $this->take();
            }
        } catch (DbException $e) {
            throw self::isNoSuchTable($e) ? new NoTable : $e;
        }

        if ($taken === 1) {
            $this->claim = $claim;
        }

        return $taken === 1;
    }

    public function holds(): bool
    {
        return $this->claim !== null && ($this->row(['claim'])['claim'] ?? null) === $this->claim;
    }

    public function release(): void
    {
        if ($this->claim !== null) {
            $claim = $this->claim;
            $this->claim = null;
            $this->update(['claim' => null, 'claimedUntil' => null], ['claim' => $claim]);
        }
    }

    public function isDue(): bool
    {
        return (bool) $this->remembered('due');
    }

    public function markDue(): void
    {
        $this->remember(['due' => true]);
    }

    public function clearDue(): void
    {
        $this->remember(['due' => false]);
    }

    public function cronAt(): ?int
    {
        return $this->time('cronAt');
    }

    public function cronSince(): ?int
    {
        return $this->time('cronSince');
    }

    public function stampCron(): void
    {
        $now = time();
        $last = $this->cronAt();
        $goesOn = $last !== null && $now - $last < Schedule::LATE;

        $this->remember(['cronAt' => $now] + ($goesOn ? [] : ['cronSince' => $now]));
    }

    public function webAt(): ?int
    {
        return $this->time('webAt');
    }

    public function stampWeb(): void
    {
        $this->remember(['webAt' => time()]);
    }

    public function webPhpVersion(): ?string
    {
        $version = $this->remembered('webPhp');

        return is_string($version) && $version !== '' ? $version : null;
    }

    public function visitsCanReport(): ?bool
    {
        $can = $this->remembered('webVisits');

        return $can === null ? null : (bool) $can;
    }

    public function sawWeb(string $phpVersion, bool $visitsCanReport): void
    {
        if ($this->webPhpVersion() !== $phpVersion || $this->visitsCanReport() !== $visitsCanReport) {
            $this->remember(['webPhp' => $phpVersion, 'webVisits' => $visitsCanReport]);
        }
    }

    private function time(string $column): ?int
    {
        $time = $this->remembered($column);

        return is_numeric($time) ? (int) $time : null;
    }

    private function remembered(string $column): mixed
    {
        try {
            $row = $column === 'due' ? $this->row(['due', 'place']) : $this->record ??= $this->row(self::RECORD);

            return ($row['place'] ?? null) === $this->place ? $row[$column] : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function remember(array $columns): void
    {
        $this->record = null;

        try {
            $isHere = ($this->row(['place'])['place'] ?? null) === $this->place;
            $afresh = $isHere ? [] : ['place' => $this->place, 'due' => false, 'cronAt' => null, 'cronSince' => null, 'webAt' => null, 'webPhp' => null, 'webVisits' => null];

            $this->update($columns + $afresh);
        } catch (Throwable) {
            return;
        }
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>|null
     */
    private function row(array $columns): ?array
    {
        $row = Craft::$app->getDb()->usePrimary(
            fn (Connection $db) => (new Query)->select($columns)->from(self::NAME)->where(['id' => self::ID])->one($db)
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @param  array<string, mixed>  $columns
     * @param  array<mixed>  $where
     */
    private function update(array $columns, array $where = []): int
    {
        return Db::update(self::NAME, $columns, ['and', ['id' => self::ID], $where]);
    }

    private static function isNoSuchTable(DbException $e): bool
    {
        return in_array($e->errorInfo[0] ?? null, self::NO_SUCH_TABLE, true);
    }
}
