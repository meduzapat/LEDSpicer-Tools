<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

use LEDSpicerTools\Tests\ShapeMachine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ShapeMapTest extends TestCase {

	use TempDirectory;

	private function map(string $lines): ShapeMap {
		file_put_contents("$this->temp/shapes.txt", "# comment\n\n$lines");
		return new ShapeMap("$this->temp/shapes.txt");
	}

	public function testCountsNeedNoLineAndNamesMatchInAnyCase(): void {
		$map  = $this->map("cabinet\tcocktail\tlayout=cocktail panels=2\ncabinet\tVS Mode\t\n");
		$dips = ShapeDip::fromXml(ShapeMachine::element());
		$this->assertSame(['cs' => '1'], $map->values($dips[0], 4));
		$this->assertSame(['ps' => '4'], $map->values($dips[1], 0));
		$this->assertSame(['layout' => 'cocktail', 'panels' => '2'], $map->values($dips[2], 0));
		$this->assertSame([], $map->values($dips[2], 128));
		$this->assertFalse($map->knows($dips[2], 128));
		$this->assertSame(['cs' => '2', 'ps' => '2'], $map->shape($dips));
		$this->assertSame(['cs' => '2', 'ps' => '4', 'layout' => 'cocktail', 'panels' => '2'], $map->shape($dips, [':DSW2/1' => 0, ':IN1/128' => 0]));
	}

	public function testSettingsGivingAShape(): void {
		$map  = $this->map("cabinet\tCocktail\tlayout=cocktail\n");
		$dips = ShapeDip::fromXml(ShapeMachine::element());
		$this->assertSame([':DSW1/4' => 0, ':DSW2/1' => 0, ':IN1/128' => 0], $map->settings($dips, ['ps' => '4', 'layout' => 'cocktail']));
		$this->assertSame([':DSW1/4' => 0, ':DSW2/1' => 1, ':IN1/128' => 128], $map->settings($dips, []));
	}

	public function testALineWithoutValuesIsKnown(): void {
		$map = $this->map("cabinet\tupright\t\n");
		$this->assertTrue($map->knows(ShapeDip::fromXml(ShapeMachine::element())[2], 128));
	}

	public function testBadValueFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->map("cabinet\tCocktail\tlayout=table\n");
	}

	public function testUnknownKindFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->map("lives\t5\tps=2\n");
	}

	public function testRepositoryMapReads(): void {
		$this->assertInstanceOf(ShapeMap::class, new ShapeMap(dirname(__DIR__, 2) . '/gamedata/config/shapes.txt'));
	}
}
