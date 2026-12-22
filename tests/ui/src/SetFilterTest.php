<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\MameCredits\Index;
use PHPUnit\Framework\TestCase;

final class SetFilterTest extends TestCase {

	private const KNOWN = ['year' => '198?', 'manufacturer' => 'Namco', 'category' => 'Shooter / Gallery'];

	private string $temp;

	protected function setUp(): void {
		$this->temp = sys_get_temp_dir() . '/setfilter-' . getmypid();
		mkdir($this->temp);
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->temp));
	}

	public function testRomSetKeepsPresentRunnableUnignoredMachinesAndClonesOfPresentParents(): void {
		$machines = Index::load(new Mame(__DIR__ . '/../../mocks/mame'), $this->temp);
		file_put_contents("$this->temp/ignore.txt", "broken bad\n");
		$sets = SetFilter::romSet($machines, ['ok' => true, 'abios' => true, 'adevice' => true, 'broken' => true], new Rules(["$this->temp/ignore.txt"], false, '0.264'));
		$this->assertSame(['ok', 'okclone'], $sets);
	}

	public function testEveryFilterOnItsOwn(): void {
		$machine = Index::load(new Mame(__DIR__ . '/../../mocks/mame'), $this->temp)['ok'];
		$passes  = fn(array $request, array $listed = []): bool => (new SetFilter($request))->passes($machine, self::KNOWN, $listed, 'ok');
		$this->assertTrue($passes([]));
		$this->assertTrue($passes(['category' => 'Shooter']));
		$this->assertFalse($passes(['category' => 'Gallery']));
		$this->assertTrue($passes(['from' => '1989', 'to' => '1989']));
		$this->assertFalse($passes(['from' => '1990']));
		$this->assertFalse($passes(['to' => '1979']));
		$this->assertTrue($passes(['manufacturer' => 'namco']));
		$this->assertTrue($passes(['driver' => 'imperfect']));
		$this->assertFalse($passes(['driver' => 'good']));
		$this->assertTrue($passes(['list' => 'mine'], ['ok' => true]));
		$this->assertFalse($passes(['list' => 'mine', 'list_mode' => 'out'], ['ok' => true]));
	}

	public function testASetThisVersionLacksPassesOnlyTheListFilter(): void {
		$none = ['year' => '', 'manufacturer' => '', 'category' => ''];
		$this->assertTrue((new SetFilter(['list' => 'mine']))->passes(null, $none, ['gone' => true], 'gone'));
		$this->assertFalse((new SetFilter(['driver' => 'preliminary']))->passes(null, $none, [], 'gone'));
	}
}
