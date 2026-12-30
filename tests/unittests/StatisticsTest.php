<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Unit;

use FrontendNewsletter\Statistics;
use PHPUnit\Framework\TestCase;

class StatisticsTest extends TestCase
{
    public function testStartOfThePeriods(): void
    {
        $start = fn(string $period, string $today = '2027-03-31', string $first = '2026-12-29'): string => Statistics::start($period, $today, $first);
        $this->assertSame('2027-03-02', $start('30'));
        $this->assertSame('2027-01-01', $start('90'));
        $this->assertSame('2026-04-01', $start('12m'));
        $this->assertSame('2027-01-01', $start('year'));
        $this->assertSame('2026-12-29', $start('all'));
        $this->assertSame('2027-03-31', $start('all', first: ''));
    }

    public function testShortPeriodsPerDayLongOnesPerMonth(): void
    {
        $this->assertSame(['2027-02-27', '2027-02-28', '2027-03-01'], Statistics::buckets('2027-02-27', '2027-03-01'));
        $this->assertSame(['2026-11', '2026-12', '2027-01', '2027-02', '2027-03'], Statistics::buckets('2026-11-30', '2027-03-31'));
        $this->assertCount(90, Statistics::buckets(Statistics::start('90', '2027-04-30', ''), '2027-04-30'), 'also over the change to summer time');
    }

    public function testSums(): void
    {
        $days = ['2026-11-30' => 1, '2026-12-01' => 2, '2026-12-31' => 3, '2027-01-05' => -4];
        $this->assertSame([0, 5, 0], Statistics::sums($days, ['2026-10', '2026-12', '2027-01']));
        $this->assertSame([2, 0], Statistics::sums($days, ['2026-12-01', '2026-12-02']));
    }

    public function testLevelsKeepTheLastKnownNumber(): void
    {
        $days = ['2026-12-10' => 5, '2026-12-20' => 8, '2027-02-01' => 7];
        $this->assertSame([null, 8, 8, 7], Statistics::levels($days, ['2026-11', '2026-12', '2027-01', '2027-02']));
        $this->assertSame([8, 8], Statistics::levels($days, ['2026-12-24', '2026-12-25']));
    }

    public function testPercent(): void
    {
        $this->assertSame([33.3, 100.0, null], [Statistics::percent(1, 3), Statistics::percent(4, 3), Statistics::percent(0, 0)]);
    }
}
