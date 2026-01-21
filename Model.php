<?php

namespace Piwik\Plugins\RSSManager;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;

class Model
{
    public static $rawPrefix = 'rss_feeds';
    private $table;

    public function __construct()
    {
        $this->table = Common::prefixTable(self::$rawPrefix);
    }

    public function createFeed(array $feed): int
    {
        $nextId = $this->getNextFeedId();
        $feed['idfeed'] = $nextId;
        $feed['created_at'] = date('Y-m-d H:i:s');

        $this->getDb()->insert($this->table, $feed);

        return $nextId;
    }

    public function getFeed(int $idFeed): ?array
    {
        $query = 'SELECT * FROM ' . $this->table . ' WHERE idfeed = ?';
        $result = Db::fetchRow($query, [$idFeed]);
        return $result ?: null;
    }

    public function getAllFeeds(): array
    {
        $query = 'SELECT * FROM ' . $this->table . ' ORDER BY name ASC';
        return Db::fetchAll($query);
    }

    public function getAllEnabledFeeds(): array
    {
        $query = 'SELECT * FROM ' . $this->table . ' WHERE enabled = 1 ORDER BY name ASC';
        return Db::fetchAll($query);
    }

    public function getFeedsForSite(int $idSite): array
    {
        $query = 'SELECT * FROM ' . $this->table . ' WHERE idsite = ? ORDER BY name ASC';
        return Db::fetchAll($query, [$idSite]);
    }

    public function updateFeed(int $idFeed, array $values): void
    {
        $values['updated_at'] = date('Y-m-d H:i:s');
        $this->getDb()->update($this->table, $values, 'idfeed = ' . (int)$idFeed);
    }

    public function deleteFeed(int $idFeed): void
    {
        $query = 'DELETE FROM ' . $this->table . ' WHERE idfeed = ?';
        Db::query($query, [$idFeed]);
    }

    private function getNextFeedId(): int
    {
        $db = $this->getDb();
        $idFeed = $db->fetchOne('SELECT MAX(idfeed) + 1 FROM ' . $this->table);

        if ($idFeed === false || $idFeed === null) {
            $idFeed = 1;
        }

        return (int)$idFeed;
    }

    private function getDb()
    {
        return Db::get();
    }

    public static function install(): void
    {
        $tableDefinition = '`idfeed` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(255) NOT NULL,
            `url` VARCHAR(2048) NOT NULL,
            `idsite` INT(11) NOT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `show_description` TINYINT(1) NOT NULL DEFAULT 1,
            `max_items` INT(11) NOT NULL DEFAULT 10,
            `created_by` VARCHAR(100) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL,
            PRIMARY KEY (`idfeed`),
            INDEX `idx_idsite` (`idsite`),
            INDEX `idx_enabled` (`enabled`)';

        DbHelper::createTable(self::$rawPrefix, $tableDefinition);
    }

    public static function uninstall(): void
    {
        Db::dropTables(Common::prefixTable(self::$rawPrefix));
    }
}
