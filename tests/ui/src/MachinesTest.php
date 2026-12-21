<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\Tests\ShapeMachine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MachinesTest extends TestCase {

	use TempDirectory;

	private function machines(): Machines {
		file_put_contents("$this->temp/shapes.txt", "cabinet\tUpright\tlayout=upright\ncabinet\tCocktail\tlayout=cocktail\n");
		$dips = ShapeDip::fromXml(ShapeMachine::element());
		return new Machines(
			"$this->temp/config/machines.txt",
			"$this->temp/cfg",
			'0.264',
			new ShapeMap("$this->temp/shapes.txt"),
			[
				'game'  => ['cloneof' => '', 'sourcefile' => 'x/game.cpp', 'dips' => $dips],
				'clone' => ['cloneof' => 'game', 'sourcefile' => 'x/game.cpp', 'dips' => $dips],
			],
			"$this->temp/session"
		);
	}

	public function testSavedDeviationsReachClonesUnlessForTheSetOnly(): void {
		$this->machines()->save('game', [':IN1/128' => 0, ':DSW2/1' => 0], false);
		$this->assertSame("game ps=4 layout=cocktail\n", file_get_contents("$this->temp/config/machines.txt"));
		$this->machines()->save('clone', [':IN1/128' => 128, ':DSW2/1' => 0], true);
		$machines = $this->machines();
		$this->assertSame(['cs' => '2', 'ps' => '4', 'layout' => 'cocktail'], $machines->current('game'));
		$this->assertSame(['cs' => '2', 'ps' => '4', 'layout' => 'upright'], $machines->current('clone'));
		$this->assertSame([':DSW1/4' => 0, ':DSW2/1' => 0, ':IN1/128' => 0], $machines->settings('game'));
		$machines->reset('clone');
		$this->assertSame("game ps=4 layout=cocktail\n", file_get_contents("$this->temp/config/machines.txt"));
	}

	public function testBackToFactoryRemovesTheLine(): void {
		$this->machines()->save('game', [':IN1/128' => 0], false);
		$this->machines()->save('game', [':IN1/128' => 128], false);
		$this->assertSame('', file_get_contents("$this->temp/config/machines.txt"));
	}

	public function testMameCfgIsComparedWithTheProfile(): void {
		mkdir("$this->temp/cfg");
		file_put_contents("$this->temp/cfg/game.cfg", "\u{FEFF}<?xml version=\"1.0\"?>\n<mameconfig version=\"10\"><system name=\"game\"><input>"
			. '<port tag=":IN1" type="CONFIG" mask="128" defvalue="128" value="0" /></input></system></mameconfig>');
		$machines = $this->machines();
		$this->assertSame(['cs' => '2', 'ps' => '2', 'layout' => 'cocktail'], $machines->inCfg('game'));
		$this->assertSame(['game'], $machines->mismatches());
		$machines->save('game', $machines->cfgValues('game'), false);
		$this->assertSame(['clone'], $this->machines()->mismatches(), 'the clone takes the line, its MAME runs the factory settings');
	}

	public function testSettingsTheMapLacks(): void {
		$this->assertSame([], $this->machines()->unmapped('game'));
	}
}
