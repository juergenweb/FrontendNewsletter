<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\Rules;
use FrontendNewsletter\Statistics;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;

class StatisticsTest extends TestCase
{
    private FrontendNewsletter $module;
    private Repository $repository;
    private Statistics $statistics;
    private int $list;
    private int $other;

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->statistics = $this->module->statistics();
        $this->list = $this->repository->addList('fnl-test');
        $this->other = $this->repository->addList('fnl-test 2');
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->repository->deleteList($this->list);
        $this->repository->deleteList($this->other);
    }

    private function register(string $name, int|array $lists, int $time): string
    {
        [, $hash] = Rules::createToken();
        $this->repository->register($lists, ['email' => "fnl-test-$name@example.com"], $hash, 0, $time);
        return $hash;
    }

    /** @return array metric => sum */
    private function totals(string $from = '2001-01-01', string $to = '2001-12-31'): array
    {
        return array_filter(array_map('array_sum', array_diff_key($this->statistics->read($from, $to, $this->list), [Statistics::ACTIVE => 1])));
    }

    public function testEveryStepIsCountedOnce(): void
    {
        $day = strtotime('2001-03-01 10:00');
        $this->register('a', $this->list, $day);
        $hash = $this->register('a', $this->list, $day + 60); // a new email, no new registration
        $this->assertSame(['registered' => 1], $this->totals());
        $this->repository->confirm($hash, $day + 86400);
        $this->assertFalse($this->repository->confirm($hash, $day + 86400));
        $numbers = $this->statistics->read('2001-03-01', '2001-03-02', $this->list);
        $this->assertSame([['2001-03-02' => 1], ['2001-03-01' => 1]], [$numbers['confirmed'], $numbers['completed']], 'the rate belongs to the day of the registration');

        $id = (int)$this->repository->findByEmail($this->list, 'fnl-test-a@example.com')['id'];
        $this->repository->unsubscribe($id, $day + 2 * 86400);
        $this->repository->unsubscribe($id, $day + 2 * 86400);
        $this->repository->import($this->list, ['email' => 'fnl-test-b@example.com'], $day);
        $this->register('a', [$this->list, $this->other], $day + 3 * 86400);
        $this->assertEquals(['registered' => 2, 'confirmed' => 1, 'completed' => 1, 'added' => 1, 'unsubscribed' => 1], $this->totals());
    }

    public function testEndedRegistrationIsNoUnsubscription(): void
    {
        $this->register('a', $this->list, strtotime('2001-03-01'));
        $this->repository->unsubscribe((int)$this->repository->findByEmail($this->list, 'fnl-test-a@example.com')['id'], strtotime('2001-03-02'));
        $this->assertSame(['registered' => 1], $this->totals());
    }

    public function testActiveSubscribersStayAfterTheDataIsDeleted(): void
    {
        $before = $this->repository->countRecipients(array_keys($this->repository->lists()));
        $this->repository->import($this->list, ['email' => 'fnl-test-a@example.com']);
        $this->repository->import($this->other, ['email' => 'fnl-test-a@example.com']);
        $this->statistics->saveActive('2001-05-01');
        $this->repository->delete((int)$this->repository->findByEmail($this->list, 'fnl-test-a@example.com')['id']);
        $this->statistics->saveActive('2001-05-03');
        $this->assertSame(['2001-05-01' => 1, '2001-05-03' => 0], $this->statistics->read('2001-05-02', '2001-05-31', $this->list)[Statistics::ACTIVE]);
        $this->assertSame($before + 1, $this->statistics->read('2001-05-01', '2001-05-01')[Statistics::ACTIVE]['2001-05-01'], 'people, not subscriptions');
    }

    public function testExistingDataIsUsedAtTheUpdate(): void
    {
        $day = strtotime('2001-03-01 10:00');
        $this->repository->confirm($this->register('a', $this->list, $day), $day + 86400);
        $this->register('b', $this->list, $day);
        $this->repository->import($this->list, ['email' => 'fnl-test-c@example.com'], $day);
        $this->repository->unsubscribe((int)$this->repository->findByEmail($this->list, 'fnl-test-c@example.com')['id'], $day + 5 * 86400);
        $counted = $this->totals();
        $GLOBALS['fnlTestWire']->database->exec('DELETE FROM `' . Statistics::TABLE . '`');
        $this->statistics->fillFromExistingData();
        $this->assertEquals($counted, $this->totals());
        $this->assertSame(['2001-03-01' => 1, '2001-03-02' => 2, '2001-03-06' => 1], $this->statistics->read('2001-01-01', '2001-12-31', $this->list)[Statistics::ACTIVE]);
        $this->statistics->fillFromExistingData();
        $this->assertEquals($counted, $this->totals(), 'only once');
    }

    public function testUnsubscribeLinkCountsForItsNewsletter(): void
    {
        $this->repository->import($this->list, ['email' => 'fnl-test-a@example.com']);
        $id = (int)$this->repository->findByEmail($this->list, 'fnl-test-a@example.com')['id'];
        $newsletters = $this->module->newsletters();
        $newsletter = $newsletters->save(['list_ids' => [$this->list], 'subject' => 'fnl-test', 'body' => 'x']);
        try {
            $newsletters->saveStart($newsletter, 1, '');
            $this->assertStringEndsWith('&fnl_newsletter=' . $newsletter . '#fnl-link', $this->module->getUnsubscribeUrl($id, [$this->list], $newsletter));
            $_GET[FrontendNewsletter::NEWSLETTER_PARAM] = (string)$newsletter;
            $unsubscribe = new \ReflectionMethod($this->module, 'unsubscribeAll');
            $this->assertTrue($unsubscribe->invoke($this->module, [$id]));
            $this->assertFalse($unsubscribe->invoke($this->module, [$id]));
            $this->assertSame(1, (int)$newsletters->find($newsletter)['unsubscribed']);
        } finally {
            $newsletters->delete($newsletter);
        }
    }
}
