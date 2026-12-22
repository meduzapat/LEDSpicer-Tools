<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use PHPUnit\Framework\TestCase;

final class CoinageTest extends TestCase {

	private static function machine(string $switches): \DOMElement {
		$document = new \DOMDocument();
		$document->loadXML("<machine name=\"x\">$switches</machine>");
		return $document->documentElement;
	}

	private static function switch(string $name, string ...$settings): string {
		return "<dipswitch name=\"$name\" tag=\"DSW\" mask=\"7\">"
			. implode('', array_map(fn(string $setting): string => "<dipvalue name=\"$setting\" value=\"0\"/>", $settings))
			. '</dipswitch>';
	}

	public function testAutomaticWhenEveryCoinageSwitchHasOneCoinOneCredit(): void {
		$this->assertSame(Coinage::AUTOMATIC, Coinage::fromXml(self::machine(
			self::switch('Coin A', '2 Coins/1 Credit', '1 Coin/1 Credit') . self::switch('Coin B', '1 Coin/1 Credit') . self::switch('Lives', '3')
		)));
	}

	public function testOneSwitchWithoutItIsEnoughToNeedTheMenu(): void {
		$this->assertSame(Coinage::NO_1C1C, Coinage::fromXml(self::machine(
			self::switch('Coinage', '1 Coin/1 Credit') . self::switch('Coin 2', '1 Coin/2 Credits')
		)));
	}

	public function testNoCoinageSwitch(): void {
		$this->assertSame(Coinage::NONE, Coinage::fromXml(self::machine(self::switch('Coin Slots', '1', '2'))));
	}
}
