<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests;

use FrontendNewsletter\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    private const MAX = ['email' => 'max@example.com', 'firstname' => 'Max', 'lastname' => 'Test', 'gender' => ''];

    public function testColumnsAreFoundByTheirHeading(): void
    {
        $this->assertSame([self::MAX], Csv::read("Nachname;Vorname;E-Mail\r\nTest;Max;max@example.com\r\n"));
        $this->assertSame([self::MAX], Csv::read("email,firstname,lastname\nmax@example.com,Max,Test"));
    }

    public function testFilesWithoutHeadings(): void
    {
        $this->assertSame([self::MAX], Csv::read("max@example.com;Max;Test"));
        $this->assertSame([['email' => 'max@example.com', 'firstname' => '', 'lastname' => '', 'gender' => '']], Csv::read("max@example.com\n\n"));
        $this->assertSame([], Csv::read(''));
    }

    public function testFilesOfOldExcelVersionsKeepTheirUmlauts(): void
    {
        $this->assertSame('Jürgen', Csv::read(mb_convert_encoding("email;vorname\na@example.com;Jürgen", 'Windows-1252', 'UTF-8'))[0]['firstname']);
    }

    public function testAnExportCanBeImportedAgain(): void
    {
        $csv = Csv::create([['email', 'firstname', 'lastname'], ['a@example.com', '=1+1', 'Semi;"colon"']]);
        $this->assertStringContainsString("'=1+1", $csv, 'no formula in a spreadsheet');
        $this->assertSame([['email' => 'a@example.com', 'firstname' => '=1+1', 'lastname' => 'Semi;"colon"', 'gender' => '']], Csv::read($csv));
    }
}
