<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class DatTest extends TestCase {

	use TempDirectory;

	private static function row(string $set, string $family, string $address, string $verified = 'yes'): array {
		return [...array_fill_keys(Results::COLUMNS, ''), 'set' => $set, 'status' => 'success', 'family' => $family,
			'cpu' => ':maincpu', 'space' => 'program', 'address' => $address, 'size' => '1', 'encoding' => 'bcd',
			'profile' => 'press', 'start_field' => 'START1', 'start_cost' => '1', 'coins_per_credit' => '1/1',
			'verified' => $verified];
	}

	public function testFamiliesSharedEntriesExtendAndVerifiedOnly(): void {
		$machines = ['bios' => new Machine('bios', '', '', '', '', 'good', 2, 2, true, false, false, true, [])];
		$rows     = [];
		foreach (['p1', 'p2', 'p3'] as $name) {
			$machines[$name] = new Machine($name, '', '', 'bios', '', 'good', 2, 2, false, false, false, true, []);
			$rows[$name]     = self::row($name, 'bios', 'd00034');
		}
		$machines['solo']  = new Machine('solo', '', '', '', '', 'good', 2, 2, false, false, false, true, []);
		$rows['solo']      = [...self::row('solo', '', '4e6e|4e6f'), 'cpu' => ':maincpu|:sub', 'space' => 'program|program',
			'size' => '1|1', 'encoding' => 'bcd|bin', 'profile' => 'extend', 'start_field' => 'START1|START2', 'start_cost' => '1|4'];
		$rows['four']      = [...self::row('four', '', '20ac81'), 'start_field' => 'START1||P3_BUTTON2|START4', 'start_cost' => '2||1|2',
			'requires' => ':DSW/80=Dipswitch'];
		$rows['unchecked'] = self::row('unchecked', '', '1234', 'no');
		Dat::write("$this->temp/credits.dat", $rows, $machines, 'test');
		$dat = file_get_contents("$this->temp/credits.dat");
		$this->assertStringContainsString("@bios:\ncredits=:maincpu,program,d00034,1,bcd\n\n", $dat);
		$this->assertStringContainsString("p1:\np2:\np3:\nfamily=bios\nprofile=press\nstart1=START1,1\n", $dat);
		$this->assertStringContainsString("solo:\nprofile=extend\nstart1=START1\nstart2=START2\n", $dat);
		$this->assertStringContainsString("four:\ncredits=:maincpu,program,20ac81,1,bcd\nprofile=press\nstart1=START1,2\nstart3=P3_BUTTON2,1\nstart4=START4,2\ncoinage=1/1\nrequires=:DSW/80=Dipswitch\n\n", $dat);
		$this->assertStringNotContainsString('unchecked', $dat);
	}

	public function testNumericSetNames(): void {
		$rows = [];
		foreach (['1942', '1943', 'abc'] as $name)
			$rows[$name] = self::row($name, '', $name === 'abc' ? '1' : '2');
		Dat::write("$this->temp/credits.dat", $rows, [], 'test');
		$dat = file_get_contents("$this->temp/credits.dat");
		$this->assertStringContainsString("1942:\n1943:\ncredits=:maincpu,program,2,", $dat);
		$this->assertLessThan(strpos($dat, 'abc:'), strpos($dat, '1942:'));
	}

	public function testGameByteOfPlayingSuccesses(): void {
		$rows    = ['crush' => self::row('crush', '', '10'), 'other' => self::row('other', '', '10')];
		$game    = [...array_fill_keys(Results::PLAYING, ''), 'status' => 'success', 'cpu' => ':maincpu', 'space' => 'program', 'address' => '441a', 'idle' => '3', 'playing' => '1'];
		Dat::write("$this->temp/credits.dat", $rows, [], 'test', [], ['crush' => [...$game, 'set' => 'crush'], 'other' => [...$game, 'set' => 'other', 'status' => 'found']]);
		$dat = file_get_contents("$this->temp/credits.dat");
		$this->assertStringContainsString("crush:
credits=:maincpu,program,10,1,bcd
profile=press
start1=START1,1
coinage=1/1
game=:maincpu,program,441a,idle=3,playing=1

", $dat);
		$this->assertStringContainsString("other:
credits=:maincpu,program,10,1,bcd
profile=press
start1=START1,1
coinage=1/1

", $dat);
	}

	public function testPlayersPastGameDataAreLeftOut(): void {
		$rows = [
			'four' => [...self::row('four', '', '20ac81'), 'start_field' => 'START1|START2|START3|START4', 'start_cost' => '1|1|1|1'],
			'each' => [...self::row('each', '', '10|11|12'), 'cpu' => ':maincpu|:maincpu|:maincpu', 'space' => 'program|program|program',
				'size' => '1|1|1', 'encoding' => 'bcd|bcd|bcd', 'start_field' => 'START1|START2|START3', 'start_cost' => '1|1|1'],
		];
		Dat::write("$this->temp/credits.dat", $rows, [], 'test', ['four' => 2, 'each' => 2]);
		$dat = file_get_contents("$this->temp/credits.dat");
		$this->assertStringContainsString("four:\ncredits=:maincpu,program,20ac81,1,bcd\nprofile=press\nstart1=START1,1\nstart2=START2,1\ncoinage", $dat);
		$this->assertStringContainsString("each:\ncredits1=:maincpu,program,10,1,bcd\ncredits2=:maincpu,program,11,1,bcd\nprofile=press\nstart1=START1,1\nstart2=START2,1\ncoinage", $dat);
	}
}
