<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class OverridesTest extends TestCase {

	use TempDirectory;

	private function overrides(string $content): Overrides {
		file_put_contents("$this->temp/o.txt", $content);
		return new Overrides(["$this->temp/o.txt"], '0.264');
	}

	private static function machine(string $name, string $cloneof = ''): Machine {
		return new Machine($name, 'x/drv.cpp', $cloneof, $cloneof, '', 'good', 2, 2, false, false, false, true, []);
	}

	private static function row(string $set, string $status, string $reason, string $address = ''): array {
		return [...array_fill_keys(Results::COLUMNS, ''), 'set' => $set, 'status' => $status, 'reason' => $reason, 'address' => $address];
	}

	public function testDiscoveredRowBecomesSuccess(): void {
		$row = $this->overrides("# note\n\ngame profile=coin\n")->apply(self::row('game', 'found', 'no_spend', '10'), self::machine('game'));
		$this->assertSame([...self::row('game', 'success', 'override', '10'), 'profile' => 'coin'], $row);
	}

	public function testErrorsCounterlessAndOtherSetsStay(): void {
		$overrides = $this->overrides("game profile=coin\n");
		$error     = self::row('game', 'error', 'missing_files');
		$deaf      = self::row('game', 'found', 'needs_setup');
		$other     = self::row('other', 'found', 'no_start', '10');
		$this->assertSame($error, $overrides->apply($error, self::machine('game')));
		$this->assertSame($deaf, $overrides->apply($deaf, self::machine('game')));
		$this->assertSame($other, $overrides->apply($other, self::machine('other')));
	}

	public function testClonesInheritTheirParentUnlessParentAlone(): void {
		$overrides = $this->overrides("game profile=coin\nclone2 profile=press\n=other profile=pool\n");
		$this->assertSame('coin', $overrides->apply(self::row('clone1', 'found', '', '10'), self::machine('clone1', 'game'))['profile']);
		$this->assertSame('press', $overrides->apply(self::row('clone2', 'found', '', '10'), self::machine('clone2', 'game'))['profile']);
		$this->assertSame('pool', $overrides->apply(self::row('other', 'found', '', '10'), self::machine('other'))['profile']);
		$this->assertSame('', $overrides->apply(self::row('clone3', 'found', '', '10'), self::machine('clone3', 'other'))['profile']);
	}

	public function testMalformedTokenFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->overrides("game profile\n");
	}
}
