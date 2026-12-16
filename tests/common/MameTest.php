<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MameTest extends TestCase {

	use TempDirectory;

	private static function mame(): Mame {
		return new Mame(__DIR__ . '/../mocks/mame');
	}

	public function testIdentityAndRompath(): void {
		$mame = self::mame();
		$this->assertSame('0.999 (mock)', $mame->build);
		$this->assertSame('0.999', $mame->version);
		$this->assertSame('mame_0999', $mame->folder);
		$this->assertStringEndsWith('/mocks/roms;', $mame->rompath);
		$this->assertSame(['folders/catver.ini', 'folders/nplayers.ini'], [$mame->catver, $mame->nplayers]);
	}

	public function testRompathExpandsVariables(): void {
		putenv('MOCK_MISSING_DIR=/somewhere');
		$this->assertSame('/somewhere', self::mame()->rompathDirectories()[1]);
		putenv('MOCK_MISSING_DIR');
	}

	public function testCatverFromTheFirstUiIniOnTheInipath(): void {
		$mocks = realpath(__DIR__ . '/../mocks');
		file_put_contents("$this->temp/ui.ini", "historypath               history\ncategorypath              /none;$mocks/gamedata\n");
		putenv("MOCK_INIPATH=/nowhere;$this->temp");
		file_put_contents("$this->temp/nplayers.ini", '');
		$this->assertSame("$mocks/gamedata/catver.ini", self::mame()->catver);
		// Each file from the first directory holding it.
		file_put_contents("$this->temp/ui.ini", "categorypath              /none;$mocks/gamedata;$this->temp\n");
		$this->assertSame("$this->temp/nplayers.ini", self::mame()->nplayers);
		putenv('MOCK_INIPATH');
	}

	public function testFailingBinaryFails(): void {
		$this->expectException(\RuntimeException::class);
		new Mame('false');
	}
}
