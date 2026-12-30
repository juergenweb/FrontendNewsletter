<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Subscribers as CSV: export for spreadsheet programs and reading of an import file
 *
 * File name: Csv.php
 */

class Csv
{
    /** Names of the columns in the first line of an import file (lower case) */
    protected const COLUMNS = [
        'email' => ['email', 'e-mail', 'mail', 'e-mail-adresse', 'emailadresse', 'email address'],
        'firstname' => ['firstname', 'first name', 'first_name', 'vorname'],
        'lastname' => ['lastname', 'last name', 'last_name', 'surname', 'nachname', 'familienname'],
        'gender' => ['gender', 'salutation', 'geschlecht', 'anrede'],
    ];

    /**
     * @param array $rows rows of cells, the first one with the headings
     * @return string UTF-8 with BOM, separated by semicolons (opens directly in Excel)
     */
    public static function create(array $rows): string
    {
        $file = fopen('php://temp', 'w+');
        foreach ($rows as $row) {
            fputcsv($file, array_map([self::class, 'cell'], $row), ';', '"', '');
        }
        rewind($file);
        $csv = (string)stream_get_contents($file);
        fclose($file);
        return "\xEF\xBB\xBF" . $csv;
    }

    /**
     * A cell that starts like a formula is marked as text: visitors enter the names themselves
     * @param mixed $value
     * @return string
     */
    protected static function cell(mixed $value): string
    {
        $value = (string)$value;
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * Read an import file: comma, semicolon or tab, UTF-8 or Windows encoding. Without a line with headings the
     * columns are email, first name, last name.
     * @param string $csv
     * @return array rows with email, firstname, lastname, gender (not checked)
     */
    public static function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = trim(str_replace(["\r\n", "\r"], "\n", $csv), "\n");
        if ($csv === '') {
            return [];
        }
        $first = strtok($csv, "\n");
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                $delimiter = $candidate;
            }
        }
        $file = fopen('php://temp', 'w+');
        fwrite($file, $csv);
        rewind($file);
        $columns = null;
        $rows = [];
        while (($cells = fgetcsv($file, null, $delimiter, '"', '')) !== false) {
            $cells = array_map(fn($cell) => trim((string)$cell), $cells);
            if ($columns === null) {
                $columns = self::columns($cells);
                if ($columns) {
                    continue;
                }
                $columns = ['email' => 0, 'firstname' => 1, 'lastname' => 2];
            }
            $row = [];
            foreach (array_keys(self::COLUMNS) as $name) {
                // the mark of create() is removed again
                $row[$name] = preg_replace("/^'(?=[=+\-@])/", '', isset($columns[$name]) ? ($cells[$columns[$name]] ?? '') : '');
            }
            if (implode('', $cells) !== '') {
                $rows[] = $row;
            }
        }
        fclose($file);
        return $rows;
    }

    /**
     * @param array $cells first line of the file
     * @return array name => index, empty if the line has no heading for the email address
     */
    protected static function columns(array $cells): array
    {
        $columns = [];
        foreach ($cells as $index => $cell) {
            foreach (self::COLUMNS as $name => $headings) {
                if (!isset($columns[$name]) && in_array(mb_strtolower($cell), $headings, true)) {
                    $columns[$name] = $index;
                }
            }
        }
        return isset($columns['email']) ? $columns : [];
    }
}
