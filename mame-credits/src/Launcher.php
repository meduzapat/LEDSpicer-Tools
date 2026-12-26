<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\GameDataFile;
use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;

/**
 * Selects sets, runs them in parallel through MAME and records every outcome: the credit search into results.tsv, or
 * with --playing the play/attract byte of its verified successes into playing.tsv.
 */
final class Launcher {

	/// Seconds between process polls.
	private const POLL_INTERVAL = 0.1;

	/// Reasons that run a set once more after a power cycle; also when coins went in but no credit was spent:
	/// coins during boot may have confused the search.
	private const POWER_CYCLE = ['no_reaction', 'no_spend', 'no_start'];

	/// Failures of the widest machine that the factory shape may not have (footchmp's 4 slots: the coin joins the player).
	private const FACTORY = ['no_spend', 'no_start', 'coinage_mismatch', 'implausible'];

	/// Columns that place every player's counter: a verify run finds each at the stored place.
	private const PLACE = ['cpu' => true, 'space' => true, 'address' => true];

	private bool $interrupted = false;

	private Hints $hints;

	private MaxShape $shape;

	private Seeds $seeds;

	private string
		$resultsDir,
		$tempRoot;

	public function __construct(
		private readonly Options $options,
		private readonly Mame $mame,
		private readonly string $script,
		private readonly Overrides $overrides,
		private readonly Rules $ignore,
		private readonly Tuning $tuning,
	) {
		$this->resultsDir = "{$options->data}/results/{$mame->folder}";
		$this->tempRoot   = sys_get_temp_dir() . '/mame-credits-' . getmypid();
	}

	/**
	 * @return int process exit code.
	 */
	public function run(): int {
		$begin = microtime(true);
		$cache = "{$this->options->data}/cache/{$this->mame->folder}";
		foreach ([$cache, "$this->resultsDir/logs"] as $directory) {
			if (!is_dir($directory))
				mkdir($directory, 0755, true);
		}

		$machines = Index::load($this->mame, $cache);
		$results  = new Results("$this->resultsDir/results.tsv");
		$written  = $this->options->playing ? new Results("$this->resultsDir/playing.tsv", Results::PLAYING) : $results;
		// Skipped sets are counted, not stored: their reason comes from the index on every run.
		// Keys of numeric set names ("1942") are integers: names come from the rows.
		foreach ($written->rows() as $row) {
			if ($this->skipReason($machines[$row['set']]) !== null)
				$written->remove($row['set']);
		}
		if ($this->options->dat) {
			// Overrides edited after a set's last run apply without running it again.
			$rows = array_map(fn(array $row): array => $this->overrides->apply($row, $machines[$row['set']]), $results->rows());
			$players = $this->options->gameData === null ? [] : GameDataFile::players($this->options->gameData);
			$playing = is_file("$this->resultsDir/playing.tsv") ? Results::read("$this->resultsDir/playing.tsv", Results::PLAYING) : [];
			Dat::write("$this->resultsDir/credits.dat", $rows, $machines, $this->mame->build, $players, $playing);
			echo "$this->resultsDir/credits.dat\n";
			return 0;
		}
		$this->hints = new Hints($machines, $this->options->hints, $results);
		$this->seeds = new Seeds("{$this->options->data}/seeds/nvram", "{$this->options->data}/seeds/cfg", $machines);
		$this->shape = new MaxShape(ShapeDip::read("$cache/shapes.tsv"), new ShapeMap(dirname(__DIR__, 2) . '/gamedata/config/shapes.txt'));
		[$queue, $skipped, $left] = $this->queue($machines, $results, $written);
		echo self::queueLine(count($queue), [...$skipped, ...$left]);

		mkdir($this->tempRoot, 0755, true);
		pcntl_async_signals(true);
		foreach ([SIGINT, SIGTERM] as $signal)
			pcntl_signal($signal, fn() => $this->interrupted = true);

		$this->runQueue($queue, $results, $written);
		$written->save();
		rmdir($this->tempRoot);

		$summary = [...$written->summary(), ...$skipped];
		ksort($summary);
		foreach ($summary as $key => $count)
			printf("%8d  %s\n", $count, $key);
		printf("Elapsed %.1fs%s\n", microtime(true) - $begin, $this->interrupted ? ', interrupted' : '');
		return $this->interrupted ? 130 : 0;
	}

