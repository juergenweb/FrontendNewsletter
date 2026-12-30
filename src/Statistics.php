<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Anonymous statistics: only numbers per day and list, no personal data. They stay when the data of the subscribers
 * is deleted.
 *
 * File name: Statistics.php
 */

use PDO;

class Statistics
{
    public const TABLE = 'frontendnewsletter_statistics';

    public const REGISTERED = 'registered'; // registrations that need a confirmation
    public const CONFIRMED = 'confirmed'; // on the day of the confirmation
    public const COMPLETED = 'completed'; // confirmed registrations on the day of the REGISTRATION: for the confirmation rate
    public const ADDED = 'added'; // active at once: import or added by hand
    public const UNSUBSCRIBED = 'unsubscribed';
    public const SENT = 'sent'; // emails, list 0
    public const FAILED = 'failed'; // emails, list 0. Less if they are queued again
    public const ACTIVE = 'active'; // number of active subscribers on this day. List 0: people, each counted once

    public const PERIODS = ['30', '90', '12m', 'year', 'all'];
    public const MAX_DAYS = 92; // longer periods are shown per month

    /** @var object PDO or WireDatabasePDO of ProcessWire */
    protected object $database;

    public function __construct(object $database)
    {
        $this->database = $database;
    }

    public function createTable(string $engine = 'InnoDB', string $charset = 'utf8mb4'): void
    {
        $this->database->exec('CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `day` DATE NOT NULL,
            `list_id` INT UNSIGNED NOT NULL,
            `metric` VARCHAR(16) NOT NULL,
            `number` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`day`, `list_id`, `metric`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset);
    }

