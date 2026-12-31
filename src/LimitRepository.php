<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Database access: counters against the misuse of the registration form.
 * A row contains only a code calculated from the IP address or the mailbox, never the address itself, and is deleted
 * as soon as its period is over.
 *
 * File name: LimitRepository.php
 */

class LimitRepository
{
    public const TABLE = 'frontendnewsletter_limits';

    /** @var object PDO or WireDatabasePDO of ProcessWire */
    protected object $database;

    public function __construct(object $database)
    {
        $this->database = $database;
    }

    public function createTable(string $engine = 'InnoDB', string $charset = 'utf8mb4'): void
    {
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `code` CHAR(64) NOT NULL PRIMARY KEY,
            `number` INT UNSIGNED NOT NULL,
            `expires_at` DATETIME NOT NULL,
            KEY `expires_at` (`expires_at`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset);
    }

    public function dropTable(): void
    {
        $this->database->exec('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /**
     * Count one more. The period begins with the first one and is not extended by the following ones.
     * @param string $code hash of what is counted, 64 characters
     * @param int $max
     * @param int $seconds length of the period
     * @param int|null $now
     * @return bool false if there are now more than $max in the period
     */
    public function take(string $code, int $max, int $seconds, ?int $now = null): bool
    {
        $now ??= time();
        $this->deleteExpired($now);
        // counted by the database: requests at the same time cannot get past the limit
        $this->run('INSERT INTO `' . self::TABLE . '` (`code`, `number`, `expires_at`) VALUES (:code, 1, :expires) ON DUPLICATE KEY UPDATE `number` = `number` + 1',
            ['code' => $code, 'expires' => date('Y-m-d H:i:s', $now + $seconds)]);
        return (int)$this->run('SELECT `number` FROM `' . self::TABLE . '` WHERE `code` = :code', ['code' => $code])->fetchColumn() <= $max;
    }

    /** Do not count the last one after all */
    public function giveBack(string $code): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `number` = `number` - 1 WHERE `code` = :code AND `number` > 0', ['code' => $code]);
    }

    public function deleteExpired(?int $now = null): void
    {
        $this->run('DELETE FROM `' . self::TABLE . '` WHERE `expires_at` <= :now', ['now' => date('Y-m-d H:i:s', $now ?? time())]);
    }

    protected function run(string $sql, array $values = []): object
    {
        $query = $this->database->prepare($sql);
        foreach ($values as $name => $value) {
            $query->bindValue(':' . $name, $value);
        }
        $query->execute();
        return $query;
    }
}
