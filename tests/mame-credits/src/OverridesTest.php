<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class OverridesTest extends TestCase {

	use TempDirectory;

	private function overrides(string $content): Overrides {
		file_put_contents("$this->temp/o.txt", $content);
		return new Overrides("$this->temp/o.txt", '0.264');
	}

	private static function machine(string $name, string $cloneof = ''): Machine {
		return new Machine($name, 'x/drv.cpp', $cloneof, $cloneof, '', 'good', 2, 2, false, false, false, true, [], '1985');
	}

	private static function row(string $set, string $status, string $reason, string $address = ''): array {
		return [...array_fill_keys(Results::COLUMNS, ''), 'set' => $set, 'status' => $status, 'reason' => $reason, 'address' => $address];
	}

	public function testDiscoveredRowBecomesSuccess(): void {
		$row = $this->overrides("# note\n\ngame start_mode=coin\n")->apply(self::row('game', 'found', 'no_spend', '10'), self::machine('game'));
		$this->assertSame([...self::row('game', 'success', 'override', '10'), 'start_mode' => 'coin'], $row);
	}

	public function testErrorsCounterlessAndOtherSetsStay(): void {
		$overrides = $this->overrides("game start_mode=coin\n");
		$error     = self::row('game', 'error', 'missing_files');
		$deaf      = self::row('game', 'found', 'needs_setup');
		$other     = self::row('other', 'found', 'no_start', '10');
		$this->assertSame($error, $overrides->apply($error, self::machine('game')));
		$this->assertSame($deaf, $overrides->apply($deaf, self::machine('game')));
		$this->assertSame($other, $overrides->apply($other, self::machine('other')));
	}

	public function testClonesInheritTheirParent(): void {
		$overrides = $this->overrides("game start_mode=coin\nclone2 start_mode=input\n");
		$this->assertSame('coin', $overrides->apply(self::row('clone1', 'found', '', '10'), self::machine('clone1', 'game'))['start_mode']);
		$this->assertSame('input', $overrides->apply(self::row('clone2', 'found', '', '10'), self::machine('clone2', 'game'))['start_mode']);
	}

	public function testMalformedTokenFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->overrides("game start_mode\n");
	}
}
