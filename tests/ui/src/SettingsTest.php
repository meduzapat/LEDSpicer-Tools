<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	use TempDirectory;

	public function testDefaultsWithoutFile(): void {
		$settings = new Settings($this->temp);
		$this->assertSame(['127.0.0.1', 16164, 10, '', []], [$settings->host, $settings->port, $settings->keepRuns, $settings->jobs, $settings->versions]);
	}

	public function testRoundTripKeepsPathsAsWritten(): void {
		$settings           = new Settings($this->temp);
		$settings->host     = '0.0.0.0';
		$settings->keepRuns = 5;
		$settings->jobs     = '8';
		$settings->gameData = '/g/gameData.xml';
		$settings->versions = ['mame_0264' => '/home/a b/$HOME;mame'];
		$settings->dats     = ['mame_0264' => '/p/coinop/credits.dat'];
		$settings->save();
		$read = new Settings($this->temp);
		$this->assertSame(
			['0.0.0.0', 16164, 5, '8', '/g/gameData.xml', ['mame_0264' => '/home/a b/$HOME;mame']],
			[$read->host, $read->port, $read->keepRuns, $read->jobs, $read->gameData, $read->versions]
		);
		$this->assertSame(['/p/coinop/credits.dat', "$this->temp/output/credits-0289.dat"], [$read->dat('mame_0264'), $read->dat('mame_0289')]);
	}

	public function testLoginOnlyFromOtherComputersWithBothSet(): void {
		$settings           = new Settings($this->temp);
		$settings->user     = 'pat';
		$this->assertFalse($settings->login('192.168.1.5'));
		$settings->password = password_hash('secret', PASSWORD_DEFAULT);
		$settings->save();
		$read = new Settings($this->temp);
		$this->assertTrue(password_verify('secret', $read->password));
		$this->assertSame([true, false, false, false], array_map($read->login(...), ['192.168.1.5', '127.0.0.1', '127.0.1.1', '::1']));
	}
}