    public function dropTable(): void
    {
        $this->database->exec('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /**
     * Count something. Statistics never break a registration or the sending: errors are ignored, for example if the
     * files are new and the table does not exist yet.
     * @param string $metric
     * @param int $listId
     * @param int|null $time
     * @param int $number
     * @return void
     */
    public function add(string $metric, int $listId = 0, ?int $time = null, int $number = 1): void
    {
        try {
            $this->run('INSERT INTO `' . self::TABLE . '` (`day`, `list_id`, `metric`, `number`) VALUES (:day, :list, :metric, :number)
                ON DUPLICATE KEY UPDATE `number` = `number` + VALUES(`number`)', ['day' => date('Y-m-d', $time ?? time()), 'list' => $listId, 'metric' => $metric, 'number' => $number]);
        } catch (\Exception) {
            return;
        }
    }

    /**
     * Store the number of active subscribers for a day
     * @param string $day Y-m-d
     * @param int|null $time count those who were active at this time, null: now
     * @return void
     */
    public function saveActive(string $day, ?int $time = null): void
    {
        $table = '`' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '`';
        $values = $time === null ? ['status' => SubscriberRepository::STATUS_ACTIVE]
            : ['time' => date('Y-m-d H:i:s', $time), 'time2' => date('Y-m-d H:i:s', $time)];
        $where = $time === null ? '`status` = :status' : '`confirmed_at` <= :time AND (`unsubscribed_at` IS NULL OR `unsubscribed_at` > :time2)';
        $counts = $this->run('SELECT `list_id`, COUNT(*) FROM ' . $table . ' WHERE ' . $where . ' GROUP BY `list_id`', $values)->fetchAll(PDO::FETCH_KEY_PAIR);
        $lists = $this->run('SELECT `id` FROM `' . SubscriberRepository::TABLE_LISTS . '`')->fetchAll(PDO::FETCH_COLUMN);
        $numbers = [0 => (int)$this->run('SELECT COUNT(DISTINCT `subscriber_id`) FROM ' . $table . ' WHERE ' . $where, $values)->fetchColumn()];
        foreach ($lists as $id) {
            $numbers[(int)$id] = (int)($counts[$id] ?? 0);
        }
        foreach ($numbers as $id => $number) {
            $this->run('INSERT INTO `' . self::TABLE . '` (`day`, `list_id`, `metric`, `number`) VALUES (:day, :list, :metric, :number)
                ON DUPLICATE KEY UPDATE `number` = VALUES(`number`)', ['day' => $day, 'list' => $id, 'metric' => self::ACTIVE, 'number' => $number]);
        }
    }

    /**
     * First installation of the statistics: numbers of the data that is still there
     * @return void
     */
    public function fillFromExistingData(): void
    {
        if ($this->run('SELECT 1 FROM `' . self::TABLE . '` LIMIT 1')->fetchColumn()) {
            return;
        }
        $days = [];
        foreach ($this->run('SELECT `list_id`, `requested_at`, `confirmed_at`, `unsubscribed_at` FROM `' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '`')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $list = (int)$row['list_id'];
            $requested = (int)strtotime($row['requested_at']);
            $confirmed = $row['confirmed_at'] ? (int)strtotime($row['confirmed_at']) : 0;
            if ($confirmed && $confirmed === $requested) { // nobody confirms an email in the same second
                $this->add(self::ADDED, $list, $confirmed);
            } else {
                $this->add(self::REGISTERED, $list, $requested);
                if ($confirmed) {
                    $this->add(self::CONFIRMED, $list, $confirmed);
                    $this->add(self::COMPLETED, $list, $requested);
                }
            }
            if ($confirmed) {
                $days[date('Y-m-d', $confirmed)] = true;
            }
            if ($row['unsubscribed_at']) {
                $this->add(self::UNSUBSCRIBED, $list, (int)strtotime($row['unsubscribed_at']));
                $days[substr($row['unsubscribed_at'], 0, 10)] = true;
            }
        }
        foreach (array_keys($days) as $day) {
            $this->saveActive($day, (int)strtotime($day . ' 23:59:59'));
        }
        foreach ($this->run('SELECT `started_at`, `sent` FROM `' . NewsletterRepository::TABLE . '` WHERE `started_at` IS NOT NULL AND `sent` > 0')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->add(self::SENT, 0, (int)strtotime($row['started_at']), (int)$row['sent']);
        }
    }

    /**
     * Numbers of a period
     * @param string $from Y-m-d, '' for all
     * @param string $to Y-m-d
     * @param int $listId 0: all lists
     * @return array metric => [day => number], ACTIVE also with the last day before the period
     */
    public function read(string $from, string $to, int $listId = 0): array
    {
        $result = array_fill_keys([self::REGISTERED, self::CONFIRMED, self::COMPLETED, self::ADDED, self::UNSUBSCRIBED, self::SENT, self::FAILED, self::ACTIVE], []);
        $values = ['from' => $from ?: '1970-01-01', 'to' => $to] + ($listId ? ['list' => $listId] : ['active' => self::ACTIVE]);
        // all lists: the sum of the lists, but every person is only once in the number of the active ones
        $rows = $this->run('SELECT `day`, `metric`, SUM(`number`) AS `number` FROM `' . self::TABLE . '` WHERE `day` BETWEEN :from AND :to
            AND ' . ($listId ? '`list_id` = :list' : '(`list_id` = 0 OR `metric` <> :active)') . ' GROUP BY `day`, `metric` ORDER BY `day`', $values)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $result[$row['metric']][$row['day']] = (int)$row['number'];
        }
        $before = $from === '' ? null : $this->run('SELECT `day`, `number` FROM `' . self::TABLE . '` WHERE `metric` = :metric AND `list_id` = :list AND `day` < :from
            ORDER BY `day` DESC LIMIT 1', ['metric' => self::ACTIVE, 'list' => $listId, 'from' => $from])->fetch(PDO::FETCH_ASSOC);
        if ($before) {
            $result[self::ACTIVE] = [$before['day'] => (int)$before['number']] + $result[self::ACTIVE];
        }
        return $result;
    }

    /**
     * @return string Y-m-d, '' without data
     */
    public function firstDay(): string
    {
        return (string)$this->run('SELECT MIN(`day`) FROM `' . self::TABLE . '`')->fetchColumn();
    }

    /**
     * @param int $listId 0: all lists
     * @return array id of the language => number of active subscribers, most first
     */
    public function countLanguages(int $listId = 0): array
    {
        return array_map('intval', $this->run('SELECT s.`language_id`, COUNT(DISTINCT s.`id`) AS `number` FROM `' . SubscriberRepository::TABLE_SUBSCRIBERS . '` s
            JOIN `' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '` u ON u.`subscriber_id` = s.`id` WHERE u.`status` = :status' . ($listId ? ' AND u.`list_id` = :list' : '')
            . ' GROUP BY s.`language_id` ORDER BY `number` DESC', ['status' => SubscriberRepository::STATUS_ACTIVE] + ($listId ? ['list' => $listId] : []))->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    // ------------------------------------------------------------------ calculation, without the database

    /**
     * First day of a period
     * @param string $period one of PERIODS
     * @param string $today Y-m-d
     * @param string $first first day with data
     * @return string Y-m-d
     */
    public static function start(string $period, string $today, string $first): string
    {
        return match ($period) {
            '30' => date('Y-m-d', strtotime($today . ' -29 days')),
            '90' => date('Y-m-d', strtotime($today . ' -89 days')),
            'year' => substr($today, 0, 4) . '-01-01',
            'all' => $first !== '' && $first < $today ? $first : $today,
            default => date('Y-m-01', strtotime(substr($today, 0, 7) . '-01 -11 months')),
        };
    }

    /**
     * The days or months of a period
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @return string[] Y-m-d up to MAX_DAYS days, otherwise Y-m
     */
    public static function buckets(string $from, string $to): array
    {
        $result = [];
        if ((new \DateTime($from))->diff(new \DateTime($to))->days < self::MAX_DAYS) {
            for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
                $result[] = $day;
            }
            return $result;
        }
        for ($month = substr($from, 0, 7); $month <= substr($to, 0, 7); $month = date('Y-m', strtotime($month . '-01 +1 month'))) {
            $result[] = $month;
        }
        return $result;
    }

    /**
     * Sum per day or month
     * @param array $days day => number
     * @param string[] $buckets
     * @return int[] in the order of the buckets
     */
    public static function sums(array $days, array $buckets): array
    {
        $result = array_fill_keys($buckets, 0);
        $length = strlen($buckets[0] ?? '');
        foreach ($days as $day => $number) {
            $key = substr((string)$day, 0, $length);
            if (isset($result[$key])) {
                $result[$key] += $number;
            }
        }
        return array_values(array_map(fn(int $number): int => max(0, $number), $result));
    }

    /**
     * The last known number at the end of every day or month
     * @param array $days day => number, sorted
     * @param string[] $buckets
     * @return array int, null before the first known number
     */
    public static function levels(array $days, array $buckets): array
    {
        $result = [];
        $level = null;
        foreach ($buckets as $bucket) {
            foreach ($days as $day => $number) {
                if (substr((string)$day, 0, strlen($bucket)) > $bucket) {
                    break;
                }
                $level = $number;
                unset($days[$day]);
            }
            $result[] = $level;
        }
        return $result;
    }

    /**
     * @param int $part
     * @param int $total
     * @return float|null percent with one decimal place, at most 100, null without a total
     */
    public static function percent(int $part, int $total): ?float
    {
        return $total > 0 ? min(100.0, round($part / $total * 100, 1)) : null;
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
