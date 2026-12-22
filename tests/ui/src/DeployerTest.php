<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class DeployerTest extends TestCase {

	use TempDirectory;

	/// A clone of a parent on a BIOS, a device with ROMs and one without, and a machine nobody needs.
	private const LISTXML = <<<'XML'
		<?xml version="1.0"?>
		<mame build="0.999">
			<machine name="bios" isbios="yes"><rom name="b.bin"/></machine>
			<machine name="parent" romof="bios"><rom name="p.bin"/><device_ref name="snd"/><device_ref name="cpu"/></machine>
			<machine name="clone" cloneof="parent" romof="parent"><rom name="c.bin"/><disk name="c"/><device_ref name="snd"/><device_ref name="cpu"/></machine>
			<machine name="snd" isdevice="yes"><rom name="s.bin"/></machine>
			<machine name="cpu" isdevice="yes"/>
			<machine name="other"><rom name="o.bin"/></machine>
		</mame>
		XML;

	public function testMachinesFollowRomofAndDevicesWithFiles(): void {
		copy(__DIR__ . '/../../mocks/mame', "$this->temp/mame");
		chmod("$this->temp/mame", 0755);
		file_put_contents("$this->temp/listxml.xml", self::LISTXML);
		$this->assertSame(['bios', 'clone', 'parent', 'snd'], Deployer::machines(new Mame("$this->temp/mame"), ['clone']));
	}

	public function testRomsAndChdsFromTheFirstRompathHoldingThem(): void {
		foreach (['a/clone.zip' => 'first', 'b/clone.zip' => 'second', 'b/parent.7z' => 'p', 'b/clone/c.chd' => 'disk', 'b/snd/s.bin' => 's'] as $path => $content) {
			is_dir(dirname("$this->temp/$path")) || mkdir(dirname("$this->temp/$path"), 0777, true);
			file_put_contents("$this->temp/$path", $content);
		}
		mkdir("$this->temp/deploy/roms/gone", 0777, true);
		$deployer = new Deployer("$this->temp/deploy", ['clone']);
		$this->expectOutputString("roms: 3 copied, 0 unchanged, 1 removed\nNo ROM file in the rompath for 1 machines, fine where a set holds them (non-merged): bios\n"
			. "chd: 1 copied, 0 unchanged, 0 removed\nroms: 0 copied, 3 unchanged, 0 removed\nNo ROM file in the rompath for 1 machines, fine where a set holds them (non-merged): bios\n");
		$deployer->roms(['bios', 'clone', 'parent', 'snd'], ["$this->temp/a", "$this->temp/b"], false);
		$deployer->roms(['bios', 'clone', 'parent', 'snd'], ["$this->temp/a", "$this->temp/b"], true);
		$this->assertSame('first', file_get_contents("$this->temp/deploy/roms/clone.zip"));
		$this->assertSame(['clone.zip', 'parent.7z', 'snd'], array_values(array_diff(scandir("$this->temp/deploy/roms"), ['.', '..'])));
		$this->assertSame('disk', file_get_contents("$this->temp/deploy/chd/clone/c.chd"));
		$deployer->roms(['bios', 'clone', 'parent', 'snd'], ["$this->temp/a", "$this->temp/b"], false);
	}

	public function testOwnFilesAndResourcesWithTheMissingListed(): void {
		foreach (['nvram/kod/eeprom' => 'n', 'cfg/kod.cfg' => 'c', 'cfg/old.cfg' => 'o', 'snap1/kod.png' => 's', 'snap2/pacman.png' => 'p', 'movies/kod/1.mp4' => 'm'] as $path => $content) {
			is_dir(dirname("$this->temp/$path")) || mkdir(dirname("$this->temp/$path"), 0777, true);
			file_put_contents("$this->temp/$path", $content);
		}
		$deployer = new Deployer("$this->temp/deploy", ['kod', 'pacman']);
		ob_start();
		$deployer->own('nvram', "$this->temp/nvram");
		$deployer->own('cfg', "$this->temp/cfg");
		$deployer->resources(['snap' => ["$this->temp/snap1", "$this->temp/snap2", "$this->temp/gone"], 'movies' => ["$this->temp/movies"]]);
		ob_end_clean();
		$this->assertSame('n', file_get_contents("$this->temp/deploy/nvram/kod/eeprom"));
		$this->assertSame(['kod.cfg'], array_values(array_diff(scandir("$this->temp/deploy/cfg"), ['.', '..'])));
		$this->assertFileExists("$this->temp/deploy/snap/pacman.png");
		$this->assertSame('m', file_get_contents("$this->temp/deploy/movies/kod/1.mp4"));
		$this->assertSame("type\tset\tfile\nmovies\tpacman\tpacman.*\n", file_get_contents("$this->temp/deploy/missing-resources.tsv"));
	}
}
