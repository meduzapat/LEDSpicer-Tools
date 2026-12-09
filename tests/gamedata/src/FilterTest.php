<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase {

	use TempDirectory;

	public static function categories(): array {
		return [
			['Music / Player', true],
			['Music Game / Dance', false],
			['Tablet / Drawing', true],
			['Tabletop / Shanghai', false],
			['Misc. / Print Club * Mature *', true],
			['Misc. / Toy Robot', false],
		];
	}

	#[DataProvider('categories')]
	public function testCategoryCoversItsSubcategoriesOnly(string $category, bool $excluded): void {
		file_put_contents("$this->temp/catver.ini", "[Category]\ngame=$category\n");
		file_put_contents("$this->temp/ignore.txt", '');
		$filter  = new Filter(
			new Catver("$this->temp/catver.ini"),
			new Rules("$this->temp/ignore.txt", false, '0.264'),
			['Music', 'Tablet', 'Misc. / Print Club']
		);
		$machine = new Machine('game', 'x/game.cpp', '', false, false, false, true, true, 1, 1, ['joy'], [1 => '<C t="joy" w="8"/>'], [], []);
		$this->assertSame($excluded ? ['category', $category] : null, $filter->reason($machine, false));
		$this->assertNull($filter->reason($machine, true));
	}

	public function testCloneMissingFromCatverTakesItsParentsCategory(): void {
		file_put_contents("$this->temp/catver.ini", "[Category]\nparent=Slot Machine / Video Slot\n");
		file_put_contents("$this->temp/ignore.txt", '');
		$filter = new Filter(new Catver("$this->temp/catver.ini"), new Rules("$this->temp/ignore.txt", false, '0.264'), ['Slot Machine']);
		$clone  = new Machine('clone', 'x/game.cpp', 'parent', false, false, false, true, true, 1, 1, ['joy'], [1 => '<C t="joy" w="8"/>'], [], []);
		$orphan = new Machine('orphan', 'x/game.cpp', '', false, false, false, true, true, 1, 1, ['joy'], [1 => '<C t="joy" w="8"/>'], [], []);
		$this->assertSame(['category', 'Slot Machine / Video Slot'], $filter->reason($clone, false));
		$this->assertSame(['no_category', ''], $filter->reason($orphan, false));
	}
}
