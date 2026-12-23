<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class BuilderTest extends TestCase {

	use TempDirectory;

	private const MOCKS = __DIR__ . '/../../mocks/gamedata';

	private function build(string $overrides = '', ?string $nplayers = null, string $machines = ''): Builder {
		file_put_contents("$this->temp/ignore.txt", "fruity strength_tester\n");
		file_put_contents("$this->temp/overrides.txt", $overrides);
		file_put_contents("$this->temp/machines.txt", $machines);
		if ($nplayers !== null)
			file_put_contents("$this->temp/nplayers.ini", ";; NPlayers 0.264 / 01-jan-24 / MAME .264 ;;\n[NPlayers]\n$nplayers");
		return new Builder(
			new ListXml(self::MOCKS . '/listxml.xml'),
			new Filter(new Catver(self::MOCKS . '/catver.ini'), new Rules(["$this->temp/ignore.txt"], false, '0.264'), ['Slot Machine']),
			new Rules(["$this->temp/overrides.txt"], true, '0.264'),
			$nplayers === null ? null : new Nplayers("$this->temp/nplayers.ini"),
			new ShapeMap(dirname(__DIR__, 3) . '/gamedata/config/shapes.txt'),
			new Rules(["$this->temp/machines.txt"], true, '0.264')
		);
	}

	public function testWritesTheFixtureAsSpecified(): void {
		$lines = $this->build()->lines;
		$this->assertSame([
			'<GD v="2" mame="0.264"/>',
			'<L id="1"><C t="joy" w="4"/></L>',
			'<L id="2"><C t="joy" w="8"/></L>',
			'<L id="3"><C t="only_buttons"/></L>',
			'<L id="4"><C t="dial"/></L>',
			'<L id="5"><C t="joy" w="8"/><C t="joy" w="8"/></L>',
			'<L id="6"><C t="joy" w="2"/><C t="joy" w="vertical2"/><C t="joy" w="vertical2"/></L>',
			'<L id="7"><C t="joy" w="analog"/><C t="joy" w="8"/><C t="dial"/><C t="joy"/></L>',
			'<M n="1942" ps="2" cs="2" c="2,2" b="2"/>',
			'<M n="alphie" ps="1" c="6" b="1"/>',
			'<M n="alternate" ps="2" cs="2" c="2"/>',
			'<M n="mixed" ps="1" cs="1" c="7" b="4"/>',
			'<M n="orphan" ps="1" cs="1" c="2" b="1"/>',
			'<M n="pacland" ps="2" cs="2" c="3,3" b="3"/>',
			'<M n="puckman" ps="2" cs="2" c="1,1"/>',
			'<K n="pacman"/>',
			'<K n="puckmanb" cs="1"/>',
			'<M n="robotron" ps="2" cs="1" c="5,5"/>',
			'<M n="sfx" ps="3" cs="1" c="2,3,4" b="6,0,2"/>',
			'<K n="sfxc" cs="0" b="0"/>',
		], $lines);
		$this->assertSame([], Check::errors($lines));
	}

	public function testReportsExclusionsAndReviews(): void {
		$this->assertSame([
			['mixed', 'unknown_control', 'warpdrive'],
			['mixed', 'buttons_differ', 'P1:2,4,2'],
			['abios', 'bios', ''],
			['adevice', 'device', ''],
			['mech', 'mechanical', ''],
			['noplay', 'no_players', ''],
			['poker', 'control', 'gambling'],
			['silent', 'no_input', ''],
			['slots', 'category', 'Slot Machine / Video Slot'],
			['unlisted', 'no_category', ''],
			['fruity', 'ignored', 'strength_tester'],
			['gap', 'control_gap', 'P1'],
		], $this->build()->report);
	}

	public function testOverridesGoOverListXmlAndReachClones(): void {
		$lines = $this->build("puckman c=joy:8,joy:8 b=1\nunlisted arcade=yes\nslots arcade=yes ps=2\n")->lines;
		$this->assertContains('<M n="puckman" ps="2" cs="2" c="1,1" b="1"/>', $lines);
		$this->assertContains('<K n="pacman"/>', $lines);
		$this->assertContains('<M n="unlisted" ps="1" cs="1" c="1"/>', $lines);
		$this->assertContains('<M n="slots" ps="2" cs="1" c="2" b="5"/>', $lines);
	}

	public function testUnknownOverrideFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->build("puckman w=8\n");
	}

	public function testPlayModeFromNplayersParentAndOverrides(): void {
		$lines = $this->build(
			"puckman pm=shared\n=puckmanb pm=sim\n",
			"puckman=2P alt\n1942=2P alt\nsfx=3P sim\nsfxc=4P alt / 2P sim\nrobotron=2P sim\npacland=???\n"
		)->lines;
		$this->assertContains('<M n="1942" ps="2" cs="2" c="2,2" b="2" pm="alt"/>', $lines);
		$this->assertContains('<M n="puckman" ps="2" cs="2" c="1,1" pm="shared"/>', $lines);
		$this->assertContains('<K n="pacman"/>', $lines);
		$this->assertContains('<K n="puckmanb" cs="1" pm="sim"/>', $lines);
		$this->assertContains('<M n="robotron" ps="2" cs="1" c="5,5" pm="sim"/>', $lines);
		$this->assertContains('<M n="pacland" ps="2" cs="2" c="3,3" b="3"/>', $lines);
		// A mixed entry takes the parent's mode.
		$this->assertContains('<M n="sfx" ps="3" cs="1" c="2,3,4" b="6,0,2" pm="sim"/>', $lines);
		$this->assertContains('<K n="sfxc" cs="0" b="0"/>', $lines);
		$this->assertSame([], Check::errors($lines));
	}

	public function testFactoryShapeComesFromTheDipDefaults(): void {
		$this->assertContains('<M n="robotron" ps="2" cs="1" c="5,5"/>', $this->build()->lines);
	}

	public function testMachineProfilesGoOverOverridesAndTheCabinetLeavesTurnsAlone(): void {
		$lines = $this->build("puckman pm=shared\nrobotron cs=3\n", null, "puckman layout=cocktail\nrobotron cs=2\n")->lines;
		$this->assertContains('<M n="puckman" ps="2" cs="2" c="1,1" pm="shared"/>', $lines);
		$this->assertContains('<K n="pacman"/>', $lines);
		$this->assertContains('<M n="robotron" ps="2" cs="2" c="5,5"/>', $lines);
	}

	public function testTheUsersPlayModeWins(): void {
		$lines = $this->build("puckman pm=alt\n", null, "puckman pm=shared\n")->lines;
		$this->assertContains('<M n="puckman" ps="2" cs="2" c="1,1" pm="shared"/>', $lines);
	}

	public function testOnePlayerHasNoPlayMode(): void {
		$this->assertContains('<M n="puckman" ps="1" cs="2" c="3"/>', $this->build("puckman pm=alt\n", null, "puckman ps=1\n")->lines);
	}

	public function testAOnePlayerCloneLeavesThePlayModeToItsParent(): void {
		$lines = $this->build("puckman pm=alt\n=pacman ps=1\n")->lines;
		$this->assertSame(['<K n="pacman" ps="1" c="2"/>'], array_values(preg_grep('/n="pacman"/', $lines)));
		$this->assertSame([], Check::errors($lines));
	}

	public function testUnknownCloneModeUnderAKnownParentFails(): void {
		$this->expectException(\LogicException::class);
		$this->build("=puckman pm=alt\n");
	}

	public function testUnknownPlayModeFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->build("puckman pm=turns\n");
	}
}
