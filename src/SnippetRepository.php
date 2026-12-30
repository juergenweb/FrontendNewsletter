<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Database access: snippets, texts that can be inserted in every newsletter
 *
 * File name: SnippetRepository.php
 */

use PDO;

class SnippetRepository
{
    public const TABLE = 'frontendnewsletter_snippets';
    public const MAX_TITLE = 190;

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
            `title` VARCHAR(' . self::MAX_TITLE . ') NOT NULL,
            `body` MEDIUMTEXT NOT NULL,
            `translations` MEDIUMTEXT NULL,
            `updated_at` DATETIME NOT NULL
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset); // translations: JSON, language id => body
    }

    public function dropTable(): void
    {
        $this->database->exec('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /**
     * @param array $data title, body, translations (language id => body)
     * @param int $id 0: new snippet
     * @return int id
     */
    public function save(array $data, int $id = 0): int
    {
        // an empty editor may contain "<p>&nbsp;</p>"
        $translations = array_filter($data['translations'] ?? [], fn(mixed $body): bool => Rules::hasContent((string)$body));
        $values = [
            'title' => mb_substr(trim((string)$data['title']), 0, self::MAX_TITLE),
            'body' => (string)$data['body'],
            'translations' => (string)json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_FORCE_OBJECT),
            'now' => date('Y-m-d H:i:s'),
        ];
        if ($id) {
            $this->run('UPDATE `' . self::TABLE . '` SET `title` = :title, `body` = :body, `translations` = :translations, `updated_at` = :now WHERE `id` = :id', $values + ['id' => $id]);
            return $id;
        }
        $this->run('INSERT INTO `' . self::TABLE . '` (`title`, `body`, `translations`, `updated_at`) VALUES (:title, :body, :translations, :now)', $values);
        return (int)$this->database->lastInsertId();
    }

    /**
     * @return array id => row, sorted by title
     */
    public function all(): array
    {
        $result = [];
        foreach ($this->run('SELECT * FROM `' . self::TABLE . '` ORDER BY `title`, `id`')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $translations = json_decode((string)$row['translations'], true);
            $row['translations'] = is_array($translations) ? $translations : [];
            $result[(int)$row['id']] = $row;
        }
        return $result;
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
