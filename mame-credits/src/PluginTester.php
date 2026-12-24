<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\CreditsDat;
use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\PluginTests;
use LEDSpicerTools\Common\Rules;

/**
 * --plugin-test: tests the coinop plugin on the sets of its credits.dat, in parallel through MAME with tester.lua,
 * and records each set's outcomes in plugin-tests.tsv as an auto test. A set runs once per player: tester.lua's
 * first run tests the coins and player 1, each other player starts from its own power up; a press_timer game has one
 * more run for its timer. Every run starts from a copy of the set's Deployment files (MAME's own NVRAM and CFG, the
 * cabinet's setup), which stay untouched. A set not deployed yet that the profiler power cycled (power_cycle=yes)
 * boots once first and every run starts from the NVRAM that boot saved. A failed set keeps its evidence (events,
 * MAME's log, the screens) in plugin-tests/<set>/.
 */
final class PluginTester {

	/// Seconds between process polls.
	private const POLL_INTERVAL = 0.1;

	private bool $interrupted = false;

	private readonly Seeds $deployment;

	private Seeds $discovery;

	private readonly PluginTests $tests;

	/** @var array<string, true> sets the profiler power cycled. */
	private readonly array $powerCycled;

	private readonly string
		$resultsDir,
		$tempRoot,
		$dat;

	public function __construct(
		private readonly Options $options,
		private readonly Mame $mame,
		private readonly string $script,
		private readonly Rules $ignore,
		private readonly Tuning $tuning,
	) {
		$this->resultsDir = "{$options->data}/results/{$mame->folder}";
		$this->tempRoot   = sys_get_temp_dir() . '/mame-credits-' . getmypid();
		$this->deployment = new Seeds($mame->nvram, $mame->cfg);
		$this->tests      = new PluginTests("$this->resultsDir/plugin-tests.tsv");
		// The plugin's own data: MAME loads the plugin from the first plugins path holding it.
		$plugin           = current(array_filter(explode(';', $mame->pluginspath), fn(string $path): bool => is_dir("$path/coinop")))
			?: throw new \RuntimeException("No coinop plugin in the plugins path: $mame->pluginspath (relative paths are from the current directory: run from the MAME directory)");
		$this->dat        = "$plugin/coinop/credits.dat";
		// The dat may come from elsewhere: no profiler results, no power cycles.
		$results = "$this->resultsDir/results.tsv";
		$this->powerCycled = array_fill_keys(array_keys(array_filter(
			is_file($results) ? Results::read($results) : [],
			fn(array $row): bool => $row['power_cycle'] === 'yes'
		)), true);
	}

	/**
	 * @return int process exit code.
	 */
	public function run(): int {
		$begin = microtime(true);
		if (!is_file($this->dat))
			throw new \RuntimeException("No credits.dat in the coinop plugin: $this->dat");
		$cache = "{$this->options->data}/cache/{$this->mame->folder}";
		if (!is_dir($cache))
			mkdir($cache, 0755, true);
		$machines        = Index::load($this->mame, $cache);
		$this->discovery = new Seeds("{$this->options->data}/seeds/nvram", "{$this->options->data}/seeds/cfg", $machines);
		[$queue, $counts] = $this->queue($machines);
		echo Launcher::queueLine(count($queue), $counts);

		mkdir($this->tempRoot, 0755, true);
		pcntl_async_signals(true);
		foreach ([SIGINT, SIGTERM] as $signal)
			pcntl_signal($signal, fn() => $this->interrupted = true);
		$this->runQueue($queue, $counts);
		rmdir($this->tempRoot);

		ksort($counts);
		foreach ($counts as $key => $count)
			printf("%8d  %s\n", $count, $key);
		printf("Elapsed %.1fs%s\n", microtime(true) - $begin, $this->interrupted ? ', interrupted' : '');
		return $this->interrupted ? 130 : 0;
	}

	/**
	 * The requested sets of the plugin's dat to test, and the count of those kept: tested by hand or passed (unless
	 * --force; failed sets are tested again), skipped or ignored like the profiler does.
	 *
	 * @param array<string, Machine> $machines
	 * @return array{Machine[], array<string, int>}
	 */
	private function queue(array $machines): array {
		$tested = $this->tests->rows();
		$queue  = $counts = [];
		$inDat  = array_flip(CreditsDat::sets($this->dat));
		foreach (Launcher::select($this->options, $this->mame, $machines) as $machine) {
			if (!isset($inDat[$machine->name]))
				continue;
			$reason = $machine->skipReason($this->options->status) ?? $this->ignore->lookup(...$machine->ruleKeys())['cause'] ?? null;
			$test = $tested[$machine->name] ?? null;
			if ($reason === null && $test !== null && !$this->options->force)
				$reason = match (true) {
					$test['by'] === 'hand'     => 'hand',
					$test['result'] === 'pass' => 'passed',
					default                    => null,
				};
			if ($reason === null)
				$queue[] = $machine;
			else
				$counts["kept:$reason"] = ($counts["kept:$reason"] ?? 0) + 1;
		}
		return [$queue, $counts];
	}

