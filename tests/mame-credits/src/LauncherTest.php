<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

/**
 * End to end through discover.php with the mock MAME first on PATH.
 */
final class LauncherTest extends TestCase {

	use TempDirectory;

	/// The last discover.php run's output.
	private string $output;

	private function path(): string {
		return "$this->temp/results/mame_0999/results.tsv";
	}

	private function discover(string ...$args): array {
		$command = [PHP_BINARY, __DIR__ . '/../../../mame-credits/discover.php', '--data', $this->temp, '--timeout', '1', ...$args];
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, [
			...getenv(),
			'PATH' => realpath(__DIR__ . '/../../mocks') . ':' . getenv('PATH'),
		]);
		$this->output = stream_get_contents($pipes[1]);
		$this->assertSame(0, proc_close($process));
		$rows = [];
		foreach (Tsv::read($this->path(), Results::COLUMNS) as $row)
			$rows[$row[0]] = "$row[1]:$row[2]";
		return $rows;
	}

	public function testRunsAndClassifiesEverySet(): void {
		$this->assertSame([
			'crash'    => 'error:fatal',
			'deaf'     => 'found:needs_setup',
			'hang'     => 'error:timeout',
			'jumper'   => 'found:needs_setup',
			'missing'  => 'error:missing_files',
			'noresult' => 'error:timeout',
			'nvinit'   => 'found:boot_only',
			'nvok'     => 'success:',
			'ok'       => 'success:',
			'okclone'  => 'success:',
			'seeded'   => 'found:needs_setup',
		], $this->discover());
		$this->assertFileExists("$this->temp/results/mame_0999/logs/crash.log");
	}

	public function testNowSkippedSetsLeaveTheResults(): void {
		$this->discover('--sets', 'ok');
		$rows = Results::read($this->path());
		Tsv::write($this->path(), Results::COLUMNS, [...$rows, 'poker' => [...$rows['ok'], 'set' => 'poker']]);
		$this->assertSame(['ok' => 'success:'], $this->discover('--sets', 'ok,poker'));
	}

	public function testSetsThisVersionLacksAreSkipped(): void {
		$this->assertSame(['ok' => 'success:'], $this->discover('--sets', 'ok,paraca'));
	}

	public function testDatLeavesOutNowSkippedSets(): void {
		$this->discover('--sets', 'ok');
		$rows = Results::read($this->path());
		$ok   = [...$rows['ok'], 'verified' => 'yes'];
		Tsv::write($this->path(), Results::COLUMNS, ['ok' => $ok, 'poker' => [...$ok, 'set' => 'poker']]);
		$this->discover('--dat');
		$dat = file_get_contents("$this->temp/results/mame_0999/credits.dat");
		$this->assertStringContainsString("\nok:\n", $dat);
		$this->assertStringNotContainsString('poker', $dat);
	}

	public function testPresentKeepsSetsAndClonesFoundInRompath(): void {
		$this->assertSame(
			['crash' => 'error:fatal', 'hang' => 'error:timeout', 'ok' => 'success:', 'okclone' => 'success:'],
			$this->discover('--present')
		);
	}

	/**
	 * @param array<string, string> $values columns to set in a stored row
	 */
	private function edit(string $set, array $values): void {
		$rows = Results::read($this->path());
		$rows[$set] = [...$rows[$set], ...$values];
		Tsv::write($this->path(), Results::COLUMNS, $rows);
	}

	private function column(string $set, string $column): string {
		return Results::read($this->path())[$set][$column];
	}

	public function testResumeSkipsKnownSets(): void {
		$this->discover('--sets', 'ok');
		$this->edit('ok', ['reason' => 'kept']);
		$this->assertSame(['ok' => 'success:kept', 'okclone' => 'success:'], $this->discover('--sets', 'ok,okclone'));
	}

	public function testRetryErrorsRunsOnlyFailedSets(): void {
		$this->discover('--sets', 'ok,missing');
		$this->edit('ok', ['reason' => 'kept']);
		$this->edit('missing', ['reason' => 'stale']);
		$this->assertSame(['missing' => 'error:missing_files', 'ok' => 'success:kept'], $this->discover('--sets', 'ok,missing', '--retry-errors'));
	}

	public function testCloneWaitsForItsParentAndTakesItsHint(): void {
		$this->discover('--sets', 'ok,okclone', '--jobs', '2');
		$this->assertSame('search', $this->column('ok', 'method'));
		$this->assertSame('parent', $this->column('okclone', 'method'));
		$this->assertSame('ok', $this->column('okclone', 'family'));
	}

	public function testVerifyConfirmsTheStoredLocationOnly(): void {
		$this->discover('--sets', 'ok,okclone');
		$this->edit('okclone', ['address' => '99']);
		$this->discover('--verify');
		$this->assertSame('yes', $this->column('ok', 'verified'));
		$this->assertSame('no', $this->column('okclone', 'verified'));
		$this->assertSame('99', $this->column('okclone', 'address'));
		$this->assertStringStartsWith("verify: success: :maincpu,program,10,bin\n", file_get_contents("$this->temp/results/mame_0999/logs/okclone.log"));
	}

	public function testQueueLineCountsWhatIsLeftOut(): void {
		$this->discover('--sets', 'ok,okclone,missing');
		$this->edit('okclone', ['address' => '99']);
		$this->discover('--verify');
		$this->discover('--sets', 'ok,okclone,missing', '--verify');
		$this->assertStringStartsWith("Queue: 0 of 3 sets, left out: failed verify 1, not a success 1, verified 1\n", $this->output);
		$this->discover('--sets', 'ok,okclone,missing', '--retry-errors');
		$this->assertStringStartsWith("Queue: 1 of 3 sets, left out: has a result 2\n", $this->output);
	}

	public function testFailedHintBootsAgainWithoutHints(): void {
		$this->discover('--sets', 'ok');
		$this->edit('ok', ['address' => '99']);
		$this->discover('--sets', 'okclone');
		$this->assertSame('search', $this->column('okclone', 'method'));
		$this->assertSame('no', $this->column('okclone', 'power_cycle'));
	}

	public function testVerifyKeepsTheHintThroughAPowerCycle(): void {
		$this->discover('--sets', 'nvok');
		$this->discover('--verify');
		$this->assertSame('yes', $this->column('nvok', 'verified'));
	}

	public function testSeedSkipsThePowerCycle(): void {
		mkdir("$this->temp/seeds/nvram/nvok", 0755, true);
		$this->discover('--sets', 'nvok');
		$this->assertSame('success', $this->column('nvok', 'status'));
		$this->assertSame('no', $this->column('nvok', 'power_cycle'));
	}

	public function testPowerCycleStartsFromTheSeedAgain(): void {
		mkdir("$this->temp/seeds/nvram/seeded", 0755, true);
		$this->discover('--sets', 'seeded');
		$this->assertSame('success', $this->column('seeded', 'status'));
		$this->assertSame('yes', $this->column('seeded', 'power_cycle'));
	}

	public function testSeedCfgIsCopied(): void {
		mkdir("$this->temp/seeds/cfg", 0755, true);
		touch("$this->temp/seeds/cfg/jumper.cfg");
		$this->discover('--sets', 'jumper');
		$this->assertSame('success', $this->column('jumper', 'status'));
		$this->assertSame('no', $this->column('jumper', 'power_cycle'));
	}

	public function testVerifyAcceptsASettledAnyEncoding(): void {
		$this->discover('--sets', 'ok');
		$this->edit('ok', ['encoding' => 'any']);
		$this->discover('--verify');
		$this->assertSame('yes', $this->column('ok', 'verified'));
		$this->assertSame('any', $this->column('ok', 'encoding'));
	}

	public function testOwnResultThenHintsFileUnlessTheyFailedVerify(): void {
		$row = array_fill_keys(Results::COLUMNS, '');
		$row = [...$row, 'set' => 'ok', 'status' => 'success', 'cpu' => ':maincpu', 'space' => 'program', 'address' => '10', 'encoding' => 'bin'];
		Tsv::write("$this->temp/other.tsv", Results::COLUMNS, [$row]);
		$this->discover('--sets', 'ok', '--hints', "$this->temp/other.tsv");
		$this->assertSame('file', $this->column('ok', 'method'));
		$this->discover('--sets', 'ok', '--force', '--hints', "$this->temp/other.tsv");
		$this->assertSame('previous', $this->column('ok', 'method'));
		$this->edit('ok', ['verified' => 'no']);
		Tsv::write("$this->temp/other.tsv", Results::COLUMNS, [[...$row, 'verified' => 'no']]);
		$this->discover('--sets', 'ok', '--force', '--hints', "$this->temp/other.tsv");
		$this->assertSame('search', $this->column('ok', 'method'));
	}

	public function testPlayingRunsVerifiedSuccessesWithTheirOwnGame(): void {
		$this->discover('--sets', 'ok,okclone,deaf');
		$this->discover('--sets', 'ok', '--verify');
		$this->edit('ok', ['coins_per_credit' => '2/1|1/1', 'start_cost' => '1|2', 'start_field' => 'START1/P1_BUTTON1|START2']);
		$results = file_get_contents($this->path());
		$this->discover('--playing');
		$this->assertSame($results, file_get_contents($this->path()));
		$rows = Results::read("$this->temp/results/mame_0999/playing.tsv", Results::PLAYING);
		$this->assertSame(['ok'], array_keys($rows));
		$this->assertSame('2|4 START1|', $rows['ok']['ended']);
	}
}
