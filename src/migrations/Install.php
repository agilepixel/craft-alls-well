<?php

namespace AgilePixel\CraftAllsWell\migrations;

use AgilePixel\CraftAllsWell\state\StateTable;
use craft\db\Migration;

/**
 * Makes the plugin's one table, with its one row.
 */
final class Install extends Migration
{
    public function safeUp(): bool
    {
        $this->dropTableIfExists(StateTable::NAME);
        $this->createTable(StateTable::NAME, [
            'id' => $this->integer()->notNull(),
            'data' => $this->text()->notNull(),
            'token' => $this->text(),
            'claim' => $this->char(36),
            'claimedUntil' => $this->integer(),
            'place' => $this->string(),
            'due' => $this->boolean()->notNull()->defaultValue(false),
            'cronAt' => $this->integer(),
            'cronSince' => $this->integer(),
            'webAt' => $this->integer(),
            'webPhp' => $this->string(64),
            'webVisits' => $this->boolean(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
            'PRIMARY KEY([[id]])',
        ]);
        $this->insert(StateTable::NAME, ['id' => StateTable::ID, 'data' => '[]']);

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(StateTable::NAME);

        return true;
    }
}
