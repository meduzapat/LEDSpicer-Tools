<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\MameCredits\Results;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class RequiresTest extends TestCase {

	use TempDirectory;

	public function testRequiredSettingsByDipKeyFromListXml(): void {
		$results = new Results("$this->temp/results.tsv");
		$results->add(['set' => 'mkr4', 'status' => 'success', 'requires' => ':DSW/80=Dipswitch']);
		$results->add(['set' => 'other', 'status' => 'success']);
		$results->save();
		file_put_contents("$this->temp/listxml.xml.gz", gzencode('<?xml version="1.0"?><mame>'
			. '<machine name="mkr4"><dipswitch name="Coinage Source" tag="DSW" mask="128"><dipvalue name="Dipswitch" value="0"/>'
			. '<dipvalue name="CMOS" value="128" default="yes"/></dipswitch><dipswitch name="Test" tag="DSW" mask="1">'
			. '<dipvalue name="Off" value="1" default="yes"/><dipvalue name="On" value="0"/></dipswitch></machine>'
			. '<machine name="other"/></mame>'));
		touch("$this->temp/index.tsv");
		$requires = Requires::load("$this->temp/results.tsv", "compress.zlib://$this->temp/listxml.xml.gz", $this->temp);
		$this->assertSame(['mkr4'], array_keys($requires));
		$this->assertSame([':DSW/128' => 0], $requires['mkr4']['settings']);
		$this->assertSame(128, $requires['mkr4']['dips'][0]->default);
		$this->assertFileExists("$this->temp/requires.tsv");
	}
}
