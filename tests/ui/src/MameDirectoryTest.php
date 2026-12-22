<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MameDirectoryTest extends TestCase {

	use TempDirectory;

	/// A MAME that writes and shows its configuration like the real one.
	private const MAME = <<<'SH'
		#!/bin/sh
		case "$1" in
			-version)      echo "0.264 (mock)" ;;
			-createconfig) printf 'rompath roms;/missing/abs\npluginspath plugins\ninipath .\ncfg_directory cfg\nnvram_directory nvram\n' > mame.ini; printf 'categorypath folders\n' > ui.ini ;;
			-showconfig)   cat mame.ini ;;
			-listfull)     printf 'Name:             Description:\n1942              "1942 (Revision B)"\nrobby             "The Adventures of Robby Roto!"\n' ;;
		esac

		SH;

	public function testCreatesTheIniAndTheMissingDirectoriesInside(): void {
		file_put_contents("$this->temp/mame", self::MAME);
		chmod("$this->temp/mame", 0755);
		$directory = new MameDirectory($this->temp);
		$this->assertSame(['mame_0264', 'roms;/missing/abs'], [$directory->mame->folder, $directory->config['rompath']]);
		$this->assertFalse($directory->check()[1][1]);
		$directory->prepare();
		$this->assertDirectoryExists("$this->temp/folders");
		mkdir("$this->temp/plugins/coinop");
		symlink("$this->temp/output/credits-0264.dat", "$this->temp/plugins/coinop/credits.dat");
		$this->assertSame(
			[
				['MAME', true, '0.264 (mock)'],
				['roms', true, '0 entries'],
				['/missing/abs', false, 'missing'],
				['plugins', true, '1 entries'],
				['coinop plugin', true, 'present'],
				['credits.dat', false, "link to $this->temp/output/credits-0264.dat, target missing"],
				['catver.ini', false, "missing: fetch it below, or copy it to $this->temp/folders/catver.ini"],
				['nplayers.ini', false, 'missing, optional: without it gameData has no play modes'],
			],
			$directory->check()
		);
	}

	public function testTitlesCachedUntilTheBinaryChanges(): void {
		file_put_contents("$this->temp/mame", self::MAME);
		chmod("$this->temp/mame", 0755);
		$titles = ['1942' => '1942 (Revision B)', 'robby' => 'The Adventures of Robby Roto!'];
		$this->assertSame($titles, MameDirectory::titles($this->temp, "$this->temp/cache/titles.tsv"));
		file_put_contents("$this->temp/cache/titles.tsv", "set\ttitle\nrobby\tcached\n");
		$this->assertSame(['robby' => 'cached'], MameDirectory::titles($this->temp, "$this->temp/cache/titles.tsv"));
		touch("$this->temp/mame", time() + 1);
		clearstatcache();
		$this->assertSame($titles, MameDirectory::titles($this->temp, "$this->temp/cache/titles.tsv"));
	}

	public function testFetchKeepsOnlyTheFileItClaims(): void {
		file_put_contents("$this->temp/mame", self::MAME);
		chmod("$this->temp/mame", 0755);
		$directory = new MameDirectory($this->temp);
		file_put_contents("$this->temp/n.ini", ";; NPlayers 0.278 / 06-jul-25 / MAME .278 ;;\r\n[NPlayers]\r\n005=2P alt\r\n");
		$directory->fetch('nplayers.ini', "$this->temp/n.ini");
		$this->assertSame(['nplayers.ini', true, 'present, MAME 0.278'], $directory->check()[7]);
		file_put_contents("$this->temp/page.html", "<html>Not found</html>\n");
		try {
			$directory->fetch('catver.ini', "$this->temp/page.html");
			$this->fail('an error page is no catver.ini');
		}
		catch (\UnexpectedValueException) {
		}
		$this->assertSame(['nplayers.ini'], array_values(array_diff(scandir("$this->temp/folders"), ['.', '..'])));
	}
}