	/**
	 * Requested sets to run, parents first (their results become their clones' hints), the count of skipped ones
	 * per "skipped:reason" and of the others left out per reason.
	 *
	 * @param array<string, Machine> $machines
	 * @param Results $written the file the run writes: $results, or the playing pass's.
	 * @return array{Machine[], array<string, int>, array<string, int>}
	 */
	private function queue(array $machines, Results $results, Results $written): array {
		$queue   = [];
		$skipped = [];
		$left    = [];
		foreach (self::select($this->options, $this->mame, $machines) as $machine) {
			$reason = $this->skipReason($machine);
			if ($reason !== null) {
				$key           = Status::Skipped->value . ":$reason";
				$skipped[$key] = ($skipped[$key] ?? 0) + 1;
			}
			elseif (($why = $this->leftOut($results->row($machine->name), $written->row($machine->name))) !== null) {
				$left[$why] = ($left[$why] ?? 0) + 1;
			}
			else {
				$queue[] = $machine;
			}
		}
		usort($queue, fn(Machine $a, Machine $b): int => ($a->cloneof !== '') <=> ($b->cloneof !== ''));
		return [$queue, $skipped, $left];
	}

	private function skipReason(Machine $machine): ?string {
		return $machine->skipReason($this->options->status) ?? $this->ignore->lookup(...$machine->ruleKeys())['cause'] ?? null;
	}

	/**
	 * Why a set does not run, by its credit result and the run's own previous one (null: never run); null when it
	 * runs. --verify runs unverified successes only, --playing verified ones only.
	 *
	 * @param array<string, string>|null $credits
	 * @param array<string, string>|null $previous
	 */
	private function leftOut(?array $credits, ?array $previous): ?string {
		$success = $credits !== null && $credits['status'] === Status::Success->value;
		if ($this->options->verify)
			return !$success ? 'not a success' : match ($credits['verified']) {
				'yes'   => 'verified',
				'no'    => 'failed verify',
				default => null,
			};
		if ($this->options->playing && !($success && $credits['verified'] === 'yes'))
			return 'not verified';
		return $previous === null
			|| $this->options->force
			|| ($this->options->retryErrors && $previous['status'] === Status::Error->value)
			? null : 'has a result';
	}

	/**
	 * The line a run starts with: the sets it runs out of those requested, and why the others do not.
	 *
	 * @param array<string, int> $left count per reason.
	 */
	public static function queueLine(int $queued, array $left): string {
		ksort($left);
		$reasons = array_map(fn(string $reason, int $count): string => "$reason $count", array_keys($left), $left);
		return sprintf("Queue: %d of %d sets%s\n", $queued, $queued + array_sum($left), $reasons ? ', left out: ' . implode(', ', $reasons) : '');
	}

	/**
	 * Requested machines; names this MAME version lacks are skipped (one list runs on every version), none known is
	 * an error.
	 *
	 * @param array<string, Machine> $machines
	 * @return Machine[]
	 */
	public static function select(Options $options, Mame $mame, array $machines): array {
		if ($options->sets) {
			$unknown  = array_diff($options->sets, array_keys($machines));
			$machines = array_intersect_key($machines, array_flip($options->sets));
			if (!$machines)
				throw new \InvalidArgumentException('Unknown sets: ' . implode(', ', $unknown));
			if ($unknown)
				printf("Not in MAME %s, skipped: %s\n", $mame->version, implode(', ', $unknown));
		}
		if ($options->present) {
			$present  = $mame->present();
			$machines = array_filter(
				$machines,
				fn(Machine $m): bool => isset($present[$m->name]) || isset($present[$m->cloneof])
			);
		}
		return array_values($machines);
	}

