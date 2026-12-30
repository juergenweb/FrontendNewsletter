<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\SnippetRepository;
use PHPUnit\Framework\TestCase;

/** Texts that can be inserted in every newsletter */
class SnippetTest extends TestCase
{
    private SnippetRepository $snippets;
    /** @var int[] */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->snippets = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter')->snippets();
    }

    protected function tearDown(): void
    {
        array_map([$this->snippets, 'delete'], $this->ids);
    }

    public function testCreateChangeAndDelete(): void
    {
        $id = $this->ids[] = $this->snippets->save(['title' => '  fnl-test Grüße ', 'body' => '<p>Hallo {firstname}</p>',
            'translations' => [7 => '<p>Hello</p>', 8 => '<p>&nbsp;</p>', 9 => '']]);
        $snippet = $this->snippets->all()[$id];
        $this->assertSame('fnl-test Grüße', $snippet['title']);
        $this->assertSame('<p>Hallo {firstname}</p>', $snippet['body']);
        $this->assertSame([7 => '<p>Hello</p>'], $snippet['translations'], 'empty translations are not stored');

        $this->assertSame($id, $this->snippets->save(['title' => 'fnl-test 2', 'body' => '<p>Neu</p>'], $id));
        $snippet = $this->snippets->all()[$id];
        $this->assertSame(['fnl-test 2', '<p>Neu</p>', []], [$snippet['title'], $snippet['body'], $snippet['translations']]);

        $this->assertTrue($this->snippets->delete($id));
        $this->assertFalse($this->snippets->delete($id));
        $this->assertArrayNotHasKey($id, $this->snippets->all());
    }

    public function testSortedByTitleAndLongTitlesAreCut(): void
    {
        $this->ids[] = $this->snippets->save(['title' => 'fnl-test b', 'body' => 'b']);
        $this->ids[] = $this->snippets->save(['title' => 'fnl-test a' . str_repeat('ä', 300), 'body' => 'a']);
        $own = array_values(array_filter($this->snippets->all(), fn(array $row): bool => in_array((int)$row['id'], $this->ids, true)));
        $this->assertSame(['a', 'b'], array_column($own, 'body'));
        $this->assertSame(SnippetRepository::MAX_TITLE, mb_strlen($own[0]['title']));
    }
}
