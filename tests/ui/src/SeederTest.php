<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SeederTest extends TestCase {

	use TempDirectory;

	/**
	 * A MAME that writes the set's NVRAM and CFG where it is told, then quits after a moment: a DIP switch, a key map
	 * and a counter in the CFG. dips has no NVRAM, plain no NVRAM and factory DIPs, broken fails.
	 */
	public const MAME = <<<'SH'
		#!/bin/sh
		while [ $# -gt 0 ]; do
			case "$1" in
				-nvram_directory)               nvram=$2; shift ;;
				-cfg_directory)                 cfg=$2; shift ;;
				-seconds_to_run|-video|-sound)  shift ;;
				-*)                             ;;
				*)                              set=$1 ;;
			esac
			shift
		done
		[ "$set" = broken ] && { echo "broken: required files are missing"; exit 2; }
		mkdir -p "$cfg"
		[ "$set" = dips ] || [ "$set" = plain ] || { mkdir -p "$nvram/$set" && printf 'setup' >> "$nvram/$set/eeprom"; }
		dip='<port tag=":DSW" type="DIPSWITCH" mask="3" defvalue="0" value="1"/>'
		[ "$set" = plain ] && dip=
		printf '<?xml version="1.0"?>\n<mameconfig version="10"><system name="%s"><counters><coins index="0" number="1"/></counters><input>%s<port tag=":IN0" type="P1_BUTTON1" mask="1" defvalue="0"><newseq type="standard">KEYCODE_Z</newseq></port></input></system></mameconfig>\n' "$set" "$dip" > "$cfg/$set.cfg"
		echo "ran from $PWD"
		sleep 0.5

		SH;

	/// The CFG saved for a set the mock ran: its DIP switch alone.
	private const SETTINGS = '<mameconfig version="10"><system name="%s"><input><port tag=":DSW" type="DIPSWITCH" mask="3" defvalue="0" value="1"/></input></system></mameconfig>';

	public function testSessionGoodAndSeedList(): void {
		$seeder = $this->seeder();
		$this->assertNull($seeder->session('game'));
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$session = $this->closed($seeder, 'game');
		$this->assertSame(
			['mame_0999', 0, ['eeprom' => 5], 1, "ran from $this->temp/mame\n"],
			[$session['version'], $session['exit'], $session['nvram'], $session['settings'], $session['log']]
		);
		$seeder->good('game', 'mame_0999');
		$this->assertSame('setup', file_get_contents("$this->temp/seeds/nvram/game/eeprom"));
		$this->assertCfg('game');
		$this->assertNull($seeder->session('game'));
		$this->assertSame(['other'], $seeder->queue(['game', 'other']));
		$this->assertSame(['game'], array_keys($seeder->seeds()));
		$this->assertSame([5, true], [$seeder->seeds()['game']['nvram'], $seeder->seeds()['game']['cfg']]);
		$seeder->delete('game');
		$this->assertSame([], $seeder->seeds());
	}

	public function testEditFromTheGroupsSeedAndCleanStartsOver(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->closed($seeder, 'game');
		$seeder->good('game', 'mame_0999');
		$seeder->open('clone', 'mame_0999', "$this->temp/mame", 'game');
		$this->assertSame('setup', file_get_contents("$this->temp/seeds/scratch/clone/nvram/clone/eeprom"), 'starts from the group\'s seed');
		$this->assertStringContainsString('<system name="clone">', file_get_contents("$this->temp/seeds/scratch/clone/cfg/clone.cfg"));
		$this->closed($seeder, 'clone');
		$seeder->discard('clone');
		$this->assertNull($seeder->cleaned());
		$seeder->clean();
		$this->assertSame([], $seeder->seeds());
		$this->assertSame(['game'], $seeder->queue(['game']));
		$this->assertFileExists("$this->temp/seeds_old/nvram/game/eeprom");
		$this->assertNotNull($seeder->cleaned());
	}

	public function testRerunKeepsWhereTheSessionGoesBack(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null, '/set?set=game');
		$this->closed($seeder, 'game');
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->closed($seeder, 'game');
		$this->assertSame('/set?set=game', $seeder->back('game'));
	}

	public function testOpenFromTheSeedChangesIt(): void {
		$seeder = $this->seeder();
		mkdir("$this->temp/seeds/nvram/game", 0777, true);
		mkdir("$this->temp/seeds/cfg");
		file_put_contents("$this->temp/seeds/nvram/game/eeprom", 'seed');
		file_put_contents("$this->temp/seeds/cfg/game.cfg", '<old/>');
		$this->assertTrue($seeder->seeded('game'));
		$seeder->open('game', 'mame_0999', "$this->temp/mame", 'game');
		$this->assertSame('seed', $this->closed($seeder, 'game')['from']);
		$seeder->good('game', 'mame_0999');
		$this->assertSame('seedsetup', file_get_contents("$this->temp/seeds/nvram/game/eeprom"));
		$this->assertCfg('game');
	}

	public function testAbortStopsMameAndDropsTheRecording(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->assertTrue($seeder->session('game')['open']);
		$seeder->abort('game');
		$this->assertNull($seeder->active());
		$this->assertSame([], $seeder->seeds());
	}

	public function testDeleteCfgKeepsTheNvram(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->closed($seeder, 'game');
		$seeder->good('game', 'mame_0999');
		$seeder->deleteCfg('game');
		$this->assertSame([5, false], [$seeder->seeds()['game']['nvram'], $seeder->seeds()['game']['cfg']]);
	}

	public function testAMachineWithoutNvramKeepsItsDipSettings(): void {
		$seeder = $this->seeder();
		$seeder->open('dips', 'mame_0999', "$this->temp/mame", null);
		$this->assertSame([[], 1], array_values(array_intersect_key($this->closed($seeder, 'dips'), ['nvram' => 0, 'settings' => 0])));
		$probe = new NvramProbe("$this->temp/cache/nvram.tsv", '/nowhere');
		$seeder->teach('dips', $probe);
		$this->assertFalse($probe->has('dips'));
		$seeder->good('dips', 'mame_0999');
		$this->assertCfg('dips');
		$this->assertSame([null, true], [$seeder->seeds()['dips']['nvram'], $seeder->seeds()['dips']['cfg']]);
	}

	public function testFactoryDipsAndNoNvramLeaveNothingToKeep(): void {
		$seeder = $this->seeder();
		$seeder->open('plain', 'mame_0999', "$this->temp/mame", null);
		$this->assertSame(0, $this->closed($seeder, 'plain')['settings']);
		$this->expectException(\LogicException::class);
		$seeder->good('plain', 'mame_0999');
	}

	public function testOneSessionAtATime(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->assertSame('game', $seeder->active());
		foreach ([fn() => $seeder->open('game', 'mame_0999', "$this->temp/mame", null), fn() => $seeder->open('other', 'mame_0999', "$this->temp/mame", null)] as $refused) {
			try {
				$refused();
				$this->fail('A second open while MAME runs');
			}
			catch (\LogicException) {
			}
		}
		$this->closed($seeder, 'game');
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->closed($seeder, 'game');
		$this->expectException(\LogicException::class);
		$seeder->open('other', 'mame_0999', "$this->temp/mame", null);
	}

	public function testTestPlaysAThrowawayCopy(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", null);
		$this->closed($seeder, 'game');
		$seeder->test('game', "$this->temp/mame");
		$this->assertTrue($seeder->session('game')['testing']);
		try {
			$seeder->discard('game');
			$this->fail('Skip while MAME tests');
		}
		catch (\LogicException) {
		}
		for ($wait = 0; $wait < 100 && $seeder->session('game')['testing']; $wait++)
			usleep(50000);
		$this->assertDirectoryDoesNotExist("$this->temp/seeds/scratch/game/test");
		$this->assertSame(['eeprom' => 5], $seeder->session('game')['nvram']);
	}

	public function testIgnoreWritesTheUserConfigAndSkipRecordsNothing(): void {
		$seeder = $this->seeder();
		$seeder->ignore('a', 'mame_0999', 'broken', "loops\tforever");
		$seeder->notNeeded('b', 'mame_0999', '');
		$seeder->discard('c');
		$this->assertSame("a broken\n", file_get_contents("$this->temp/config/ignore.txt"));
		$this->assertSame(['a' => 'ignore', 'b' => 'not_needed'], $seeder->reviewed());
		$this->assertStringContainsString("a\tmame_0999\tignore\tloops forever\t", file_get_contents("$this->temp/seeds/review.tsv"));
		$this->assertSame(['c'], $seeder->queue(['a', 'b', 'c']));
	}

	public function testUnknownCauseFails(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->seeder()->ignore('a', 'mame_0999', 'boring', '');
	}

	private function seeder(): Seeder {
		mkdir("$this->temp/mame");
		file_put_contents("$this->temp/mame/mame", self::MAME);
		chmod("$this->temp/mame/mame", 0755);
		return new Seeder($this->temp);
	}

	private function assertCfg(string $set): void {
		$this->assertXmlStringEqualsXmlString(sprintf(self::SETTINGS, $set), file_get_contents("$this->temp/seeds/cfg/$set.cfg"));
	}

	/**
	 * @return array{open: bool, exit: ?int, nvram: array<string, int>, settings: int, log: string}
	 */
	private function closed(Seeder $seeder, string $set): array {
		for ($wait = 0; $wait < 100 && $seeder->session($set)['open']; $wait++)
			usleep(50000);
		return $seeder->session($set);
	}
}
