<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use PHPUnit\Framework\TestCase;

final class MameTest extends TestCase {

	private static function mame(): Mame {
		return new Mame(__DIR__ . '/../mocks/mame');
	}

	public function testIdentityAndRompath(): void {
		$mame = self::mame();
		$this->assertSame('0.999 (mock)', $mame->build);
		$this->assertSame('0.999', $mame->version);
		$this->assertSame('mame_0999', $mame->folder);
		$this->assertStringEndsWith('/mocks/roms;', $mame->rompath);
		$this->assertStringEndsWith('/mocks/gamedata/catver.ini', $mame->catver);
	}

	public function testRompathExpandsVariables(): void {
		putenv('MOCK_MISSING_DIR=/somewhere');
		$this->assertSame('/somewhere', self::mame()->rompathDirectories()[1]);
		putenv('MOCK_MISSING_DIR');
	}

	public function testFailingBinaryFails(): void {
		$this->expectException(\RuntimeException::class);
		new Mame('false');
	}
}
