<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class IndexTest extends TestCase {

	use TempDirectory;

	public function testOnePassBuildsEveryTableThenReadsThem(): void {
		$mame     = new Mame(__DIR__ . '/../../mocks/mame');
		$machines = Index::load($mame, $this->temp);
		$this->assertCount(18, $machines);
		$this->assertSame('bios2', $machines['ok']->bios);
		$this->assertSame(['coinage.tsv', 'index.tsv', 'listxml.xml.gz', 'prices.tsv', 'shapes.tsv', 'titles.tsv'], array_values(array_diff(scandir($this->temp), ['.', '..'])));
		$this->assertSame('Runs and reports', Index::titles($mame, $this->temp)['ok']['title']);
		$this->assertStringStartsWith('<?xml', file_get_contents(Index::dump($mame, $this->temp), length: 5));
		$this->assertEquals($machines, Index::load($mame, $this->temp));
	}

	public function testATableOfOtherColumnsRebuildsThemAll(): void {
		$mame = new Mame(__DIR__ . '/../../mocks/mame');
		Index::load($mame, $this->temp);
		file_put_contents("$this->temp/titles.tsv", "set\ttitle\nok\told\n");
		file_put_contents("$this->temp/index.tsv", "stale\n");
		$this->assertSame('Runs and reports', Index::titles($mame, $this->temp)['ok']['title']);
		$this->assertCount(18, Index::load($mame, $this->temp));
	}

	public function testFreshOnlyOnceBuiltAndProgressStartsWithTheDump(): void {
		$mame  = new Mame(__DIR__ . '/../../mocks/mame');
		$calls = [];
		$this->assertFalse(Index::fresh($mame, $this->temp));
		Index::refresh($mame, $this->temp, function (int $read, int $total) use (&$calls): void { $calls[] = [$read, $total]; });
		$this->assertSame([[0, 0]], $calls);
		$this->assertTrue(Index::fresh($mame, $this->temp));
	}
}
