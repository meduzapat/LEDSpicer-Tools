<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ResultsTest extends TestCase {

	use TempDirectory;

	public function testRowsSurviveWithoutSave(): void {
		$results = new Results("$this->temp/r.tsv");
		$results->add(['set' => 'b', 'status' => 'found', 'reason' => 'x']);
		$results = new Results("$this->temp/r.tsv");
		$this->assertSame('found', $results->row('b')['status']);
		$this->assertNull($results->row('c'));
	}

	public function testSaveSortsAndKeepsLatestRow(): void {
		$results = new Results("$this->temp/r.tsv");
		$results->add(['set' => 'b', 'status' => 'error', 'reason' => 'timeout']);
		$results->add(['set' => 'a', 'status' => 'skipped', 'reason' => 'bios']);
		$results->add(['set' => 'b', 'status' => 'found', 'reason' => 'boot_only']);
		$results->add(['set' => 'c', 'status' => 'success', 'verified' => 'yes']);
		$results->add(['set' => 'd', 'status' => 'success']);
		$results->save();
		$rows = Tsv::read("$this->temp/r.tsv", Results::COLUMNS);
		$this->assertSame(['a', 'b', 'c', 'd'], array_column($rows, 0));
		$this->assertSame(
			['found:boot_only' => 1, 'skipped:bios' => 1, 'success:' => 2, 'verified:' => 1, 'verified:yes' => 1],
			(new Results("$this->temp/r.tsv"))->summary()
		);
	}

	public function testRowsAreDatedAndOldFilesGetTheColumn(): void {
		$old = array_slice(Results::COLUMNS, 0, -1);
		Tsv::write("$this->temp/r.tsv", $old, [[...array_fill_keys($old, ''), 'set' => 'a', 'status' => 'success']]);
		$this->assertSame('', Results::read("$this->temp/r.tsv")['a']['date']);
		$results = new Results("$this->temp/r.tsv");
		$results->add(['set' => 'b', 'status' => 'found']);
		$rows = Results::read("$this->temp/r.tsv");
		$this->assertSame(['', 1], [$rows['a']['date'], preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $rows['b']['date'])]);
	}

	public function testUnknownColumnFails(): void {
		$this->expectException(\UnexpectedValueException::class);
		(new Results("$this->temp/r.tsv"))->add(['set' => 'a', 'colour' => 'red']);
	}
}
