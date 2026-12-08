<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckTest extends TestCase {

	/// The spec's sample file.
	private const VALID = [
		'<GD v="2" mame="0.264"/>',
		'<L id="1"><C t="joy" w="4"/></L>',
		'<L id="2"><C t="joy" w="8"/></L>',
		'<L id="3"><C t="dial"/></L>',
		'<L id="4"><C t="only_buttons"/></L>',
		'<M n="puckman" ps="2" cs="2" c="1,1"/>',
		'<K n="pacman"/>',
		'<K n="puckmanb" cs="1"/>',
		'<M n="sfx" ps="3" cs="1" c="2,,3" b="6,0,2"/>',
		'<K n="sfxc" b="4"/>',
		'<M n="pacland" ps="2" cs="2" c="4,4" b="3"/>',
	];

	public function testSpecSampleIsValid(): void {
		$this->assertSame([], Check::errors(self::VALID));
	}

	public static function invalid(): array {
		return [
			[0, '<GD v="1"/>', 'line 1: not a v2 header'],
			[11, '<L id="9"><C t="joy" w="8"/></L>', 'line 12: L after the first M'],
			[2, '<L id="1"><C t="joy" w="8"/></L>', 'line 3: duplicated L id 1'],
			[3, '<L id="3"><C t="dial" w="8"/></L>', 'line 4: w on a dial'],
			[3, '<L id="3"><C t="dial"/><C t="joy" w="8"/></L>', 'line 4: a C with w after one without'],
			[3, '<L id="3"><C t="stick"/></L>', 'line 4: a C needs a known t and may only have w'],
			[3, '<L id="3"><C t="dial" b="2"/></L>', 'line 4: a C needs a known t and may only have w'],
			[6, '<K n="puckman"/>', 'line 7: duplicated name puckman'],
			[5, '<M ps="2" n="puckman" c="1,1"/>', 'line 6: not an L, M or K line starting with its id or name'],
			[5, ' <M n="puckman" ps="2" c="1,1"/>', 'line 6: not an L, M or K line starting with its id or name'],
			[5, '<M n="puckman" cs="2" c="1,1"/>', 'line 6: ps missing or below 1'],
			[5, '<M n="puckman" ps="1" c="1,1"/>', 'line 6: c has more slots than ps'],
			[5, '<M n="puckman" ps="2" c="1,9"/>', 'line 6: unknown L id 9'],
			[9, '<K n="sfxc" c="2"/>', 'line 10: b is neither one value nor as long as c'],
		];
	}

	#[DataProvider('invalid')]
	public function testInvalidLine(int $index, string $line, string $error): void {
		$lines         = self::VALID;
		$lines[$index] = $line;
		$this->assertContains($error, Check::errors($lines));
	}

	public function testKBeforeAnyM(): void {
		$this->assertSame(['line 2: K before any M'], Check::errors(['<GD v="2"/>', '<K n="x"/>']));
	}
}
