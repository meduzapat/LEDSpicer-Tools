<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\MameCredits\Index;
use PHPUnit\Framework\TestCase;

final class PrunerTest extends TestCase {

	private string $temp;

	protected function setUp(): void {
		$this->temp = sys_get_temp_dir() . '/pruner-' . getmypid();
		mkdir($this->temp);
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->temp));
	}

	private function machines(): array {
		return Index::load(new Mame(__DIR__ . '/../../mocks/mame'), $this->temp);
	}

	public function testFamiliesHoldParentsWithClonesInTheList(): void {
		$this->assertSame(['ok' => ['okclone', 'ok']], Pruner::families(['okclone', 'ok', 'broken', 'gone'], $this->machines()));
	}

	public function testKeepPicksDropsTheOtherMembersOfFamiliesThePicksReach(): void {
		$this->assertSame(['okclone', 'broken', 'gone'], Pruner::keepPicks(['ok', 'okclone', 'broken', 'gone'], ['okclone'], $this->machines()));
		$this->assertSame(['ok', 'okclone', 'broken'], Pruner::keepPicks(['ok', 'okclone', 'broken'], ['gone'], $this->machines()));
	}

	public function testPreviewTakesTheFirstSnapThenTitle(): void {
		mkdir("$this->temp/snap");
		mkdir("$this->temp/titles");
		touch("$this->temp/titles/ok.png");
		$sources = ['snap' => ["$this->temp/snap"], 'titles' => ["$this->temp/titles"]];
		$this->assertSame("$this->temp/titles/ok.png", Pruner::preview('ok', $sources));
		touch("$this->temp/snap/ok.jpg");
		$this->assertSame("$this->temp/snap/ok.jpg", Pruner::preview('ok', $sources));
		$this->assertNull(Pruner::preview('broken', $sources));
	}
}