	/**
	 * @param Machine[] $queue
	 * @param array<string, int> $counts
	 */
	private function runQueue(array $queue, array &$counts): void {
		$total   = count($queue);
		$done    = 0;
		$running = [];
		while (($queue && !$this->interrupted) || $running) {
			while (!$this->interrupted && count($running) < $this->options->jobs && $queue) {
				$machine   = array_shift($queue);
				$runs      = $this->runs($machine, '1');
				$running[] = [...$this->start($machine, $runs[0], $runs), microtime(true)];
			}
			usleep((int) (self::POLL_INTERVAL * 1e6));
			foreach ($running as $index => [$job, $runs, $began]) {
				if ($this->interrupted)
					$job->kill();
				$row = $job->poll();
				if ($row === null)
					continue;
				unset($running[$index]);
				// Interrupted sets are tested again next time.
				if ($this->interrupted) {
					Seeds::remove($job->tempDir);
					continue;
				}
				if ($row['status'] === 'done') {
					// The players are known after the first player's run.
					if ($row['run'] === '1')
						$runs = $this->runs($job->machine, $row['players']);
					$next = $runs[array_search($row['run'], $runs, true) + 1] ?? null;
					if ($next !== null) {
						$running[] = [...$this->start($job->machine, $next, $runs), $began];
						continue;
					}
				}
				$key          = $this->finish($job, $row);
				$counts[$key] = ($counts[$key] ?? 0) + 1;
				printf("[%d/%d] %s %s %.1fs\n", ++$done, $total, $job->machine->name, $key, microtime(true) - $began);
				Seeds::remove($job->tempDir);
			}
		}
	}

	/**
	 * The set's runs: "boot" for a power cycled set not deployed yet, one per player of the header ("1,2"), then "timer" for a
	 * press_timer game.
	 *
	 * @return string[]
	 */
	private function runs(Machine $machine, string $players): array {
		return [
			...(isset($this->powerCycled[$machine->name]) && !$this->deployment->has($machine) ? ['boot'] : []),
			...explode(',', $players),
			...($this->profile($machine) === 'press_timer' ? ['timer'] : []),
		];
	}

	private function profile(Machine $machine): string {
		return CreditsDat::entry($this->dat, $machine->name)['profile'];
	}

	/**
	 * Runs one of the set's tests ("boot", a player's number, or "timer") from a fresh copy of its Deployment files, or
	 * of what its boot saved, on a port of its own.
	 *
	 * @param string[] $runs all of the set's, known after the first player's.
	 * @return array{Job, string[]}
	 */
	private function start(Machine $machine, string $run, array $runs): array {
		$tempDir = "$this->tempRoot/{$machine->name}";
		$booted  = "$tempDir/booted";
		if ($run === $runs[0]) {
			mkdir("$tempDir/home/coinop", 0700, true);
		}
		elseif ($runs[0] === 'boot' && !is_dir($booted)) {
			mkdir($booted);
			foreach (['nvram', 'cfg'] as $saved)
				if (is_dir("$tempDir/$saved"))
					rename("$tempDir/$saved", "$booted/$saved");
		}
		foreach (['nvram', 'cfg', 'result'] as $stale)
			if (file_exists("$tempDir/$stale"))
				Seeds::remove("$tempDir/$stale");
		if (is_dir($booted)) {
			foreach (array_diff(scandir($booted), ['.', '..']) as $saved)
				Seeds::copy("$booted/$saved", "$tempDir/$saved");
		}
		else {
			$this->deployment->place($machine, "$tempDir/nvram", "$tempDir/cfg");
		}
		$port = self::freePort();
		file_put_contents("$tempDir/home/coinop/plugin.cfg", json_encode(['port' => $port]));
		[$seconds, $timeout] = $this->tuning->limits($machine, $this->options->seconds, $this->options->timeout);
		$plugin = ['-plugins', '-plugin', 'coinop', '-pluginspath', $this->mame->pluginspath, '-homepath', "$tempDir/home"];
		return [new Job(
			$machine,
			$tempDir,
			Job::command($this->mame, $machine, $tempDir, $this->script, $seconds, [...$plugin, ...$this->tuning->arguments($machine), ...$this->options->extra]),
			[
				'MAMECREDITS_PORT'    => (string) $port,
				'MAMECREDITS_RUN'     => $run,
				'MAMECREDITS_PROFILE' => $this->profile($machine),
				'MAMECREDITS_EVENTS'  => "$tempDir/events",
				'MAMECREDITS_TUNING'  => $this->tuning->lua($machine),
			],
			['set' => $machine->name, 'status' => '', 'reason' => '', 'players' => '', 'run' => $run],
			$timeout
		), $runs];
	}

	/**
	 * Records the set's test from its runs; a run that failed (MAME error, time cap, no plugin) records nothing.
	 * The evidence stays for failed and errored sets only.
	 *
	 * @param array<string, string> $row the last run's.
	 * @return string the outcome: pass, fail or error:<reason>.
	 */
	private function finish(Job $job, array $row): string {
		$set      = $job->machine->name;
		$evidence = "$this->resultsDir/plugin-tests/$set";
		if (is_dir($evidence))
			Seeds::remove($evidence);
		if ($row['status'] === 'done') {
			[$outcomes, $notes] = PluginJudge::judge(file_get_contents("$job->tempDir/events"), CreditsDat::entry($this->dat, $set), $job->machine);
			$passed = !array_diff($outcomes, ['pass']);
			// A set with a seed (a first-boot setup) but no Deployment files waits for its setup and fails everything.
			if (!$passed && $this->discovery->has($job->machine) && !$this->deployment->has($job->machine))
				$notes = trim("not deployed; $notes", '; ');
			$this->tests->put($set, 'auto', $outcomes, $notes);
			if ($passed)
				return 'pass';
			$key = 'fail';
		}
		else {
			$key = "error:{$row['reason']}";
		}
		mkdir($evidence, 0755, true);
		foreach (['events', 'mame.log'] as $file)
			if (is_file("$job->tempDir/$file"))
				copy("$job->tempDir/$file", "$evidence/$file");
		foreach (glob("$job->tempDir/snapshot/$set/*.png") as $screen)
			copy($screen, "$evidence/" . basename($screen));
		return $key;
	}

	/**
	 * A port nobody listens on, for one plugin: parallel MAMEs each need their own.
	 */
	private static function freePort(): int {
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		$port   = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
		fclose($socket);
		return $port;
	}
}
