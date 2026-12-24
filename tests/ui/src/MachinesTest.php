<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Coinage;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\GameData\Nplayers;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\MameCredits\Seeds;
use LEDSpicerTools\Tests\ShapeMachine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MachinesTest extends TestCase {

	use TempDirectory;

	private function seeds(): Seeds {
		return new Seeds("$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
	}

	private function machines(int $players = 0, int $slots = 0, string $coinage = '', array $requires = []): Machines {
		file_put_contents("$this->temp/shapes.txt", "cabinet\tUpright\tlayout=upright\ncabinet\tCocktail\tlayout=cocktail\n");
		file_put_contents("$this->temp/overrides.txt", "turns pm=shared\n");
		file_put_contents("$this->temp/nplayers.ini", "game=4P sim\nturns=2P alt\n");
		$dips    = ShapeDip::fromXml(ShapeMachine::element());
		$xml     = new \DOMDocument();
		$xml->loadXML('<machine name="game"><dipswitch name="Coin A" tag="DSW3" mask="3"><dipvalue name="2 Coins/1 Credit" value="0"/>'
			. '<dipvalue name="1 Coin/1 Credit" value="1" default="yes"/><dipvalue name="Free Play" value="3"/></dipswitch></machine>');
		$prices  = ShapeDip::fromXml($xml->documentElement, Coinage::KINDS);
		$machine = fn(string $name, string $cloneof, int $players): Machine
			=> Machine::fromRow([$name, 'x/game.cpp', $cloneof, $cloneof, '', 'good', (string) $players, '2', '0', '0', '0', '1', '', '']);
		return new Machines(
			"$this->temp/config/machines.txt",
			"$this->temp/cfg",
			"$this->temp/nvram",
			'0.264',
			new ShapeMap("$this->temp/shapes.txt"),
			[
				'game'  => ['cloneof' => '', 'sourcefile' => 'x/game.cpp', 'dips' => $dips],
				'clone' => ['cloneof' => 'game', 'sourcefile' => 'x/game.cpp', 'dips' => $dips],
			],
			['game' => ['cloneof' => '', 'sourcefile' => 'x/game.cpp', 'dips' => $prices]],
			$requires,
			['game' => $machine('game', '', 4), 'clone' => $machine('clone', 'game', 4), 'turns' => $machine('turns', '', 2), 'solo' => $machine('solo', '', 1)],
			new Rules(["$this->temp/overrides.txt"], true, '0.264'),
			new Nplayers("$this->temp/nplayers.ini"),
			"$this->temp/session",
			$players,
			$slots,
			$coinage
		);
	}

	public function testSetsWithShapeDipsOrPlayersToChoose(): void {
		$this->assertSame(['clone', 'game', 'solo', 'turns'], array_keys($this->machines()->sets), 'solo has two coin slots');
	}

	public function testFactoryTakesListXmlDipsOverridesAndPlayMode(): void {
		$machines = $this->machines();
		$this->assertSame(['ps' => '2', 'cs' => '2', 'layout' => 'upright', 'pm' => 'sim'], $machines->factory('game'));
		$this->assertSame(['ps' => '2', 'cs' => '2', 'pm' => 'shared'], $machines->factory('turns'));
		$this->assertFalse($machines->playersDip('turns'));
	}

	public function testSavedDeviationsReachClonesUnlessForTheSetOnly(): void {
		$this->machines()->save('game', [':IN1/128' => 0, ':DSW2/1' => 0], [], false);
		$this->assertSame("game ps=4 layout=cocktail\n", file_get_contents("$this->temp/config/machines.txt"));
		$this->machines()->save('clone', [':IN1/128' => 128, ':DSW2/1' => 0], [], true);
		$machines = $this->machines();
		$this->assertSame(['ps' => '4', 'cs' => '2', 'layout' => 'cocktail', 'pm' => 'sim'], $machines->current('game'));
		$this->assertSame(['ps' => '4', 'cs' => '2', 'layout' => 'upright', 'pm' => 'sim'], $machines->current('clone'));
		$this->assertSame([':DSW1/4' => 0, ':DSW2/1' => 0, ':IN1/128' => 0], $machines->settings('game'));
		$this->assertSame(['game', 'game', true], [$machines->family('game'), $machines->family('clone'), $machines->own('clone')]);
		$machines->reset('clone');
		$this->assertFalse($this->machines()->own('clone'), 'it inherits the family\'s again');
		$this->assertSame("game ps=4 layout=cocktail\n", file_get_contents("$this->temp/config/machines.txt"));
	}

	public function testChoicesAreTheShapesTheDipsReach(): void {
		$machines = $this->machines();
		$choices  = $machines->choices('game');
		$this->assertCount(8, $choices);
		$this->assertSame(['layout' => 'upright', 'ps' => '2', 'cs' => '2'], $choices[0]['shape'], 'factory first');
		$this->assertSame(['layout' => ['cocktail', 'upright'], 'ps' => ['2', '4'], 'cs' => ['1', '2']], $machines->fields('game'));
		$this->assertSame([], $machines->fields('turns'));
		$this->assertSame([':DSW1/4' => 4, ':DSW2/1' => 0, ':IN1/128' => 128], $machines->settings('game', ['layout' => 'upright', 'ps' => '4', 'cs' => '1', 'pm' => 'sim']));
		$this->expectExceptionMessage('No DIP settings of game give');
		$machines->settings('game', ['layout' => 'upright', 'ps' => '3', 'cs' => '1']);
	}

	public function testCabinetCapsPickTheWidestShapeWithin(): void {
		$this->assertSame(['ps' => '2', 'cs' => '1', 'layout' => 'upright', 'pm' => 'sim'], $this->machines(2, 1)->current('game'));
		$this->assertSame(['ps' => '2', 'cs' => '1', 'pm' => 'shared'], $this->machines(2, 1)->current('turns'), 'no DIP: capped as it is');
		$this->assertSame(['ps' => '4', 'cs' => '2', 'layout' => 'upright', 'pm' => 'sim'], $this->machines(4)->current('game'));
		$this->assertCount(2, $this->machines(2, 1)->choices('game'), 'upright or cocktail');
		$this->assertSame([':DSW1/4' => 4, ':DSW2/1' => 1, ':IN1/128' => 128], $this->machines(2, 1)->settings('game'), 'the slots DIP within the cap');
		$this->assertSame([':DSW1/4' => 0, ':DSW2/1' => 0, ':IN1/128' => 128], $this->machines(2, 1)->settings('game', ['ps' => '4', 'cs' => '2', 'layout' => 'upright']), 'a line past the caps');
	}

	public function testPriceFromTheCabinetOrTheLine(): void {
		$this->assertSame(['free', [':DSW3/3' => 3]], $this->machines(0, 0, 'free')->pricing('game'));
		$this->assertSame(['', [':DSW3/3' => 1]], $this->machines(0, 0, '5/1')->pricing('game'), 'a price no switch has: factory');
		$this->assertSame(['', []], $this->machines(0, 0, 'free')->pricing('turns'));
		$this->machines()->save('game', $this->machines()->settings('game'), ['price' => '2/1'], false);
		$this->assertSame("game price=2/1\n", file_get_contents("$this->temp/config/machines.txt"));
		$machines = $this->machines(0, 0, 'free');
		$this->assertSame(['2/1', [':DSW3/3' => 0]], $machines->pricing('game'));
		$this->assertSame([':DSW3/3' => 0], $machines->cfgValues('game'));
		$this->assertSame([], $machines->mismatches());
		unlink("$this->temp/config/machines.txt");
		$machines = $this->machines(0, 0, 'free');
		$this->assertSame(['game'], $machines->mismatches(), 'the cabinet went free play');
		$machines->apply('game');
		$this->assertSame([':DSW3/3' => 3], $machines->cfgValues('game'));
	}

	public function testChosenValuesWithoutADip(): void {
		$this->machines()->save('turns', [], ['ps' => '1', 'pm' => 'alt'], false);
		$this->assertSame("turns ps=1 pm=alt\n", file_get_contents("$this->temp/config/machines.txt"));
		$this->assertFileDoesNotExist("$this->temp/cfg/turns.cfg");
	}

	public function testSaveSetsTheDipsInMamesCfg(): void {
		$this->machines()->save('game', [':IN1/128' => 0, ':DSW2/1' => 1, ':DSW1/4' => 0], [], false);
		$cfg = file_get_contents("$this->temp/cfg/game.cfg");
		$this->assertStringContainsString('<port tag=":IN1" type="CONFIG" mask="128" defvalue="128" value="0"/>', $cfg);
		$this->assertStringNotContainsString(':DSW2', $cfg, 'a setting at its default has no port');
		$machines = $this->machines();
		$this->assertSame([':IN1/128' => 0], $machines->cfgValues('game'));
		$this->assertSame(['clone'], $machines->mismatches(), 'the clone takes the line, its MAME runs the factory settings');
	}

	public function testBackToFactoryRemovesTheLine(): void {
		$this->machines()->save('game', [':IN1/128' => 0], [], false);
		$this->machines()->save('game', [':IN1/128' => 128], [], false);
		$this->assertSame('', file_get_contents("$this->temp/config/machines.txt"));
	}

	public function testMameCfgIsComparedWithTheProfile(): void {
		mkdir("$this->temp/cfg");
		file_put_contents("$this->temp/cfg/game.cfg", "\u{FEFF}<?xml version=\"1.0\"?>\n<mameconfig version=\"10\"><system name=\"game\"><input>"
			. '<port tag=":IN1" type="CONFIG" mask="128" defvalue="128" value="0" /><port tag=":P1" type="P1_BUTTON1" mask="1"/></input></system></mameconfig>');
		$machines = $this->machines();
		$this->assertSame(['ps' => '2', 'cs' => '2', 'layout' => 'cocktail', 'pm' => 'sim'], $machines->inCfg('game'));
		$this->assertSame(['game'], $machines->mismatches());
		$machines->save('game', $machines->cfgValues('game'), $machines->chosen('game'), false);
		$this->assertStringContainsString('type="P1_BUTTON1"', file_get_contents("$this->temp/cfg/game.cfg"), 'the rest of the cfg stays');
		$this->assertSame(['clone'], $this->machines()->mismatches());
	}

	public function testRequiredDipsWinAndCountAsDiffering(): void {
		$source   = new ShapeDip('requires', 'Coinage Source', 'DIPSWITCH', 'DSW', 128, 128, [128 => 'CMOS', 0 => 'Dipswitch']);
		$requires = ['solo' => ['dips' => [$source], 'settings' => [':DSW/128' => 0]]];
		$machines = $this->machines(requires: $requires);
		$this->assertContains('solo', $machines->mismatches(), 'a missing port is the CMOS default');
		$machines->apply('solo');
		$this->assertStringContainsString('<port tag=":DSW" type="DIPSWITCH" mask="128" defvalue="128" value="0"/>', file_get_contents("$this->temp/cfg/solo.cfg"));
		$this->assertNotContains('solo', $this->machines(requires: $requires)->mismatches());
	}

	public function testStartFromDiscoveryCopiesTheSeedThenTheDips(): void {
		mkdir("$this->temp/seeds/nvram/game", 0777, true);
		file_put_contents("$this->temp/seeds/nvram/game/eeprom", 'seed');
		$this->machines()->save('game', [':IN1/128' => 0], [], false);
		$machines = $this->machines();
		$this->assertTrue($machines->deployed('game'));
		$this->assertFalse($machines->deployed('clone'));
		$this->expectExceptionMessage('tick Replace');
		try {
			$machines->fromDiscovery('game', $this->seeds(), false);
		}
		finally {
			$machines->fromDiscovery('game', $this->seeds(), true);
			$this->assertSame('seed', file_get_contents("$this->temp/nvram/game/eeprom"));
			$this->assertSame([':IN1/128' => 0], $machines->cfgValues('game'));
		}
	}

	public function testStartFromDiscoveryEverySeededSetMameLacks(): void {
		mkdir("$this->temp/seeds/nvram/game", 0777, true);
		mkdir("$this->temp/seeds/cfg", 0777, true);
		file_put_contents("$this->temp/seeds/cfg/turns.cfg", '<mameconfig/>');
		mkdir("$this->temp/nvram/game", 0777, true);
		$this->assertSame(['turns'], Machines::undeployed($this->seeds(), "$this->temp/nvram", "$this->temp/cfg"));
		$this->machines()->fromDiscoveryAll($this->seeds());
		$this->assertFileExists("$this->temp/cfg/turns.cfg", 'a set without shape or pricing DIPs');
		$this->assertSame([], Machines::undeployed($this->seeds(), "$this->temp/nvram", "$this->temp/cfg"));
	}

	public function testCleanMovesMamesFilesToOldAndRestoreCopiesThemBack(): void {
		mkdir("$this->temp/nvram/game", 0777, true);
		file_put_contents("$this->temp/nvram/game/eeprom", 'mine');
		mkdir("$this->temp/cfg");
		file_put_contents("$this->temp/cfg/default.cfg", 'keys');
		file_put_contents("$this->temp/cfg/clone.cfg", '<mameconfig/>');
		$machines = $this->machines();
		$machines->clean();
		$this->assertSame(['default.cfg'], array_values(array_diff(scandir("$this->temp/cfg"), ['.', '..'])), "MAME's global settings stay");
		$this->assertFalse($machines->deployed('game'));
		$this->assertSame(['game', 'clone'], $machines->old());
		$machines->restore('game');
		$this->assertSame('mine', file_get_contents("$this->temp/nvram/game/eeprom"));
		$this->assertFileExists("$this->temp/nvram_old/game/eeprom", '_old stays');
	}

	public function testSettingsTheMapLacks(): void {
		$this->assertSame([], $this->machines()->unmapped('game'));
	}
}
