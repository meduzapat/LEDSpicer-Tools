<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\PluginTests;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

/**
 * End to end through discover.php --plugin-test with the mock MAME first on PATH.
 */
final class PluginTesterTest extends TestCase {

	use TempDirectory {
		setUp as makeTemp;
	}

	private const DAT = <<<'DAT'
		ok:
		credits=:maincpu,program,10,1,bin
		profile=press_timer
		start1=START1,1
		start2=START2,1
		coinage=1/1|1/1

		okclone:
		credits=:maincpu,program,10,1,bin
		profile=press
		start1=START1,1
		start2=START2,1
		coinage=1/1|1/1

		crash:
		credits=:maincpu,program,10,1,bin
		profile=press
		start1=START1,1
		coinage=1/1

		DAT;

	protected function setUp(): void {
		$this->makeTemp();
		mkdir("$this->temp/plugins/coinop", 0777, true);
		file_put_contents("$this->temp/plugins/coinop/credits.dat", self::DAT);
	}

	/**
	 * @return array<string, array{by: string, result: string, outcomes: array<string, string>, notes: string}>
	 */
	private function test(string ...$args): array {
		$command = [PHP_BINARY, __DIR__ . '/../../../mame-credits/discover.php', '--plugin-test', '--data', $this->temp, '--timeout', '5', ...$args];
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, [
			...getenv(),
			'PATH'             => realpath(__DIR__ . '/../../mocks') . ':' . getenv('PATH'),
			'MOCK_PLUGINSPATH' => "/nowhere;$this->temp/plugins",
			'MOCK_NVRAM'       => "$this->temp/nvram",
			'MOCK_CFG'         => "$this->temp/cfg",
		]);
		stream_get_contents($pipes[1]);
		$this->assertSame(0, proc_close($process));
		return array_map(
			fn(array $row): array => array_intersect_key($row, array_flip(['by', 'result', 'outcomes', 'notes'])),
			(new PluginTests($this->tests()))->rows()
		);
	}

	private function tests(): string {
		return "$this->temp/results/mame_0999/plugin-tests.tsv";
	}

	public function testRecordsEverySetOfTheDat(): void {
		$rows = $this->test();
		$this->assertEqualsCanonicalizing(['ok', 'okclone'], array_keys($rows));
		$this->assertSame(
			['by' => 'auto', 'result' => 'pass', 'outcomes' => ['header' => 'pass', 'boot' => 'pass', 'coin1' => 'pass', 'coin2' => 'pass', 'start1' => 'pass', 'start2' => 'pass', 'timer' => 'pass'], 'notes' => ''],
			$rows['ok']
		);
		$this->assertSame('fail', $rows['okclone']['result']);
		$this->assertSame('no_rise', $rows['okclone']['outcomes']['coin1']);
		$this->assertStringStartsNotWith('not deployed', $rows['okclone']['notes']);
	}

	public function testPowerCycledSetsRunFromTheirBoot(): void {
		mkdir("$this->temp/results/mame_0999", 0777, true);
		$results = new Results("$this->temp/results/mame_0999/results.tsv");
		$results->add(['set' => 'okclone', 'status' => 'success', 'power_cycle' => 'yes']);
		$this->assertSame('pass', $this->test('--sets', 'okclone')['okclone']['result']);
	}

	public function testSeededSetWithoutDeploymentSaysSo(): void {
		mkdir("$this->temp/seeds/nvram/okclone", 0777, true);
		$this->assertStringStartsWith('not deployed; ', $this->test('--sets', 'okclone')['okclone']['notes']);
	}

	public function testPlaysTheDeployment(): void {
		// The mock credits okclone's coins once its NVRAM exists: here, the cabinet's.
		mkdir("$this->temp/nvram/okclone", 0777, true);
		$this->assertSame('pass', $this->test('--sets', 'okclone')['okclone']['result']);
		$this->assertDirectoryExists("$this->temp/nvram/okclone");
	}

	public function testEvidenceStaysForFailuresAndErrorsOnly(): void {
		$this->test();
		$evidence = "$this->temp/results/mame_0999/plugin-tests";
		$this->assertFileExists("$evidence/okclone/events");
		$this->assertFileExists("$evidence/crash/mame.log");
		$this->assertDirectoryDoesNotExist("$evidence/ok");
	}

	public function testPassedSetsAreKeptUnlessForcedFailedOnesRunAgain(): void {
		$tests = new PluginTests($this->tests());
		$tests->put('ok', 'auto', ['header' => 'pass'], 'kept');
		$tests->put('okclone', 'auto', ['header' => 'wrong_players'], 'again');
		$rows = $this->test();
		$this->assertSame('kept', $rows['ok']['notes']);
		$this->assertNotSame('again', $rows['okclone']['notes']);
		$this->assertSame('', $this->test('--force')['ok']['notes']);
	}

	public function testHandTestsAreKeptUnlessForced(): void {
		(new PluginTests($this->tests()))->put('ok', 'hand', ['header' => 'pass'], 'by hand');
		$this->assertSame('hand', $this->test('--sets', 'ok')['ok']['by']);
		$this->assertSame('auto', $this->test('--sets', 'ok', '--force')['ok']['by']);
	}

	public function testRunsOnItsOwn(): void {
		$process = proc_open([PHP_BINARY, __DIR__ . '/../../../mame-credits/discover.php', '--plugin-test', '--verify'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
		$this->assertStringContainsString('--plugin-test runs on its own', stream_get_contents($pipes[1]));
		$this->assertNotSame(0, proc_close($process));
	}
}
