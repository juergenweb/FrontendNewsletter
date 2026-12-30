<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Database access: lists, subscribers and their subscriptions.
 * A subscriber (email address) exists once and has one subscription per list.
 *
 * File name: SubscriberRepository.php
 */

use PDO;

class SubscriberRepository
{
    public const TABLE_LISTS = 'frontendnewsletter_lists';
    public const TABLE_SUBSCRIBERS = 'frontendnewsletter_subscribers';
    public const TABLE_SUBSCRIPTIONS = 'frontendnewsletter_subscriptions';

    public const STATUS_PENDING = 'pending'; // registered, the link of the email has not been confirmed yet
    public const STATUS_ACTIVE = 'active'; // confirmed: gets the newsletters
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    /** @var object PDO or WireDatabasePDO of ProcessWire */
    protected object $database;
    protected ?Statistics $statistics;

    public function __construct(object $database, ?Statistics $statistics = null)
    {
        $this->database = $database;
        $this->statistics = $statistics;
    }

    /**
     * Create the tables (existing tables stay as they are)
     * @param string $engine
     * @param string $charset
     * @return void
     */
    public function createTables(string $engine = 'InnoDB', string $charset = 'utf8mb4'): void
    {
        $options = 'ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset;
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE_LISTS . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(190) NOT NULL,
            `created_at` DATETIME NOT NULL
        ) ' . $options);
        $columns = $this->run('SHOW COLUMNS FROM `' . self::TABLE_LISTS . '`')->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_diff_key([ // columns missing in tables of an older version
            'description' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'public' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1', // offered in the registration form
            'translations' => 'TEXT NULL', // JSON: language id => title, description
        ], array_flip($columns)) as $name => $type) {
            $this->database->exec('ALTER TABLE `' . self::TABLE_LISTS . '` ADD `' . $name . '` ' . $type);
        }
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE_SUBSCRIBERS . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(190) NOT NULL,
            `firstname` VARCHAR(128) NOT NULL DEFAULT \'\',
            `lastname` VARCHAR(128) NOT NULL DEFAULT \'\',
            `gender` VARCHAR(64) NOT NULL DEFAULT \'\',
            `language_id` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL,
            UNIQUE KEY `email` (`email`)
        ) ' . $options);
        if (!$this->run('SHOW COLUMNS FROM `' . self::TABLE_SUBSCRIBERS . "` LIKE 'gender'")->fetch()) {
            $this->database->exec('ALTER TABLE `' . self::TABLE_SUBSCRIBERS . "` ADD `gender` VARCHAR(64) NOT NULL DEFAULT '' AFTER `lastname`");
        }
        $this->database->exec('ALTER TABLE `' . self::TABLE_SUBSCRIBERS . "` MODIFY `gender` VARCHAR(64) NOT NULL DEFAULT ''"); // was CHAR(1)
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE_SUBSCRIPTIONS . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `subscriber_id` INT UNSIGNED NOT NULL,
            `list_id` INT UNSIGNED NOT NULL,
            `status` VARCHAR(16) NOT NULL,
            `confirm_hash` CHAR(64) NULL DEFAULT NULL,
            `requested_at` DATETIME NOT NULL,
            `confirmed_at` DATETIME NULL DEFAULT NULL,
            `unsubscribed_at` DATETIME NULL DEFAULT NULL,
            UNIQUE KEY `subscriber_list` (`subscriber_id`, `list_id`),
            KEY `confirm_hash` (`confirm_hash`),
            KEY `list_status` (`list_id`, `status`)
        ) ' . $options);
        $index = $this->run('SHOW INDEX FROM `' . self::TABLE_SUBSCRIPTIONS . "` WHERE `Key_name` = 'confirm_hash'")->fetch(PDO::FETCH_ASSOC);
        if ($index && !(int)$index['Non_unique']) { // unique in tables of an older version: now one link can confirm several lists
            $this->database->exec('ALTER TABLE `' . self::TABLE_SUBSCRIPTIONS . '` DROP INDEX `confirm_hash`, ADD INDEX `confirm_hash` (`confirm_hash`)');
        }
    }

    /**
     * @return void
     */
    public function dropTables(): void
    {
        foreach ([self::TABLE_SUBSCRIPTIONS, self::TABLE_SUBSCRIBERS, self::TABLE_LISTS] as $table) {
            $this->database->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }

    // ------------------------------------------------------------------ lists

    /**
     * @param string $title
     * @param int|null $now
     * @return int id of the new list
     */
    public function addList(string $title, ?int $now = null): int
    {
        $this->run('INSERT INTO `' . self::TABLE_LISTS . '` (`title`, `created_at`) VALUES (:title, :now)',
            ['title' => $title, 'now' => self::date($now)]);
        return (int)$this->database->lastInsertId();
    }

    /**
     * The default list: the oldest one, created on install. It cannot be deleted, see FrontendNewsletter::deleteList().
     * @return int 0 if there is no list
     */
    public function defaultListId(): int
    {
        return (int)$this->run('SELECT `id` FROM `' . self::TABLE_LISTS . '` ORDER BY `id` LIMIT 1')->fetchColumn();
    }

    /**
     * All lists, oldest first
     * @return array id => row, "translations" as array (language id => title, description)
     */
    public function lists(): array
    {
        $lists = [];
        foreach ($this->run('SELECT * FROM `' . self::TABLE_LISTS . '` ORDER BY `id`')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $translations = json_decode((string)$row['translations'], true);
            $lists[(int)$row['id']] = ['translations' => is_array($translations) ? $translations : []] + $row;
        }
        return $lists;
    }

    /**
     * @param array $data title, description, public, translations (language id => title, description)
     * @param int $id 0: new list
     * @return int id
     */
    public function saveList(array $data, int $id = 0): int
    {
        $limit = fn(mixed $text, int $length): string => mb_substr(trim((string)$text), 0, $length);
        $translations = [];
        foreach ($data['translations'] ?? [] as $language => $texts) {
            $texts = ['title' => $limit($texts['title'] ?? '', 190), 'description' => $limit($texts['description'] ?? '', 500)];
            if ((int)$language > 0 && implode('', $texts) !== '') {
                $translations[(int)$language] = $texts;
            }
        }
        $id = $id ?: $this->addList($limit($data['title'], 190));
        $this->run('UPDATE `' . self::TABLE_LISTS . '` SET `title` = :title, `description` = :description, `public` = :public, `translations` = :translations
            WHERE `id` = :id', ['title' => $limit($data['title'], 190), 'description' => $limit($data['description'] ?? '', 500), 'public' => (int)(bool)($data['public'] ?? true),
            'translations' => (string)json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_FORCE_OBJECT), 'id' => $id]);
        return $id;
    }

    /**
     * The default list was called "Newsletter" in an older version. An empty title stands for the translated text of
     * the module. Own titles stay as they are.
     */
    public function renameOldDefaultList(): void
    {
        $this->run('UPDATE `' . self::TABLE_LISTS . "` SET `title` = '' WHERE `id` = :id AND `title` = 'Newsletter'
            AND `description` = '' AND COALESCE(`translations`, '') IN ('', '{}')", ['id' => $this->defaultListId()]);
    }

    /**
     * Delete a list with its subscriptions. Subscribers without another list are deleted too.
     * @param int $id
     * @return bool
     */
    public function deleteList(int $id): bool
    {
        $this->run('DELETE s FROM `' . self::TABLE_SUBSCRIBERS . '` s JOIN `' . self::TABLE_SUBSCRIPTIONS . '` u ON u.`subscriber_id` = s.`id` AND u.`list_id` = :list
            LEFT JOIN `' . self::TABLE_SUBSCRIPTIONS . '` o ON o.`subscriber_id` = s.`id` AND o.`list_id` <> :list2 WHERE o.`id` IS NULL', ['list' => $id, 'list2' => $id]);
        $this->run('DELETE FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `list_id` = :list', ['list' => $id]);
        $this->removeNames();
        return (bool)$this->run('DELETE FROM `' . self::TABLE_LISTS . '` WHERE `id` = :id', ['id' => $id])->rowCount();
    }

    /**
     * @param int $id
     * @return bool
     */
    public function listExists(int $id): bool
    {
        return (bool)$this->run('SELECT COUNT(*) FROM `' . self::TABLE_LISTS . '` WHERE `id` = :id', ['id' => $id])->fetchColumn();
    }

    // ------------------------------------------------------------------ registration

    /**
     * Register an email address for one or more lists. The subscriptions stay pending until their common link is confirmed.
     * An active subscription is not changed (also not its name: anybody could enter the address).
     * @param int|int[] $listIds
     * @param array $data email, firstname, lastname, gender, language_id
     * @param string $confirmHash hash of the token of the new confirmation link
     * @param int $resendSeconds a pending subscription gets a new link only after this time
     * @param int|null $now
     * @return array|null the (first) subscription that needs the confirmation email, null if no email is to be sent
     */
    public function register(int|array $listIds, array $data, string $confirmHash, int $resendSeconds = 0, ?int $now = null): ?array
    {
        [$subscription, $newLists] = $this->store($listIds, $data, $confirmHash, $resendSeconds, $now);
        foreach ($newLists as $listId) {
            $this->statistics?->add(Statistics::REGISTERED, $listId, $now);
        }
        return $subscription;
    }

    /**
     * @return array [subscription or null, see register(), ids of the lists with a new registration (not: a new email)]
     */
    protected function store(int|array $listIds, array $data, string $confirmHash, int $resendSeconds, ?int $now): array
    {
        $now ??= time();
        $email = Rules::normalizeEmail((string)($data['email'] ?? ''));
        $names = [
            'firstname' => mb_substr(trim((string)($data['firstname'] ?? '')), 0, 128),
            'lastname' => mb_substr(trim((string)($data['lastname'] ?? '')), 0, 128),
            'gender' => Rules::isGenderKey((string)($data['gender'] ?? '')) ? (string)$data['gender'] : '',
            'language' => (int)($data['language_id'] ?? 0),
        ];
        $this->run('INSERT IGNORE INTO `' . self::TABLE_SUBSCRIBERS . '` (`email`, `firstname`, `lastname`, `gender`, `language_id`, `created_at`)
            VALUES (:email, :firstname, :lastname, :gender, :language, :now)', ['email' => $email, 'now' => self::date($now)] + $names);
        $subscriberId = (int)$this->run('SELECT `id` FROM `' . self::TABLE_SUBSCRIBERS . '` WHERE `email` = :email', ['email' => $email])->fetchColumn();
        if (!$subscriberId) {
            return [null, []];
        }

        // two requests at the same time: only one of them changes the rows, so only one email is sent
        $changed = 0;
        $newLists = [];
        $open = $this->subscriptionsOf($subscriberId);
        foreach ((array)$listIds as $listId) {
            $before = $changed;
            $added = $this->run('INSERT IGNORE INTO `' . self::TABLE_SUBSCRIPTIONS . '` (`subscriber_id`, `list_id`, `status`, `confirm_hash`, `requested_at`)
                VALUES (:subscriber, :list, :status, :hash, :now)', ['subscriber' => $subscriberId, 'list' => (int)$listId,
                'status' => self::STATUS_PENDING, 'hash' => $confirmHash, 'now' => self::date($now)])->rowCount();
            $changed += $added ?: $this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '`
                SET `status` = :pending, `confirm_hash` = :hash, `requested_at` = :now
                WHERE `subscriber_id` = :subscriber AND `list_id` = :list AND (`status` = :unsubscribed
                    OR (`status` = :pending2 AND `requested_at` <= :before))', [
                'pending' => self::STATUS_PENDING, 'pending2' => self::STATUS_PENDING, 'unsubscribed' => self::STATUS_UNSUBSCRIBED,
                'hash' => $confirmHash, 'now' => self::date($now), 'before' => self::date($now - $resendSeconds),
                'subscriber' => $subscriberId, 'list' => (int)$listId])->rowCount();
            if ($changed > $before && !isset($open[(int)$listId])) {
                $newLists[] = (int)$listId;
            }
        }
        if (!$changed) {
            return [null, []]; // already active or an email was sent a moment ago
        }
        if (!$this->hasActive($subscriberId)) {
            $this->run('UPDATE `' . self::TABLE_SUBSCRIBERS . '` SET `firstname` = :firstname, `lastname` = :lastname, `gender` = :gender, `language_id` = :language
                WHERE `id` = :id', $names + ['id' => $subscriberId]);
        }
        return [$this->findByHash($confirmHash), $newLists];
    }

    /**
     * The confirmation email could not be sent: the next registration may send a new one at once
     * @param string $confirmHash hash of the link that did not arrive
     * @return void
     */
    public function allowResend(string $confirmHash): void
    {
        $this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '` SET `requested_at` = :old WHERE `confirm_hash` = :hash AND `status` = :status',
            ['old' => '2000-01-01 00:00:00', 'hash' => $confirmHash, 'status' => self::STATUS_PENDING]);
    }

    /**
     * Confirm all pending subscriptions of a link
     * @param string $confirmHash
     * @param int|null $now
     * @return bool false if the link is unknown or was already used
     */
    public function confirm(string $confirmHash, ?int $now = null): bool
    {
        $rows = $this->run('SELECT `list_id`, `requested_at` FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `confirm_hash` = :hash AND `status` = :pending',
            ['hash' => $confirmHash, 'pending' => self::STATUS_PENDING])->fetchAll(PDO::FETCH_ASSOC);
        if (!$this->activate($confirmHash, $now)) {
            return false;
        }
        foreach ($rows as $row) {
            $this->statistics?->add(Statistics::CONFIRMED, (int)$row['list_id'], $now);
            $this->statistics?->add(Statistics::COMPLETED, (int)$row['list_id'], (int)strtotime($row['requested_at']));
        }
        return true;
    }

    protected function activate(string $confirmHash, ?int $now): bool
    {
        return (bool)$this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '`
            SET `status` = :active, `confirmed_at` = :now, `unsubscribed_at` = NULL, `confirm_hash` = NULL
            WHERE `confirm_hash` = :hash AND `status` = :pending', ['active' => self::STATUS_ACTIVE, 'now' => self::date($now),
            'hash' => $confirmHash, 'pending' => self::STATUS_PENDING])->rowCount();
    }

    /**
     * Change the data of a subscriber
     * @param int $subscriberId
     * @param array $data firstname, lastname, gender, language_id: only those that change
     * @return void
     */
    public function update(int $subscriberId, array $data): void
    {
        $values = [];
        foreach (['firstname', 'lastname'] as $name) {
            if (isset($data[$name])) {
                $values[$name] = mb_substr(trim((string)$data[$name]), 0, 128);
            }
        }
        if (isset($data['gender'])) {
            $values['gender'] = Rules::isGenderKey((string)$data['gender']) ? (string)$data['gender'] : '';
        }
        if (isset($data['language_id'])) {
            $values['language_id'] = (int)$data['language_id'];
        }
        if ($values) {
            $this->run('UPDATE `' . self::TABLE_SUBSCRIBERS . '` SET ' . implode(', ', array_map(fn(string $name): string => "`$name` = :$name", array_keys($values)))
                . ' WHERE `id` = :id', $values + ['id' => $subscriberId]);
        }
    }

    /**
     * Active subscription for one more list. Only for subscribers whose address is already confirmed.
     * @param int $subscriberId
     * @param int $listId
     * @param int|null $now
     * @return bool false if it is already active
     */
    public function activateList(int $subscriberId, int $listId, ?int $now = null): bool
    {
        $keys = ['subscriber' => $subscriberId, 'list' => $listId];
        $before = $this->run('SELECT `status`, `requested_at` FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `subscriber_id` = :subscriber AND `list_id` = :list', $keys)
            ->fetch(PDO::FETCH_ASSOC) ?: ['status' => '', 'requested_at' => ''];
        $pending = $before['status'] === self::STATUS_PENDING;
        $values = $keys + ['now' => self::date($now), 'now2' => self::date($now), 'active' => self::STATUS_ACTIVE];
        $changed = $before['status'] === ''
            ? $this->run('INSERT IGNORE INTO `' . self::TABLE_SUBSCRIPTIONS . '` (`subscriber_id`, `list_id`, `status`, `requested_at`, `confirmed_at`)
                VALUES (:subscriber, :list, :active, :now, :now2)', $values)->rowCount()
            : $this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '` SET `status` = :active, `requested_at` = ' . ($pending ? '`requested_at`' : ':now3') . ',
                `confirmed_at` = :now, `unsubscribed_at` = NULL, `confirm_hash` = NULL
                WHERE `subscriber_id` = :subscriber AND `list_id` = :list AND `status` <> :active2',
                $keys + ['now' => self::date($now), 'active' => self::STATUS_ACTIVE, 'active2' => self::STATUS_ACTIVE] + ($pending ? [] : ['now3' => self::date($now)]))->rowCount();
        if ($changed) { // counts like a registration that is confirmed at once
            if (!$pending) {
                $this->statistics?->add(Statistics::REGISTERED, $listId, $now);
            }
            $this->statistics?->add(Statistics::CONFIRMED, $listId, $now);
            $this->statistics?->add(Statistics::COMPLETED, $listId, $pending ? (int)strtotime($before['requested_at']) : $now);
        }
        return (bool)$changed;
    }

    /**
     * End a subscription. The address is kept until deleteUnsubscribed(), the names and the salutation are removed at once
     * if the subscriber has no other subscription.
     * @param int $id id of the subscription
     * @param int|null $now
     * @return bool false if there is nothing to end
     */
    public function unsubscribe(int $id, ?int $now = null): bool
    {
        $before = $this->find($id);
        $changed = (bool)$this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '`
            SET `status` = :unsubscribed, `unsubscribed_at` = :now, `confirm_hash` = NULL
            WHERE `id` = :id AND `status` <> :unsubscribed2', ['unsubscribed' => self::STATUS_UNSUBSCRIBED,
            'unsubscribed2' => self::STATUS_UNSUBSCRIBED, 'now' => self::date($now), 'id' => $id])->rowCount();
        if ($changed) {
            $this->removeNames();
            if ($before && $before['status'] === self::STATUS_ACTIVE) {
                $this->statistics?->add(Statistics::UNSUBSCRIBED, (int)$before['list_id'], $now);
            }
        }
        return $changed;
    }

    /**
     * Names and salutations are only stored as long as there is a subscription that has not ended
     */
    protected function removeNames(): void
    {
        $this->run('UPDATE `' . self::TABLE_SUBSCRIBERS . "` s SET s.`firstname` = '', s.`lastname` = '', s.`gender` = ''
            WHERE CONCAT(s.`firstname`, s.`lastname`, s.`gender`) <> '' AND EXISTS (SELECT 1 FROM `" . self::TABLE_SUBSCRIPTIONS . '` e WHERE e.`subscriber_id` = s.`id`)
                AND NOT EXISTS (SELECT 1 FROM `' . self::TABLE_SUBSCRIPTIONS . '` o WHERE o.`subscriber_id` = s.`id` AND o.`status` <> :unsubscribed)',
            ['unsubscribed' => self::STATUS_UNSUBSCRIBED]);
    }

    /**
     * New confirmation link for a pending subscription and all others that were registered together with it
     * @param int $id
     * @param string $confirmHash
     * @param int|null $now
     * @return bool false if it is not pending
     */
    public function renewConfirmation(int $id, string $confirmHash, ?int $now = null): bool
    {
        $old = (string)($this->find($id)['confirm_hash'] ?? '');
        return $old !== '' && $this->run('UPDATE `' . self::TABLE_SUBSCRIPTIONS . '` SET `confirm_hash` = :hash, `requested_at` = :now
            WHERE `confirm_hash` = :old AND `status` = :status', ['hash' => $confirmHash, 'now' => self::date($now), 'old' => $old,
            'status' => self::STATUS_PENDING])->rowCount();
    }

    /**
     * Add an active subscription for somebody who has already given the consent (import)
     * @param int $listId
     * @param array $data email, firstname, lastname, gender, language_id
     * @param int|null $now
     * @return bool false if the address already has a subscription for this list, also an ended or pending one
     */
    public function import(int $listId, array $data, ?int $now = null): bool
    {
        if ($this->findByEmail($listId, (string)$data['email'])) {
            return false;
        }
        [, $hash] = Rules::createToken();
        if (!$this->store($listId, $data, $hash, 0, $now)[0] || !$this->activate($hash, $now)) {
            return false;
        }
        $this->statistics?->add(Statistics::ADDED, $listId, $now);
        return true;
    }

    /**
     * Delete a subscription at once, with the data of the subscriber if it was the only one
     * @param int $id id of the subscription
     * @return bool
     */
    public function delete(int $id): bool
    {
        $subscription = $this->find($id);
        if (!$subscription) {
            return false;
        }
        $this->run('DELETE FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `id` = :id', ['id' => $id]);
        $this->run('DELETE s FROM `' . self::TABLE_SUBSCRIBERS . '` s LEFT JOIN `' . self::TABLE_SUBSCRIPTIONS . '` u ON u.`subscriber_id` = s.`id`
            WHERE s.`id` = :id AND u.`id` IS NULL', ['id' => (int)$subscription['subscriber_id']]);
        $this->removeNames();
        return true;
    }

    /**
     * Delete registrations that were not confirmed
     * @param int $before registered before this time
     * @return int number of deleted registrations
     */
    public function deletePending(int $before): int
    {
        return $this->deleteOld(self::STATUS_PENDING, 'requested_at', $before);
    }

    /**
     * Delete ended subscriptions
     * @param int $before unsubscribed before this time
     * @return int number of deleted subscriptions
     */
    public function deleteUnsubscribed(int $before): int
    {
        return $this->deleteOld(self::STATUS_UNSUBSCRIBED, 'unsubscribed_at', $before);
    }

    protected function deleteOld(string $status, string $column, int $before): int
    {
        return $this->run('DELETE FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `status` = :status AND `' . $column . '` < :before',
            ['status' => $status, 'before' => self::date($before)])->rowCount();
    }

    /**
     * Delete the personal data of subscribers without any subscription, and names that are not needed any more
     * @param int|null $now
     * @return int number of deleted subscribers
     */
    public function deleteOrphans(?int $now = null): int
    {
        $this->removeNames();
        // not those of the last hour: a registration that is being saved right now has no subscription yet
        return $this->run('DELETE s FROM `' . self::TABLE_SUBSCRIBERS . '` s
            LEFT JOIN `' . self::TABLE_SUBSCRIPTIONS . '` u ON u.`subscriber_id` = s.`id`
            WHERE u.`id` IS NULL AND s.`created_at` < :before', ['before' => self::date(($now ?? time()) - 3600)])->rowCount();
    }

    // ------------------------------------------------------------------ search

    /**
     * @param int $id id of the subscription
     * @return array|null subscription with email, firstname, lastname, gender and language_id
     */
    public function find(int $id): ?array
    {
        return $this->findBy('u.`id` = :value', $id);
    }

    /**
     * @param string $confirmHash
     * @return array|null
     */
    public function findByHash(string $confirmHash): ?array
    {
        return $this->findBy('u.`confirm_hash` = :value', $confirmHash);
    }

    /**
     * Subscriptions that a link confirms
     * @param string $confirmHash
     * @return int[] ids of the lists
     */
    public function listsOfHash(string $confirmHash): array
    {
        return array_map('intval', $this->run('SELECT `list_id` FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `confirm_hash` = :hash ORDER BY `list_id`',
            ['hash' => $confirmHash])->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Subscriptions of a subscriber that have not ended
     * @param int $subscriberId
     * @param bool $onlyActive without those that are not confirmed yet
     * @return array id of the list => id of the subscription
     */
    public function subscriptionsOf(int $subscriberId, bool $onlyActive = false): array
    {
        return array_map('intval', $this->run('SELECT `list_id`, `id` FROM `' . self::TABLE_SUBSCRIPTIONS . '`
            WHERE `subscriber_id` = :id AND `status` ' . ($onlyActive ? '=' : '<>') . ' :status ORDER BY `list_id`', ['id' => $subscriberId,
            'status' => $onlyActive ? self::STATUS_ACTIVE : self::STATUS_UNSUBSCRIBED])->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Number of people with an active subscription of at least one of the lists
     * @param int[] $listIds
     * @return int
     */
    public function countRecipients(array $listIds): int
    {
        return !$listIds ? 0 : (int)$this->run('SELECT COUNT(DISTINCT `subscriber_id`) FROM `' . self::TABLE_SUBSCRIPTIONS . '`
            WHERE `status` = :active AND `list_id` IN (' . implode(',', array_map('intval', $listIds)) . ')', ['active' => self::STATUS_ACTIVE])->fetchColumn();
    }

    /**
     * Number of people per language with an active subscription of at least one of the lists
     * @param int[] $listIds
     * @return array id of the language => number
     */
    public function countLanguages(array $listIds): array
    {
        return !$listIds ? [] : array_map('intval', $this->run('SELECT s.`language_id`, COUNT(DISTINCT s.`id`) FROM `' . self::TABLE_SUBSCRIPTIONS . '` u
            JOIN `' . self::TABLE_SUBSCRIBERS . '` s ON s.`id` = u.`subscriber_id` WHERE u.`status` = :active
                AND u.`list_id` IN (' . implode(',', array_map('intval', $listIds)) . ') GROUP BY s.`language_id`', ['active' => self::STATUS_ACTIVE])->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @param int $listId
     * @param string $email
     * @return array|null
     */
    public function findByEmail(int $listId, string $email): ?array
    {
        return $this->findBy('u.`list_id` = ' . $listId . ' AND s.`email` = :value', Rules::normalizeEmail($email));
    }

    /**
     * All subscriptions of an email address in all lists, also of variants of the address (Rules::emailKey())
     * @param string $email
     * @return array rows as in search(), sorted by list
     */
    public function findAllByEmail(string $email): array
    {
        $key = Rules::emailKey($email);
        if ($key === '') {
            return [];
        }
        // the variants all have the same domain and the same first character
        $domain = substr($key, strrpos($key, '@') + 1);
        $like = fn(string $domain): string => addcslashes(mb_substr($key, 0, 1), '%_\\') . '%@' . addcslashes($domain, '%_\\');
        $rows = $this->run('SELECT u.*, s.`email`, s.`firstname`, s.`lastname`, s.`gender`, s.`language_id`
            FROM `' . self::TABLE_SUBSCRIPTIONS . '` u JOIN `' . self::TABLE_SUBSCRIBERS . '` s ON s.`id` = u.`subscriber_id`
            WHERE s.`email` LIKE :domain OR s.`email` LIKE :alias ORDER BY u.`list_id`, u.`id`',
            ['domain' => $like($domain), 'alias' => $like($domain === 'gmail.com' ? 'googlemail.com' : $domain)])->fetchAll(PDO::FETCH_ASSOC);
        return array_values(array_filter($rows, fn(array $row): bool => Rules::emailKey($row['email']) === $key));
    }

    /**
     * @param int $listId 0: all lists, one row per subscription
     * @param string $text part of the email address or the name, '' for all
     * @param string $status '' for all
     * @param int $limit 0: no limit
     * @param int $offset
     * @return array ['total' => int, 'rows' => array], sorted by email address
     */
    public function search(int $listId, string $text = '', string $status = '', int $limit = 0, int $offset = 0): array
    {
        $from = ' FROM `' . self::TABLE_SUBSCRIPTIONS . '` u JOIN `' . self::TABLE_SUBSCRIBERS . '` s ON s.`id` = u.`subscriber_id` WHERE ' . ($listId ? 'u.`list_id` = :list' : '1');
        $values = $listId ? ['list' => $listId] : [];
        if ($status !== '') {
            $from .= ' AND u.`status` = :status';
            $values['status'] = $status;
        }
        if ($text !== '') {
            $from .= " AND (s.`email` LIKE :email OR CONCAT(s.`firstname`, ' ', s.`lastname`) LIKE :name)";
            $values['email'] = $values['name'] = '%' . addcslashes($text, '%_\\') . '%';
        }
        return [
            'total' => (int)$this->run('SELECT COUNT(*)' . $from, $values)->fetchColumn(),
            'rows' => $this->run('SELECT u.*, s.`email`, s.`firstname`, s.`lastname`, s.`gender`, s.`language_id`' . $from . ' ORDER BY s.`email`, u.`list_id`'
                . ($limit ? ' LIMIT ' . max(0, $offset) . ', ' . $limit : ''), $values)->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /**
     * Number of subscriptions of a list per status
     * @param int $listId 0: all lists
     * @return array ['pending' => int, 'active' => int, 'unsubscribed' => int]
     */
    public function countByStatus(int $listId): array
    {
        $counts = [self::STATUS_PENDING => 0, self::STATUS_ACTIVE => 0, self::STATUS_UNSUBSCRIBED => 0];
        $rows = $this->run('SELECT `status`, COUNT(*) AS `number` FROM `' . self::TABLE_SUBSCRIPTIONS . '`
            ' . ($listId ? 'WHERE `list_id` = :list' : '') . ' GROUP BY `status`', $listId ? ['list' => $listId] : [])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $counts[$row['status']] = (int)$row['number'];
        }
        return $counts;
    }

    protected function findBy(string $where, int|string $value): ?array
    {
        $row = $this->run('SELECT u.*, s.`email`, s.`firstname`, s.`lastname`, s.`gender`, s.`language_id`
            FROM `' . self::TABLE_SUBSCRIPTIONS . '` u JOIN `' . self::TABLE_SUBSCRIBERS . '` s ON s.`id` = u.`subscriber_id`
            WHERE ' . $where . ' ORDER BY u.`id` LIMIT 1', ['value' => $value])->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    protected function hasActive(int $subscriberId): bool
    {
        return (bool)$this->run('SELECT COUNT(*) FROM `' . self::TABLE_SUBSCRIPTIONS . '` WHERE `subscriber_id` = :id AND `status` = :status',
            ['id' => $subscriberId, 'status' => self::STATUS_ACTIVE])->fetchColumn();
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

    protected static function date(?int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp ?? time());
    }
}
