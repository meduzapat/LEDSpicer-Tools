<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class CatverTest extends TestCase {

	use TempDirectory;

	public function testReadsVersionAndCategoryOnly(): void {
		file_put_contents("$this->temp/c.ini", ";; catver.ini 0.264 / 01-Apr-24 / MAME 0.264 ;;\r\n[Category]\r\na=Maze / Collect\r\n[VerAdded]\r\nb=0.36\r\n");
		$catver = new Catver("$this->temp/c.ini");
		$this->assertSame('0.264', $catver->version);
		$this->assertSame('Maze / Collect', $catver->category('a'));
		$this->assertNull($catver->category('b'));
	}

	public function testNoVersion(): void {
		file_put_contents("$this->temp/c.ini", "[Category]\n");
		$this->assertSame('', (new Catver("$this->temp/c.ini"))->version);
	}
}
