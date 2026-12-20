<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SeedingGuideTest extends TestCase {

	use TempDirectory;

	public function testNotesOfDriverParentAndSetInThatOrder(): void {
		file_put_contents("$this->temp/repo.txt", "# comment\n\nmk  must Coinage Source: Dipswitch\n=mkla4 hint  press  F2\nother note x\n");
		SeedingGuide::add("$this->temp/config/user.txt", 'midway/midyunit.cpp', 'find', " slow\tboot ");
		$guide = new SeedingGuide(["$this->temp/repo.txt", "$this->temp/config/user.txt", "$this->temp/missing.txt"]);
		$this->assertSame(
			[['find', 'slow boot'], ['must', 'Coinage Source: Dipswitch'], ['hint', 'press  F2']],
			$guide->notes(['midway/midyunit.cpp', 'mk', 'mkla4', '=mkla4'])
		);
		$this->assertSame([['must', 'Coinage Source: Dipswitch']], $guide->notes(['', '', 'mk', '=mk']), 'a set without its driver in the index');
	}

	public function testUnknownKindFails(): void {
		file_put_contents("$this->temp/repo.txt", "mk should do it\n");
		$this->expectException(\UnexpectedValueException::class);
		new SeedingGuide(["$this->temp/repo.txt"]);
	}

	public function testRepositoryGuideReads(): void {
		$this->assertNotSame([], (new SeedingGuide([dirname(__DIR__, 3) . '/mame-credits/config/seeding.txt']))->notes(['mk']));
	}
}
