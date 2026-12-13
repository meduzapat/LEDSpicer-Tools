<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	use TempDirectory;

	public function testDefaultsWithoutFile(): void {
		$settings = new Settings($this->temp);
		$this->assertSame(['127.0.0.1', 16164, 10, []], [$settings->host, $settings->port, $settings->keepRuns, $settings->versions]);
	}

	public function testRoundTripKeepsPathsAsWritten(): void {
		$settings           = new Settings($this->temp);
		$settings->host     = '0.0.0.0';
		$settings->keepRuns = 5;
		$settings->versions = ['mame_0264' => '/home/a b/$HOME;mame'];
		$settings->save();
		$read = new Settings($this->temp);
		$this->assertSame(['0.0.0.0', 16164, 5, ['mame_0264' => '/home/a b/$HOME;mame']], [$read->host, $read->port, $read->keepRuns, $read->versions]);
	}
}
