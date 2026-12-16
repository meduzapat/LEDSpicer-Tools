<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase {

	public function testValuesAndReportPath(): void {
		$options = new Options(['--listxml', 'lx.xml', '--catver', 'c.ini', '--nplayers', 'n.ini', '--out', 'out/gd.xml']);
		$this->assertSame(['', 'lx.xml', 'c.ini', 'n.ini'], [$options->mame, $options->listXml, $options->catver, $options->nplayers]);
		$this->assertSame('out/gd-report.tsv', $options->report());
		$this->assertSame('./gameData-report.tsv', (new Options(['--mame', 'mame']))->report());
	}

	public static function invalid(): array {
		return [
			[['--catver', 'c.ini']],
			[['--mame', 'mame', '--listxml', 'lx.xml', '--catver', 'c.ini']],
			[['--mame', 'mame', '--catver', 'c.ini']],
			[['--mame', 'mame', '--nplayers', 'n.ini']],
			[['--listxml', 'lx.xml']],
			[['--mame']],
			[['--nope']],
		];
	}

	#[DataProvider('invalid')]
	public function testInvalidArgumentsFail(array $args): void {
		$this->expectException(\InvalidArgumentException::class);
		new Options($args);
	}

	public function testHelpNeedsNothingElse(): void {
		$this->assertTrue((new Options(['--help']))->help);
	}
}
