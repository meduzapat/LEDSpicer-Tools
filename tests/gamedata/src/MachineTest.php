<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use PHPUnit\Framework\TestCase;

final class MachineTest extends TestCase {

	private static function machine(string $input): Machine {
		$document = new \DOMDocument();
		$document->loadXML("<machine name=\"m\" sourcefile=\"x/m.cpp\">$input</machine>");
		return Machine::fromXml($document->documentElement);
	}

	public function testPlayerDefaultsToOneAndButtonsAreTheHighest(): void {
		$machine = self::machine('<input players="2"><control type="pedal" buttons="1"/><control type="paddle" buttons="3"/></input>');
		$this->assertSame([1 => '<C t="pedal"/><C t="paddle"/>'], $machine->layouts);
		$this->assertSame([1 => 3], $machine->buttons);
		$this->assertSame(['buttons_differ P1:1,3'], $machine->notes);
	}

	public function testFewerPlayersLoseTheirControls(): void {
		$machine = self::machine('<input players="2" coins="2"><control type="joy" player="1" buttons="1" ways="8"/><control type="joy" player="2" buttons="1" ways="8"/></input>')
			->withOverrides(['ps' => '1']);
		$this->assertSame([[1 => '<C t="joy" w="8"/>'], [1 => 1]], [$machine->layouts, $machine->buttons]);
	}

	public function testNoInput(): void {
		$machine = self::machine('');
		$this->assertSame([0, 0, [], []], [$machine->players, $machine->coins, $machine->layouts, $machine->types]);
	}

	public function testOverrideControlsAndButtons(): void {
		$machine = self::machine('<input players="2" coins="1"><control type="joy" ways="4"/></input>')
			->withOverrides(['c' => 'dial+joy:8,,doublejoy:4:8', 'b' => '2', 'cs' => '2']);
		$this->assertSame(
			[1 => '<C t="joy" w="8"/><C t="dial"/>', 3 => '<C t="joy" w="4"/><C t="joy" w="8"/>'],
			$machine->layouts
		);
		$this->assertSame([1 => 2, 3 => 2], $machine->buttons);
		$this->assertSame([2, 2], [$machine->players, $machine->coins]);
		$this->assertSame([1 => 6, 3 => 0], $machine->withOverrides(['b' => '6,0,0'])->buttons);
	}

	public function testKeyboardIsIgnored(): void {
		$machine = self::machine('<input players="1"><control type="keyboard" buttons="8"/><control type="lightgun" buttons="1"/></input>');
		$this->assertSame([[1 => '<C t="lightgun"/>'], [1 => 1]], [$machine->layouts, $machine->buttons]);
		$this->assertSame([], self::machine('<input players="1"><control type="keyboard"/></input>')->layouts);
	}
}
