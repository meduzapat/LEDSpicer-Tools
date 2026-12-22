<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class GameDataFileTest extends TestCase {

	use TempDirectory;

	public function testPlayersOfParentsAndClones(): void {
		file_put_contents("$this->temp/gameData.xml", implode("\n", [
			'<GD v="2" mame="0.264"/>',
			'<L id="1"><C t="joy" w="8"/></L>',
			'<M n="tmnt" ps="4" cs="4" c="1,1,1,1"/>',
			'<K n="tmnt2pj" ps="2" c="1,1"/>',
			'<K n="tmntu"/>',
			'<M n="1942" ps="2" cs="2" c="1,1"/>',
		]) . "\n");
		$this->assertSame(['tmnt' => 4, 'tmnt2pj' => 2, 'tmntu' => 4, 1942 => 2], GameDataFile::players("$this->temp/gameData.xml"));
	}

	public function testOnlyKeepsTheParentsOfClonesKept(): void {
		file_put_contents("$this->temp/gameData.xml", implode("\n", [
			'<GD v="2" mame="0.264"/>',
			'<L id="1"><C t="joy" w="8"/></L>',
			'<M n="tmnt" ps="4" cs="4" c="1,1,1,1"/>',
			'<K n="tmnt2pj" ps="2" c="1,1"/>',
			'<K n="tmntu"/>',
			'<M n="1942" ps="2" cs="2" c="1,1"/>',
			'<M n="robby" ps="2" cs="2" c="1,1"/>',
		]) . "\n");
		$this->assertSame(implode("\n", [
			'<GD v="2" mame="0.264"/>',
			'<L id="1"><C t="joy" w="8"/></L>',
			'<M n="tmnt" ps="4" cs="4" c="1,1,1,1"/>',
			'<K n="tmntu"/>',
			'<M n="1942" ps="2" cs="2" c="1,1"/>',
		]) . "\n", GameDataFile::only("$this->temp/gameData.xml", ['tmntu', '1942']));
	}
}
