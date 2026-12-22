<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class CreditsDatTest extends TestCase {

	use TempDirectory;

	private const DAT = <<<'DAT'
		; credits.dat
		; set: comments are not entries

		@neogeo:
		credits=:maincpu,program,10fdb6,1,bcd

		robby:
		robbya:
		credits=:maincpu,program,e1fa,1,any
		profile=press
		start1=START1,1

		kof98:
		family=neogeo
		profile=press

		DAT;

	public function testEntryOfASetSharingIt(): void {
		file_put_contents("$this->temp/credits.dat", self::DAT);
		$this->assertSame(
			['credits' => ':maincpu,program,e1fa,1,any', 'profile' => 'press', 'start1' => 'START1,1'],
			CreditsDat::entry("$this->temp/credits.dat", 'robbya')
		);
		$this->assertNull(CreditsDat::entry("$this->temp/credits.dat", 'set'));
		$this->assertSame(['robby', 'robbya', 'kof98'], CreditsDat::sets("$this->temp/credits.dat"));
	}

	public function testOnlyKeepsTheSetsAndTheFamiliesTheyUse(): void {
		file_put_contents("$this->temp/credits.dat", self::DAT);
		$this->assertSame(
			"; credits.dat\n; set: comments are not entries\n\nrobbya:\ncredits=:maincpu,program,e1fa,1,any\nprofile=press\nstart1=START1,1\n\n",
			CreditsDat::only("$this->temp/credits.dat", ['robbya'])
		);
		$this->assertStringStartsWith(
			"; credits.dat\n; set: comments are not entries\n\n@neogeo:\ncredits=:maincpu,program,10fdb6,1,bcd\n\nkof98:\n",
			CreditsDat::only("$this->temp/credits.dat", ['kof98'])
		);
	}
}
