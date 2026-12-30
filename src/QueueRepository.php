<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Database access: sending queue of the newsletters.
 * A row is one email that still has to be sent. It contains no address, only the id of the subscription, and is
 * deleted as soon as the email is sent: the module does not store who got which newsletter.
 *
 * File name: QueueRepository.php
 */

use PDO;

class QueueRepository
{
    public const TABLE = 'frontendnewsletter_queue';
    public const MAX_ATTEMPTS = 3;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENDING = 'sending'; // taken by a run that is sending it right now
    public const STATUS_FAILED = 'failed'; // could not be sent after MAX_ATTEMPTS attempts

    /** @var object PDO or WireDatabasePDO of ProcessWire */
    protected object $database;

    public function __construct(object $database)
    {
        $this->database = $database;
    }

    public function createTable(string $engine = 'InnoDB', string $charset = 'utf8mb4'): void
    {
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `newsletter_id` INT UNSIGNED NOT NULL,
            `subscription_id` INT UNSIGNED NOT NULL,
            `status` VARCHAR(16) NOT NULL DEFAULT \'' . self::STATUS_QUEUED . '\',
            `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY `newsletter_subscription` (`newsletter_id`, `subscription_id`),
            KEY `status_attempts` (`status`, `attempts`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset);
    }

    public function dropTable(): void
    {
        $this->database->exec('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /**
     * Queue a newsletter for all active subscribers of the lists. Who has subscribed to several of them gets one email.
     * @param int $newsletterId
     * @param int[] $listIds
     * @return int number of emails
     */
    public function fill(int $newsletterId, array $listIds): int
    {
        if (!$listIds) {
            return 0;
        }
        return $this->run('INSERT IGNORE INTO `' . self::TABLE . '` (`newsletter_id`, `subscription_id`)
            SELECT :newsletter, MIN(`id`) FROM `' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '` WHERE `status` = :active
                AND `list_id` IN (' . implode(',', array_map('intval', $listIds)) . ') GROUP BY `subscriber_id` ORDER BY MIN(`id`)',
            ['newsletter' => $newsletterId, 'active' => SubscriberRepository::STATUS_ACTIVE])->rowCount();
    }

    /**
     * The next emails of the newsletters that are being sent: the oldest newsletter first, new attempts last
     * @param int $limit
     * @return array rows with id, newsletter_id and subscription_id
     */
    public function batch(int $limit): array
    {
        return $this->run('SELECT q.* FROM `' . self::TABLE . '` q JOIN `' . NewsletterRepository::TABLE . '` n ON n.`id` = q.`newsletter_id`
            WHERE q.`status` = :queued AND n.`status` = :sending ORDER BY q.`attempts`, n.`started_at`, q.`id` LIMIT ' . max(1, $limit),
            ['queued' => self::STATUS_QUEUED, 'sending' => NewsletterRepository::STATUS_SENDING])->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Take an email out of the queue before it is sent and count the attempt
     * @param int $id
     * @return bool false if it was sent, removed or stopped in the meantime
     */
    public function claim(int $id): bool
    {
        return (bool)$this->run('UPDATE `' . self::TABLE . '` q JOIN `' . NewsletterRepository::TABLE . '` n ON n.`id` = q.`newsletter_id`
            SET q.`status` = :claimed, q.`attempts` = q.`attempts` + 1 WHERE q.`id` = :id AND q.`status` = :queued AND n.`status` = :sending',
            ['claimed' => self::STATUS_SENDING, 'id' => $id, 'queued' => self::STATUS_QUEUED, 'sending' => NewsletterRepository::STATUS_SENDING])->rowCount();
    }

    public function remove(int $id): void
    {
        $this->run('DELETE FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $id]);
    }

    /**
     * The email could not be sent: try again in a later batch or give up
     * @param int $id
     * @return bool true if it was the last attempt
     */
    public function markFailedAttempt(int $id): bool
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `status` = IF(`attempts` >= ' . self::MAX_ATTEMPTS . ', :failed, :queued) WHERE `id` = :id',
            ['failed' => self::STATUS_FAILED, 'queued' => self::STATUS_QUEUED, 'id' => $id]);
        return $this->run('SELECT `status` FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $id])->fetchColumn() === self::STATUS_FAILED;
    }

    /**
     * Emails of a run that was aborted (only call it while no other run is sending)
     * @return void
     */
    public function releaseAborted(): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `status` = IF(`attempts` >= ' . self::MAX_ATTEMPTS . ', :failed, :queued) WHERE `status` = :sending',
            ['failed' => self::STATUS_FAILED, 'queued' => self::STATUS_QUEUED, 'sending' => self::STATUS_SENDING]);
    }

    /**
     * Queue the failed emails of a newsletter once more
     * @param int $newsletterId
     * @return int
     */
    public function retryFailed(int $newsletterId): int
    {
        return $this->run('UPDATE `' . self::TABLE . '` SET `status` = :queued, `attempts` = 0 WHERE `newsletter_id` = :id AND `status` = :failed',
            ['queued' => self::STATUS_QUEUED, 'id' => $newsletterId, 'failed' => self::STATUS_FAILED])->rowCount();
    }

    /**
     * @param int $newsletterId
     * @return array ['open' => int, 'failed' => int]
     */
    public function count(int $newsletterId): array
    {
        $row = $this->run('SELECT COALESCE(SUM(`status` <> :failed), 0) AS `open`, COALESCE(SUM(`status` = :failed2), 0) AS `failed`
            FROM `' . self::TABLE . '` WHERE `newsletter_id` = :id', ['failed' => self::STATUS_FAILED, 'failed2' => self::STATUS_FAILED, 'id' => $newsletterId])->fetch(PDO::FETCH_ASSOC);
        return array_map('intval', $row);
    }

    public function deleteNewsletter(int $newsletterId): void
    {
        $this->run('DELETE FROM `' . self::TABLE . '` WHERE `newsletter_id` = :id', ['id' => $newsletterId]);
    }

    /**
     * Newsletters that have not been sent to a subscription yet
     * @param int $subscriptionId
     * @return int[] ids of the newsletters
     */
    public function newslettersOf(int $subscriptionId): array
    {
        return array_map('intval', $this->run('SELECT `newsletter_id` FROM `' . self::TABLE . '` WHERE `subscription_id` = :id ORDER BY `newsletter_id`',
            ['id' => $subscriptionId])->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Delete the rows of subscriptions that do not exist any more or have ended
     * @return int
     */
    public function deleteInactive(): int
    {
        return $this->run('DELETE q FROM `' . self::TABLE . '` q LEFT JOIN `' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '` u
            ON u.`id` = q.`subscription_id` AND u.`status` = :active WHERE u.`id` IS NULL', ['active' => SubscriberRepository::STATUS_ACTIVE])->rowCount();
    }

    protected function run(string $sql, array $values = []): object
    {
        $query = $this->database->prepare($sql);
        foreach ($values as $name => $value) {
            $query->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        return $query;
    }
}