	/**
	 * @param Machine[] $queue
	 */
	private function runQueue(array $queue, Results $results, Results $written): void {
		$total   = count($queue);
		$done    = 0;
		$running = [];
		while (($queue && !$this->interrupted) || $running) {
			while (!$this->interrupted && count($running) < $this->options->jobs && ($next = self::next($queue, $running)) !== null)
				$running[] = $this->start($next, $results);
			usleep((int) (self::POLL_INTERVAL * 1e6));
			foreach ($running as $index => $job) {
				if ($this->interrupted)
					$job->kill();
				$row = $job->poll();
				if ($row === null)
					continue;
				unset($running[$index]);
				// A failed hint's coins stay as credits, the search after it sees nothing rise (lastduel): a clean
				// boot without hints, as a set that never had any.
				if (!$this->interrupted && $row['reason'] === 'hint_failed') {
					Seeds::remove($job->tempDir);
					$running[] = $this->start($job->machine, $results, false);
					continue;
				}
				if (!$this->interrupted && !$job->powerCycled && in_array($row['reason'], self::POWER_CYCLE, true)) {
					// A seeded set powers up on its seed again: the first run's coins stay in its NVRAM (term2: a
					// wrong hint's coins left it at its credit limit).
					$this->seeds->place($job->machine, "{$job->tempDir}/nvram", "{$job->tempDir}/cfg");
					$running[] = $job->powerCycle($this->options->verify);
					continue;
				}
				// Still deaf after a power cycle: waiting for a first-boot setup (calibration, settings), or broken.
				if ($job->powerCycled && $row['reason'] === 'no_reaction')
					$row['reason'] = 'needs_setup';
				if (!$this->interrupted && !$this->options->verify && !$job->factory && $this->shape->lua($job->machine->name) !== ''
					&& $row['status'] === Status::Found->value && in_array($row['reason'], self::FACTORY, true)) {
					Seeds::remove($job->tempDir);
					$running[] = $this->start($job->machine, $results, true, true);
					continue;
				}
				// interrupted runs are incomplete, they are run again next time
				if (!$this->interrupted) {
					$this->finish($job, $row, $results, $written);
					printf("[%d/%d] %s %s:%s %ss\n", ++$done, $total, $row['set'], $row['status'], $row['reason'], $row['elapsed']);
				}
				Seeds::remove($job->tempDir);
			}
		}
	}

	/**
	 * Takes the first queued set whose parent is neither queued nor running, null when all wait.
	 *
	 * @param Machine[] $queue
	 * @param Job[] $running
	 */
	private static function next(array &$queue, array $running): ?Machine {
		$pending = array_flip(array_map(fn(Machine $m): string => $m->name, $queue));
		foreach ($running as $job)
			$pending[$job->machine->name] = true;
		foreach ($queue as $index => $machine) {
			if (!isset($pending[$machine->cloneof])) {
				unset($queue[$index]);
				return $machine;
			}
		}
		return null;
	}

	/**
	 * @param bool $factory the factory shape instead of the widest, also for a verify or playing run of a set it profiled.
	 */
	private function start(Machine $machine, Results $results, bool $hinted = true, bool $factory = false): Job {
		$tempDir = "$this->tempRoot/{$machine->name}";
		mkdir($tempDir, 0700, true);
		$this->seeds->place($machine, "$tempDir/nvram", "$tempDir/cfg");
		$env   = match (true) {
			$this->options->playing => self::playing($results->row($machine->name)),
			$this->options->verify  => ['MAMECREDITS_MODE' => 'verify', 'MAMECREDITS_HINTS' => 'verify,' . Hints::location($results->row($machine->name))],
			default                 => ['MAMECREDITS_HINTS' => $hinted ? $this->hints->for($machine, $results) : ''],
		};
		$blank = $this->options->playing
			? [...array_fill_keys(Results::PLAYING, ''), 'set' => $machine->name]
			: [...array_fill_keys(Results::COLUMNS, ''), 'set' => $machine->name, 'driver_status' => $machine->driverStatus, 'bios' => $machine->bios];
		[$seconds, $timeout] = $this->tuning->limits($machine, $this->options->seconds, $this->options->timeout);
		$factory             = $factory || ($this->options->verify || $this->options->playing)
			&& $results->row($machine->name)['reason'] === 'shape_fallback';
		return new Job(
			$machine,
			$tempDir,
			Job::command($this->mame, $machine, $tempDir, $this->script, $seconds, [...$this->tuning->arguments($machine), ...$this->options->extra]),
			[...$env, 'MAMECREDITS_TUNING' => $this->tuning->lua($machine), 'MAMECREDITS_SHAPE' => $factory ? '' : $this->shape->lua($machine->name)],
			$blank,
			$timeout,
			false,
			$factory
		);
	}

