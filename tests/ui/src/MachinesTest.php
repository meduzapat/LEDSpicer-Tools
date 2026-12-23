<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\GameData\Nplayers;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\Tests\ShapeMachine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MachinesTest extends TestCase {

	use TempDirectory;

	private function machines(): Machines {
		file_put_contents("$this->temp/shapes.txt", "cabinet\tUpright\tlayout=upright\ncabinet\tCocktail\tlayout=cocktail\n");
		file_put_contents("$this->temp/overrides.txt", "turns pm=shared\n");
		file_put_contents("$this->temp/nplayers.ini", "game=4P sim\nturns=2P alt\n");
		$dips    = ShapeDip::fromXml(ShapeMachine::element());
		$machine = fn(string $name, string $cloneof, int $players): Machine
			=> Machine::fromRow([$name, 'x/game.cpp', $cloneof, $cloneof, '', 'good', (string) $players, '2', '0', '0', '0', '1', '']);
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
			['game' => $machine('game', '', 4), 'clone' => $machine('clone', 'game', 4), 'turns' => $machine('turns', '', 2), 'solo' => $machine('solo', '', 1)],
			new Rules(["$this->temp/overrides.txt"], true, '0.264'),
			new Nplayers("$this->temp/nplayers.ini"),
			"$this->temp/session"
		);
	}

	public function testSetsWithShapeDipsOrPlayersToChoose(): void {
		$this->assertSame(['clone', 'game', 'turns'], array_keys($this->machines()->sets));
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
		$machines->reset('clone');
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

	public function testStartFromDiscoveryCopiesTheSeedThenTheDips(): void {
		mkdir("$this->temp/seeds/nvram/game", 0777, true);
		file_put_contents("$this->temp/seeds/nvram/game/eeprom", 'seed');
		$this->machines()->save('game', [':IN1/128' => 0], [], false);
		$machines = $this->machines();
		$this->assertTrue($machines->deployed('game'));
		$this->assertFalse($machines->deployed('clone'));
		$this->expectExceptionMessage('tick Replace');
		try {
			$machines->fromDiscovery('game', "$this->temp/seeds", false);
		}
		finally {
			$machines->fromDiscovery('game', "$this->temp/seeds", true);
			$this->assertSame('seed', file_get_contents("$this->temp/nvram/game/eeprom"));
			$this->assertSame([':IN1/128' => 0], $machines->cfgValues('game'));
		}
	}

	public function testSettingsTheMapLacks(): void {
		$this->assertSame([], $this->machines()->unmapped('game'));
	}
}
