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

	public function testPriceOfALabel(): void {
		foreach ([
			'1 Coin/1 Credit'                     => [[1, 1]],
			'2 Coins/1 Credit, 5/3, 6/4'          => [[2, 1]],
			'1 coin 10 credits'                   => [[1, 10]],
			'1C/2C 5C/11C'                        => [[1, 2]],
			'A 1 Coin/1 Credit B 1 Coin/2 Credits' => [[1, 1], [1, 2]],
			'A 1/3  B 2/1  C 1/3'                 => [[1, 3], [2, 1], [1, 3]],
			'Free Play (if Coin A too) or 1/1'    => Coinage::FREE,
			'2 Coins/4 Innings'                   => null,
			'1P 3C / 2P 3C / Continue 3C'         => null,
			'Same as Slot 1'                      => null,
		] as $label => $price)
			$this->assertSame($price, Coinage::price($label), $label);
	}

	private static function dips(): array {
		return ShapeDip::fromXml(self::machine(
			'<dipswitch name="Coin A" tag="DSW" mask="3"><dipvalue name="2 Coins/1 Credit" value="0"/><dipvalue name="1 Coin/1 Credit" value="1" default="yes"/><dipvalue name="1 Coin/1 Credit" value="2"/><dipvalue name="Free Play" value="3"/></dipswitch>'
			. '<dipswitch name="Coinage" tag="DSW" mask="12"><dipvalue name="A 1C/2C B 1C/2C" value="0" default="yes"/><dipvalue name="A 1C/1C B 2C/1C" value="4"/><dipvalue name="A 1C/1C B 1C/1C" value="8"/></dipswitch>'
			. '<dipswitch name="Free Play" tag="DSW" mask="16"><dipvalue name="Off" value="16" default="yes"/><dipvalue name="On" value="0"/></dipswitch>'
			. self::switch('Lives', '3')
		), Coinage::KINDS);
	}

	public function testSettingsPricingTheSlots(): void {
		$this->assertSame(['settings' => [':DSW/3' => 1, ':DSW/12' => 8, ':DSW/16' => 16], 'slots' => [1, 2]], Coinage::settings(self::dips(), 1, 1), 'the default when it already does');
		$this->assertSame(['settings' => [':DSW/3' => 0, ':DSW/12' => 4, ':DSW/16' => 16], 'slots' => [1, 2]], Coinage::settings(self::dips(), 2, 1));
		$this->assertSame(['settings' => [':DSW/3' => 1, ':DSW/12' => 0, ':DSW/16' => 16], 'slots' => []], Coinage::settings(self::dips(), 5, 1));
	}

	public function testFreePlayAndOfferedPrices(): void {
		$this->assertSame([':DSW/16' => 0], Coinage::free(self::dips()), 'the free play switch first');
		$this->assertSame([':DSW/3' => 3], Coinage::free(array_slice(self::dips(), 0, 2)));
		$this->assertSame([[1, 2], [1, 1], [2, 1]], Coinage::offered(self::dips()));
	}
}
