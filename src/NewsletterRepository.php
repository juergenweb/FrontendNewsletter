<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Database access: the newsletters
 *
 * File name: NewsletterRepository.php
 */

use PDO;

class NewsletterRepository
{
    public const TABLE = 'frontendnewsletter_newsletters';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SCHEDULED = 'scheduled'; // the cron job starts it at scheduled_at
    public const STATUS_SENDING = 'sending'; // the queue is being sent
    public const STATUS_PAUSED = 'paused'; // stopped by the editor
    public const STATUS_SENT = 'sent'; // the queue is finished

    /** Columns of later versions, added to existing tables by createTable() */
    protected const ADDED_COLUMNS = [
        'total' => 'INT UNSIGNED NOT NULL DEFAULT 0', // recipients when the sending started
        'sent' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'base_url' => "VARCHAR(190) NOT NULL DEFAULT ''", // address of the website: a cron job of the server does not know it
        'started_at' => 'DATETIME NULL DEFAULT NULL',
        'finished_at' => 'DATETIME NULL DEFAULT NULL',
        'images_page_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', // hidden page with the uploaded images, see OwnImages
        'unsubscribed' => 'INT UNSIGNED NOT NULL DEFAULT 0', // people who used the unsubscribe link of this newsletter
        'scheduled_at' => 'DATETIME NULL DEFAULT NULL',
        'list_ids' => 'TEXT NULL', // ids of all lists separated by commas, NULL: only list_id
        'tested_hash' => "CHAR(64) NOT NULL DEFAULT ''", // content of the last test email, see NewsletterCheck::hash()
        'translations' => 'MEDIUMTEXT NULL', // JSON: language id => subject, body, link_text
    ];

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
            `list_id` INT UNSIGNED NOT NULL,
            `subject` VARCHAR(250) NOT NULL,
            `body` MEDIUMTEXT NOT NULL,
            `page_id` INT UNSIGNED NOT NULL DEFAULT 0,
            `link_text` VARCHAR(190) NOT NULL DEFAULT \'\',
            `status` VARCHAR(16) NOT NULL DEFAULT \'' . self::STATUS_DRAFT . '\',
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            KEY `status` (`status`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset);
        $columns = $this->run('SHOW COLUMNS FROM `' . self::TABLE . '`')->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_diff_key(self::ADDED_COLUMNS, array_flip($columns)) as $name => $type) {
            $this->database->exec('ALTER TABLE `' . self::TABLE . '` ADD `' . $name . '` ' . $type);
        }
    }

    public function dropTable(): void
    {
        $this->database->exec('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /**
     * Save the content of a newsletter. Only drafts can be changed.
     * @param array $data list_ids (without it a saved newsletter keeps its lists), subject, body, page_id, link_text, translations (language id => subject, body, link_text)
     * @param int $id 0: new newsletter
     * @param int|null $now
     * @return int id
     */
    public function save(array $data, int $id = 0, ?int $now = null): int
    {
        $values = [
            'subject' => self::limit($data['subject'], 250),
            'body' => (string)$data['body'],
            'page' => (int)($data['page_id'] ?? 0),
            'link' => self::limit($data['link_text'] ?? '', 190),
            'translations' => self::encodeTranslations($data['translations'] ?? []),
            'now' => date('Y-m-d H:i:s', $now ?? time()),
        ];
        $lists = array_values(array_unique(array_filter(array_map('intval', $data['list_ids'] ?? []))));
        if ($id) {
            if ($lists) {
                $this->run('UPDATE `' . self::TABLE . '` SET `list_id` = :list, `list_ids` = :lists WHERE `id` = :id AND `status` = :draft',
                    ['list' => $lists[0], 'lists' => implode(',', $lists), 'id' => $id, 'draft' => self::STATUS_DRAFT]);
            }
            $this->run('UPDATE `' . self::TABLE . '` SET `subject` = :subject, `body` = :body, `page_id` = :page,
                `link_text` = :link, `translations` = :translations, `updated_at` = :now WHERE `id` = :id AND `status` = :draft', $values + ['id' => $id, 'draft' => self::STATUS_DRAFT]);
            return $id;
        }
        $this->run('INSERT INTO `' . self::TABLE . '` (`list_id`, `list_ids`, `subject`, `body`, `page_id`, `link_text`, `translations`, `created_at`, `updated_at`)
            VALUES (:list, :lists, :subject, :body, :page, :link, :translations, :created, :now)',
            $values + ['list' => $lists[0] ?? 0, 'lists' => implode(',', $lists), 'created' => $values['now']]);
        return (int)$this->database->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $row = $this->run('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $id])->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($row) {
            $translations = json_decode((string)($row['translations'] ?? ''), true);
            $row['translations'] = is_array($translations) ? $translations : [];
            $row['list_ids'] = self::listIds($row);
        }
        return $row;
    }

    /**
     * @param array $row
     * @return int[]
     */
    protected static function listIds(array $row): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string)($row['list_ids'] ?? $row['list_id'])))));
    }

    protected static function limit(mixed $text, int $length): string
    {
        return mb_substr(trim((string)$text), 0, $length);
    }

    /**
     * @param array $translations language id => subject, body, link_text
     * @return string JSON, only the languages with content
     */
    protected static function encodeTranslations(array $translations): string
    {
        $result = [];
        foreach ($translations as $language => $data) {
            $data = ['subject' => self::limit($data['subject'] ?? '', 250), 'body' => (string)($data['body'] ?? ''), 'link_text' => self::limit($data['link_text'] ?? '', 190)];
            $data['body'] = Rules::hasContent($data['body']) ? $data['body'] : ''; // an empty editor may contain "<p>&nbsp;</p>"
            if ((int)$language > 0 && implode('', $data) !== '') {
                $result[(int)$language] = $data;
            }
        }
        return (string)json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_FORCE_OBJECT);
    }

    /**
     * @return array rows without the text, newest first
     */
    public function all(): array
    {
        return array_map(fn(array $row): array => ['list_ids' => self::listIds($row)] + $row, $this->run('SELECT `id`, `list_id`, `list_ids`, `subject`, `page_id`, `images_page_id`, `status`, `total`, `sent`, `unsubscribed`, `created_at`, `updated_at`, `scheduled_at`, `started_at`, `finished_at`
            FROM `' . self::TABLE . '` ORDER BY `id` DESC')->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Change the status, but only from an expected one: two requests at the same time cannot do it twice
     * @param int $id
     * @param string $from
     * @param string $to
     * @return bool false if the newsletter has another status
     */
    public function changeStatus(int $id, string $from, string $to): bool
    {
        return (bool)$this->run('UPDATE `' . self::TABLE . '` SET `status` = :to WHERE `id` = :id AND `status` = :from',
            ['to' => $to, 'id' => $id, 'from' => $from])->rowCount();
    }

    /**
     * Plan the start of a draft
     * @param int $id
     * @param int $time
     * @param string $baseUrl address of the website, a cron job of the server does not know it
     * @return bool false if it is no draft
     */
    public function schedule(int $id, int $time, string $baseUrl): bool
    {
        return (bool)$this->run('UPDATE `' . self::TABLE . '` SET `status` = :scheduled, `scheduled_at` = :time, `base_url` = :url WHERE `id` = :id AND `status` = :draft',
            ['scheduled' => self::STATUS_SCHEDULED, 'time' => date('Y-m-d H:i:s', $time), 'url' => $baseUrl, 'id' => $id, 'draft' => self::STATUS_DRAFT])->rowCount();
    }

    /**
     * Scheduled newsletters whose time has come
     * @param int $now
     * @return int[] ids, the earliest first
     */
    public function due(int $now): array
    {
        return array_map('intval', $this->run('SELECT `id` FROM `' . self::TABLE . '` WHERE `status` = :scheduled AND `scheduled_at` <= :now ORDER BY `scheduled_at`, `id`',
            ['scheduled' => self::STATUS_SCHEDULED, 'now' => date('Y-m-d H:i:s', $now)])->fetchAll(PDO::FETCH_COLUMN));
    }

    public function saveStart(int $id, int $total, string $baseUrl, ?int $now = null): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `total` = :total, `sent` = 0, `base_url` = :url, `started_at` = :now, `finished_at` = NULL WHERE `id` = :id',
            ['total' => $total, 'url' => $baseUrl, 'now' => date('Y-m-d H:i:s', $now ?? time()), 'id' => $id]);
    }

    public function saveImagesPage(int $id, int $pageId): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `images_page_id` = :page WHERE `id` = :id', ['page' => $pageId, 'id' => $id]);
    }

    public function saveTested(int $id, string $hash): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `tested_hash` = :hash WHERE `id` = :id', ['hash' => $hash, 'id' => $id]);
    }

    /** @return array page id => newsletter id */
    public function imagesPages(): array
    {
        return array_map('intval', $this->run('SELECT `images_page_id`, `id` FROM `' . self::TABLE . '` WHERE `images_page_id` > 0')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Is a newsletter to this list scheduled, being sent or stopped?
     */
    public function isListInUse(int $listId): bool
    {
        return (bool)array_filter($this->all(), fn(array $row): bool => in_array($listId, $row['list_ids'], true)
            && in_array($row['status'], [self::STATUS_SCHEDULED, self::STATUS_SENDING, self::STATUS_PAUSED], true));
    }

    /**
     * Drafts are no longer meant for a deleted list
     */
    public function removeList(int $listId): void
    {
        foreach ($this->all() as $row) {
            if ($row['status'] === self::STATUS_DRAFT && in_array($listId, $row['list_ids'], true)) {
                $lists = array_values(array_diff($row['list_ids'], [$listId]));
                $this->run('UPDATE `' . self::TABLE . '` SET `list_id` = :list, `list_ids` = :lists WHERE `id` = :id',
                    ['list' => $lists[0] ?? 0, 'lists' => implode(',', $lists), 'id' => (int)$row['id']]);
            }
        }
    }

    public function countSent(int $id): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `sent` = `sent` + 1 WHERE `id` = :id', ['id' => $id]);
    }

    public function countUnsubscribed(int $id): void
    {
        $this->run('UPDATE `' . self::TABLE . '` SET `unsubscribed` = `unsubscribed` + 1 WHERE `id` = :id AND `started_at` IS NOT NULL', ['id' => $id]);
    }

    public function hasSending(): bool
    {
        return (bool)$this->run('SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE `status` = :sending', ['sending' => self::STATUS_SENDING])->fetchColumn();
    }

    /**
     * Newsletters without open emails are finished
     * @param int|null $now
     * @return int[] ids of the newsletters that are finished now
     */
    public function finish(?int $now = null): array
    {
        $ids = $this->run('SELECT n.`id` FROM `' . self::TABLE . '` n WHERE n.`status` = :sending AND NOT EXISTS
            (SELECT 1 FROM `' . QueueRepository::TABLE . '` q WHERE q.`newsletter_id` = n.`id` AND q.`status` <> :failed)',
            ['sending' => self::STATUS_SENDING, 'failed' => QueueRepository::STATUS_FAILED])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $this->run('UPDATE `' . self::TABLE . '` SET `status` = :sent, `finished_at` = :now WHERE `id` = :id AND `status` = :sending',
                ['sent' => self::STATUS_SENT, 'now' => date('Y-m-d H:i:s', $now ?? time()), 'id' => (int)$id, 'sending' => self::STATUS_SENDING]);
        }
        return array_map('intval', $ids);
    }

    public function delete(int $id): bool
    {
        return (bool)$this->run('DELETE FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $id])->rowCount();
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
