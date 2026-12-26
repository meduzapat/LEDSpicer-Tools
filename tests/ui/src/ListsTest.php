<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ListsTest extends TestCase {

	use TempDirectory;

	public function testSaveDropsDuplicatesAndKeepsOrder(): void {
		$lists = new Lists($this->temp);
		$lists->save('needs-setup_0289', ['b', 'a', 'b', '1942']);
		$this->assertSame(['b', 'a', '1942'], $lists->get('needs-setup_0289'));
		$this->assertSame(['needs-setup_0289' => 3], $lists->all());
		$lists->delete('needs-setup_0289');
		$this->assertSame([], $lists->all());
	}

	public function testOutcomeListsArePickedNotSaved(): void {
		$made  = 0;
		$lists = new Lists($this->temp, function () use (&$made): array {
			$made++;
			return ['Result error:timeout' => ['robby']];
		});
		$lists->save('picks', ['mk']);
		$this->assertSame(['picks' => 1], $lists->all());
		$this->assertSame(['picks' => 1, 'Result error:timeout' => 1], $lists->picker());
		$this->assertSame(['robby'], $lists->get('Result error:timeout'));
		$this->assertSame(['List picks', 'Result error:timeout'], [Lists::label('picks'), Lists::label('Result error:timeout')]);
		$this->assertSame(1, $made);
		$this->expectException(\InvalidArgumentException::class);
		$lists->save('Result error:timeout', ['mk']);
	}

	public function testNameCannotLeaveTheDirectory(): void {
		$this->expectException(\InvalidArgumentException::class);
		(new Lists($this->temp))->save('../x', ['a']);
	}

	public function testUnknownListFails(): void {
		$this->expectException(\InvalidArgumentException::class);
		(new Lists($this->temp))->get('../settings');
	}

	public function testFamilyMatchesNameParentSourceOrBios(): void {
		$row = fn(string $name, string $source, string $parent, string $bios): array
			=> [$name, $source, $parent, $parent, $bios, 'good', '2', '2', '0', '0', '0', '1', 'joy', ''];
		Tsv::write("$this->temp/index.tsv", Machine::FIELDS, [
			$row('sf2', 'capcom/cps1.cpp', '', ''),
			$row('sf2ce', 'capcom/cps1.cpp', 'sf2', ''),
			$row('mslug', 'neogeo/neogeo.cpp', '', 'neogeo'),
		]);
		$this->assertSame(['sf2', 'sf2ce'], Lists::family("$this->temp/index.tsv", 'sf2'));
		$this->assertSame(['sf2', 'sf2ce'], Lists::family("$this->temp/index.tsv", 'capcom/cps1.cpp'));
		$this->assertSame(['mslug'], Lists::family("$this->temp/index.tsv", 'neogeo'));
	}

	public function testMarkAddsOnceAndRemoves(): void {
		$lists = new Lists($this->temp);
		$lists->mark(Lists::DEPLOY, ['kod', 'mk'], true);
		$lists->mark(Lists::DEPLOY, ['mk', 'robby'], true);
		$this->assertSame(['kod', 'mk', 'robby'], $lists->get(Lists::DEPLOY));
		$lists->mark(Lists::DEPLOY, ['mk'], false);
		$this->assertSame(['kod', 'robby'], $lists->get(Lists::DEPLOY));
	}

	public function testParseSkipsCommentsAndSplitsOnSpacesCommasAndLines(): void {
		$this->assertSame(['pacman', 'robby', '1942', 'galaga'], Lists::parse("# picks\npacman\nrobby  # free\n1942, galaga\n\n"));
	}

	public function testCandidatesAreNamesWithinTwoEditsClosestFirst(): void {
		$machines = \LEDSpicerTools\MameCredits\Index::load(new \LEDSpicerTools\Common\Mame(__DIR__ . '/../../mocks/mame'), $this->temp);
		$this->assertSame('ok', Lists::candidates('ok2', $machines)[0]);
		$this->assertSame(['okclone'], Lists::candidates('okclon', $machines));
		$this->assertSame([], Lists::candidates('zzzzqqq', $machines));
	}
}
