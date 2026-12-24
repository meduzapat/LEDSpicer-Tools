<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class SeedsTest extends TestCase {

	use TempDirectory;

	public function testAFamilyOnOneHardwareSharesItsSeed(): void {
		$machine  = fn(string $name, string $cloneof, string $hardware): Machine
			=> new Machine($name, 'x.cpp', $cloneof, $cloneof, '', 'good', 2, 2, false, false, false, true, [], $hardware);
		$machines = [
			'mk'    => $machine('mk', '', 't'),
			'mkr4'  => $machine('mkr4', 'mk', 't'),
			'mkla1' => $machine('mkla1', 'mk', 'y'),
			'mkla2' => $machine('mkla2', 'mk', 'y'),
		];
		mkdir("$this->temp/nvram/mk", 0777, true);
		file_put_contents("$this->temp/nvram/mk/cmos", 'mk');
		mkdir("$this->temp/cfg");
		file_put_contents("$this->temp/cfg/mkla2.cfg", '<?xml version="1.0"?><mameconfig version="10"><system name="mkla2"/></mameconfig>');
		$seeds = new Seeds("$this->temp/nvram", "$this->temp/cfg", $machines);
		$this->assertSame(['mk' => 'mk', 'mkla1' => 'mkla2', 'mkla2' => 'mkla2', 'mkr4' => 'mk'], $seeds->covered());
		$this->assertSame('mk', $seeds->source($machines['mkr4']));
		$seeds->place($machines['mkr4'], "$this->temp/run/nvram", "$this->temp/run/cfg");
		$this->assertSame('mk', file_get_contents("$this->temp/run/nvram/mkr4/cmos"));
		$seeds->place($machines['mkla1'], "$this->temp/run/nvram", "$this->temp/run/cfg");
		$this->assertStringContainsString('<system name="mkla1"/>', file_get_contents("$this->temp/run/cfg/mkla1.cfg"), 'MAME reads a cfg of its own name');
		$this->assertFalse((new Seeds("$this->temp/nvram", "$this->temp/cfg"))->has($machines['mkr4']), 'without machines, own seeds only');
	}
}