	/**
	 * playing.lua's games for players 1 and 2 from the credit result, "|" separated: the coins a start costs, their
	 * slot (COIN2 for player 2's own credits), and the first of the start inputs (none for profile=coin, where the coin
	 * starts the game; extend has no cost, one coin). Player 2 has no start when its start costs more than player 1's:
	 * it starts both (crush, pengo), and a two player game may set the state byte to another value.
	 *
	 * @param array<string, string> $row
	 * @return array<string, string>
	 */
	private static function playing(array $row): array {
		$ratios = explode('|', $row['coins_per_credit']);
		$costs  = explode('|', $row['start_cost']);
		$starts = explode('|', $row['start_field']);
		$game   = [];
		foreach ([0, 1] as $player) {
			$own               = $row['credit_scope'] === 'per_player' && isset($ratios[$player]) && $ratios[$player] !== '';
			[$coins, $credits] = explode('/', $ratios[$own ? $player : 0]);
			$cost              = (int) (($costs[$player] ?? '') ?: 1);
			$game['MAMECREDITS_COINS'][] = (string) intdiv($cost * (int) $coins + (int) $credits - 1, (int) $credits);
			$game['MAMECREDITS_SLOTS'][] = 'COIN' . ($own ? $player + 1 : 1);
			$alone             = $player === 0 || $own || (int) ($costs[1] ?? 0) <= (int) $costs[0];
			$game['MAMECREDITS_START'][] = $row['profile'] === 'coin' || !$alone ? '' : explode('/', $starts[$player] ?? '')[0];
		}
		return array_map(fn(array $values): string => implode('|', $values), $game);
	}

	/**
	 * Records the row; MAME's log is kept for errors and failed verifications only.
	 *
	 * @param array<string, string> $row
	 */
	private function finish(Job $job, array $row, Results $results, Results $written): void {
		if ($this->options->playing) {
			$written->add($row);
			$this->log($job, "{$row['set']}.playing", $row['status'] === Status::Error->value ? '' : null);
			return;
		}
		if ($this->options->verify) {
			// The stored result stands; the run only confirms it, at the same location. The run may settle a
			// stored "any" encoding, a hinted one stays.
			$stored = $results->row($row['set']);
			$row    = $this->overrides->apply($row, $job->machine);
			$same   = Hints::location([...$row, 'encoding' => $stored['encoding']]) === Hints::location($stored)
				&& array_intersect_key($row, self::PLACE) == array_intersect_key($stored, self::PLACE);
			$results->add([...$stored, 'verified' => $same ? 'yes' : 'no']);
			$this->log($job, $row['set'], $same ? null : sprintf("verify: %s:%s %s\n", $row['status'], $row['reason'], Hints::location($row) ?? ''));
			return;
		}
		$family = $this->hints->family($job->machine);
		$row    = [
			...$this->overrides->apply($row, $job->machine),
			'family'      => $family !== '' ? $family : $job->machine->cloneof,
			'power_cycle' => $job->powerCycled ? 'yes' : 'no',
		];
		// Profiled on the widest machine, a success should prove the players its players DIP boots, else every player
		// listxml has. Fewer than the DIP needs research (viostorm); fewer than listxml may need a seed with its players
		// setting raised in NVRAM.
		$players = $this->shape->players($job->machine->name);
		// The factory shape's data is wrong on the widest machine: requires= makes the plugin warn there.
		if ($row['status'] === Status::Success->value && $row['reason'] === '' && $job->factory) {
			$row['reason']   = 'shape_fallback';
			$row['requires'] = implode(';', array_filter([$row['requires'], $this->shape->factory($job->machine->name)]));
		}
		elseif ($row['status'] === Status::Success->value && $row['reason'] === '' && $row['profile'] !== 'coin'
			&& count(array_filter(explode('|', $row['start_field']))) < ($players ?? $job->machine->players))
			$row['reason'] = $players === null ? 'fewer_players' : 'fewer_than_dip';
		$this->hints->record($row);
		$results->add($row);
		$this->log($job, $row['set'], $row['status'] === Status::Error->value ? '' : null);
	}

	/**
	 * Keeps MAME's log as logs/<name>.log under `$note`, or removes a stale one when null.
	 */
	private function log(Job $job, string $name, ?string $note): void {
		$log = "$this->resultsDir/logs/$name.log";
		if ($note !== null)
			file_put_contents($log, $note . file_get_contents($job->logFile()));
		elseif (is_file($log))
			unlink($log);
	}
}
