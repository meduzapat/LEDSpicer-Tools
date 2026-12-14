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
		$this->assertSame('folders/catver.ini', $mame->catver);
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
		$this->assertSame("$mocks/gamedata/catver.ini", self::mame()->catver);
		putenv('MOCK_INIPATH');
	}

	public function testFailingBinaryFails(): void {
		$this->expectException(\RuntimeException::class);
		new Mame('false');
	}
}
