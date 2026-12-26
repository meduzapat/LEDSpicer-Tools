<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class PackTest extends TestCase {

	use TempDirectory;

	public function testImportReplacesTheSetupAndKeepsTheMachinesOwn(): void {
		$cabinet = $this->work('cabinet', 2, '1/1', 'mk');
		(new Pack($cabinet))->export("$this->temp/setup.tar.xz");
		$next    = $this->work('next', 4, '', 'galaga');
		$next->mame = '/opt/mame';
		$next->save();
		mkdir("$next->work/results");
		file_put_contents("$next->work/config/resources.tsv", "snap\t/snaps\n");

		(new Pack($next))->import("$this->temp/setup.tar.xz");

		$imported = new Settings($next->work);
		$this->assertSame([2, '1/1', '/opt/mame'], [$imported->players, $imported->coinage, $imported->mame]);
		$this->assertSame("mk\n", file_get_contents("$next->work/config/machines.txt"));
		$this->assertSame("mk\n", file_get_contents("$next->work/lists/picks.txt"));
		$this->assertFileExists("$next->work/seeds/nvram/mk/cmos");
		$this->assertDirectoryDoesNotExist("$next->work/seeds/nvram/galaga");
		$this->assertFileExists("$next->work/config/resources.tsv");
		$this->assertDirectoryExists("$next->work/results");
		$this->assertFileDoesNotExist("$next->work/" . Pack::CABINET);

		// The backup brings the replaced setup back.
		(new Pack($imported))->import("$next->work/" . Pack::BACKUP);
		$restored = new Settings($next->work);
		$this->assertSame([4, ''], [$restored->players, $restored->coinage]);
		$this->assertFileExists("$next->work/seeds/nvram/galaga/cmos");
		$this->assertDirectoryDoesNotExist("$next->work/seeds/nvram/mk");
	}

	public function testAnyOtherFileRefusesThePackUntouched(): void {
		$work = $this->work('work', 2, '', 'mk');
		mkdir("$this->temp/bad/results", 0777, true);
		touch("$this->temp/bad/" . Pack::CABINET);
		touch("$this->temp/bad/results/results.tsv");
		exec('tar cJf ' . escapeshellarg("$this->temp/bad.tar.xz") . ' -C ' . escapeshellarg("$this->temp/bad") . ' cabinet.ini results');
		try {
			(new Pack($work))->import("$this->temp/bad.tar.xz");
			$this->fail('Imported a pack with results');
		}
		catch (\InvalidArgumentException $error) {
			$this->assertStringContainsString('results/', $error->getMessage());
		}
		$this->assertFileDoesNotExist("$work->work/" . Pack::BACKUP);
		$this->assertFileExists("$work->work/seeds/nvram/mk/cmos");
	}

	/**
	 * A work directory with saved cabinet settings, and a machines line, a list and a seed for this set.
	 */
	private function work(string $name, int $players, string $coinage, string $set): Settings {
		$settings          = new Settings("$this->temp/$name");
		mkdir("$settings->work/config", 0777, true);
		mkdir("$settings->work/lists");
		mkdir("$settings->work/seeds/nvram/$set", 0777, true);
		file_put_contents("$settings->work/config/machines.txt", "$set\n");
		file_put_contents("$settings->work/lists/picks.txt", "$set\n");
		file_put_contents("$settings->work/seeds/nvram/$set/cmos", 'x');
		$settings->players = $players;
		$settings->coinage = $coinage;
		$settings->save();
		return $settings;
	}
}
