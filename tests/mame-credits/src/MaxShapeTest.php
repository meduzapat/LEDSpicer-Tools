<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\Tests\ShapeMachine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class MaxShapeTest extends TestCase {

	use TempDirectory;

	private function shape(string $lines, \DOMElement $machine): MaxShape {
		file_put_contents("$this->temp/shapes.txt", $lines);
		return new MaxShape(['game' => ['cloneof' => '', 'sourcefile' => '', 'dips' => ShapeDip::fromXml($machine)]], new ShapeMap("$this->temp/shapes.txt"));
	}

	public function testMostPlayersAndSlotsLayoutKept(): void {
		$shape = $this->shape("cabinet\tCocktail\tlayout=cocktail\ncabinet\tUpright\tlayout=upright\n", ShapeMachine::element());
		$this->assertSame(':DSW2/1=0', $shape->lua('game'));
		$this->assertSame('', $shape->lua('other'));
	}

	public function testFactoryRequiresWhereTheWidestDiffers(): void {
		$shape = $this->shape("cabinet\tCocktail\tlayout=cocktail\ncabinet\tUpright\tlayout=upright\n", ShapeMachine::element());
		$this->assertSame(':DSW2/1=2', $shape->factory('game'));
		$this->assertSame('', $shape->factory('other'));
	}

	public function testPlayersTheWidestMachineBoots(): void {
		$shape = $this->shape("cabinet\tUpright\tlayout=upright\n", ShapeMachine::element());
		$this->assertSame(4, $shape->players('game'));
		$this->assertNull($shape->players('other'));
	}

	public function testAWiderSettingInAnotherLayoutIsLeft(): void {
		$document = new \DOMDocument();
		$document->loadXML(<<<'XML'
			<machine name="game">
				<dipswitch name="Cabinet" tag="DSW" mask="3">
					<dipvalue name="2 Player Upright" value="0" default="yes"/>
					<dipvalue name="4 Player Cocktail" value="1"/>
					<dipvalue name="4 Player Upright" value="2"/>
				</dipswitch>
			</machine>
			XML);
		$lines = "cabinet\t2 Player Upright\tlayout=upright ps=2\ncabinet\t4 Player Cocktail\tlayout=cocktail ps=4\ncabinet\t4 Player Upright\tlayout=upright ps=4\n";
		$this->assertSame(':DSW/3=2', $this->shape($lines, $document->documentElement)->lua('game'));
		$this->assertSame('', $this->shape(str_replace("\ncabinet\t4 Player Upright\tlayout=upright ps=4", '', $lines), $document->documentElement)->lua('game'));
	}
}
