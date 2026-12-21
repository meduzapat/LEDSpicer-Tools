<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SeederTest extends TestCase {

	use TempDirectory;

	/// A MAME that writes the set's NVRAM and CFG where it is told, then quits after a moment.
	private const MAME = <<<'SH'
		#!/bin/sh
		while [ $# -gt 0 ]; do
			case "$1" in
				-nvram_directory) nvram=$2; shift ;;
				-cfg_directory)   cfg=$2; shift ;;
				-window)          ;;
				*)                set=$1 ;;
			esac
			shift
		done
		mkdir -p "$nvram/$set" "$cfg"
		printf 'setup' >> "$nvram/$set/eeprom"
		printf '<mameconfig/>' > "$cfg/$set.cfg"
		echo "ran from $PWD"
		sleep 0.5

		SH;

	public function testSessionGoodAndSeedList(): void {
		$seeder = $this->seeder();
		$this->assertNull($seeder->session('game'));
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$session = $this->closed($seeder, 'game');
		$this->assertSame(
			['mame_0999', ['eeprom' => 5], true, "ran from $this->temp/mame\n"],
			[$session['version'], $session['nvram'], $session['cfg'], $session['log']]
		);
		$seeder->good('game', 'mame_0999', false);
		$this->assertSame('setup', file_get_contents("$this->temp/seeds/nvram/game/eeprom"));
		$this->assertFileDoesNotExist("$this->temp/seeds/cfg/game.cfg");
		$this->assertNull($seeder->session('game'));
		$this->assertSame(['other'], $seeder->queue(['game', 'other']));
		$this->assertSame(['game'], array_keys($seeder->seeds()));
		$this->assertSame([5, false], [$seeder->seeds()['game']['nvram'], $seeder->seeds()['game']['cfg']]);
		$seeder->delete('game');
		$this->assertSame([], $seeder->seeds());
	}

	public function testOpenFromTheSeedChangesIt(): void {
		$seeder = $this->seeder();
		mkdir("$this->temp/seeds/nvram/game", 0777, true);
		mkdir("$this->temp/seeds/cfg");
		file_put_contents("$this->temp/seeds/nvram/game/eeprom", 'seed');
		file_put_contents("$this->temp/seeds/cfg/game.cfg", '<old/>');
		$this->assertTrue($seeder->seeded('game'));
		$seeder->open('game', 'mame_0999', "$this->temp/mame", true);
		$this->assertSame('seed', $this->closed($seeder, 'game')['from']);
		$seeder->good('game', 'mame_0999', true);
		$this->assertSame('seedsetup', file_get_contents("$this->temp/seeds/nvram/game/eeprom"));
		$this->assertSame('<mameconfig/>', file_get_contents("$this->temp/seeds/cfg/game.cfg"));
	}

	public function testAbortStopsMameAndDropsTheRecording(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$this->assertTrue($seeder->session('game')['open']);
		$seeder->abort('game');
		$this->assertNull($seeder->active());
		$this->assertSame([], $seeder->seeds());
	}

	public function testDeleteCfgKeepsTheNvram(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$this->closed($seeder, 'game');
		$seeder->good('game', 'mame_0999', true);
		$seeder->deleteCfg('game');
		$this->assertSame([5, false], [$seeder->seeds()['game']['nvram'], $seeder->seeds()['game']['cfg']]);
	}

	public function testGoodKeepsTheCfgWhenAsked(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$this->closed($seeder, 'game');
		$seeder->good('game', 'mame_0999', true);
		$this->assertSame('<mameconfig/>', file_get_contents("$this->temp/seeds/cfg/game.cfg"));
	}

	public function testOneSessionAtATime(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$this->assertSame('game', $seeder->active());
		foreach ([fn() => $seeder->open('game', 'mame_0999', "$this->temp/mame", false), fn() => $seeder->open('other', 'mame_0999', "$this->temp/mame", false)] as $refused) {
			try {
				$refused();
				$this->fail('A second open while MAME runs');
			}
			catch (\LogicException) {
			}
		}
		$this->closed($seeder, 'game');
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
		$this->closed($seeder, 'game');
		$this->expectException(\LogicException::class);
		$seeder->open('other', 'mame_0999', "$this->temp/mame", false);
	}

	public function testTestPlaysAThrowawayCopy(): void {
		$seeder = $this->seeder();
		$seeder->open('game', 'mame_0999', "$this->temp/mame", false);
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

	/**
	 * @return array{open: bool, nvram: array<string, int>, cfg: bool, log: string}
	 */
	private function closed(Seeder $seeder, string $set): array {
		for ($wait = 0; $wait < 100 && $seeder->session($set)['open']; $wait++)
			usleep(50000);
		return $seeder->session($set);
	}
}
