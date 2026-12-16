<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class NplayersTest extends TestCase {

	use TempDirectory;

	public function testReadsVersionAndModes(): void {
		file_put_contents("$this->temp/n.ini", ";; NPlayers 0.278 / 06-jul-25 / MAME .278 / http://x ;;\r\n\r\n[NPlayers]\r\n005=2P alt\r\n11beat=2P sim\r\n18w=1P\r\n88games=4P alt / 2P sim\r\n100lions=???\r\nx=Device\r\n");
		$nplayers = new Nplayers("$this->temp/n.ini");
		$this->assertSame('0.278', $nplayers->version);
		$this->assertSame(['alt', 'sim', null, null, null, null], array_map($nplayers->mode(...), ['005', '11beat', '18w', '88games', '100lions', 'x']));
	}
}
