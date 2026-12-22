<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class NvramProbeTest extends TestCase {

	use TempDirectory;

	public function testProbesOnceAndCachesPerVersion(): void {
		mkdir("$this->temp/mame");
		file_put_contents("$this->temp/mame/mame", SeederTest::MAME);
		chmod("$this->temp/mame/mame", 0755);
		$probe = new NvramProbe("$this->temp/cache/mame_0999/nvram.tsv", "$this->temp/mame");
		$this->assertSame([true, false], [$probe->has('game'), $probe->has('dips')]);
		$this->assertStringContainsString('required files are missing', $probe->has('broken'));
		unlink("$this->temp/mame/mame");
		$cached = new NvramProbe("$this->temp/cache/mame_0999/nvram.tsv", "$this->temp/mame");
		$this->assertSame([true, false], [$cached->has('game'), $cached->has('dips')]);
	}

	public function testOnlyACleanQuitTeaches(): void {
		mkdir("$this->temp/cfg");
		touch("$this->temp/cfg/game.cfg");
		$probe = new NvramProbe("$this->temp/nvram.tsv", '/nowhere');
		$probe->learn('game', 1, "$this->temp/nvram", "$this->temp/cfg");
		$probe->learn('lost', 0, "$this->temp/nvram", "$this->temp/cfg");
		$this->assertFileDoesNotExist("$this->temp/nvram.tsv");
		$probe->learn('game', 0, "$this->temp/nvram", "$this->temp/cfg");
		$this->assertFalse($probe->has('game'));
	}
}
