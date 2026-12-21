<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use LEDSpicerTools\Tests\ShapeMachine;
use PHPUnit\Framework\TestCase;

final class ShapeDipTest extends TestCase {

	public function testShapeDipsOfAMachine(): void {
		$dips = ShapeDip::fromXml(ShapeMachine::element());
		$this->assertSame(['coin_slots', 'players', 'cabinet'], array_column($dips, 'kind'));
		$this->assertSame([4 => '1', 0 => '2'], $dips[0]->settings);
		$this->assertSame(0, $dips[0]->default);
		$this->assertSame(':IN1/128', $dips[2]->key());
	}
}
