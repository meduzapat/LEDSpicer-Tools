<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase {

	protected function setUp(): void {
		$_SERVER['REQUEST_URI'] = '/results?status=found%3Ano_spend&page=2';
		$_GET                   = ['status' => 'found:no_spend', 'page' => '2'];
	}

	public function testSetLinkCarriesTheWayBack(): void {
		$this->assertSame('/set?set=1942&from=%2Fresults%3Fstatus%3Dfound%253Ano_spend%26page%3D2', View::set('1942'));
	}

	public function testHereChangesAndDropsQueryValues(): void {
		$this->assertSame('/results?status=found%3Ano_spend&sort=-set', View::here(['sort' => '-set', 'page' => null]));
	}

	public function testBackNamesThePageOrTheSet(): void {
		$this->assertSame('Back to Prepare', View::back('/seeds?tab=queue'));
		$this->assertSame('Back to mk', View::back('/set?set=mk&from=%2Fresults'));
	}

	public function testFromTakesPagesOfThisInterfaceOnly(): void {
		$_GET['from'] = '/results?page=2';
		$this->assertSame('/results?page=2', View::from());
		$_GET['from'] = '//elsewhere.example/';
		$this->expectException(\InvalidArgumentException::class);
		View::from();
	}

	public function testPagerLinksAroundThePage(): void {
		$this->assertSame('', View::pager(View::$rows, 1));
		$pager = View::pager(View::$rows * 3, 2);
		$this->assertStringContainsString('Page 2 of 3', $pager);
		$this->assertStringContainsString('page=1">Previous', $pager);
		$this->assertStringContainsString('page=3">Next', $pager);
	}

	public function testPageKeepsNumericKeys(): void {
		$rows = array_fill_keys(range(1, View::$rows + 1), 'x');
		$this->assertSame([View::$rows + 1 => 'x'], View::page($rows, 2));
	}
}
