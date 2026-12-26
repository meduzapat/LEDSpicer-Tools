<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\MameCredits\Options;

/**
 * The profiler form as a run script: discover.php in the MAME directory. Verify with a run flag or hints is a second
 * step: after the run ends, a verify of the same sets with the same settings.
 */
final class ProfilerCommand {

	/// File of the run holding the selected sets, one per line.
	public const SETS = 'sets.txt';

	/// Form checkboxes, each the discover.php flag of the same name.
	public const FLAGS = ['present', 'force', 'retry-errors', 'verify', 'playing', 'plugin-test'];

	/// Form values, each the discover.php option of the same name; empty or not sent (disabled) = the tool's default.
	public const VALUES = ['jobs', 'timeout', 'seconds', 'status', 'hints'];

	/// With any of these, verify is a second step after the run.
	private const RUN = ['present', 'force', 'retry-errors', 'hints'];

	/// What the verify step leaves out: the tool takes them for a run only.
	private const RUN_ONLY = ['force', 'retry-errors', 'hints'];

	/** @var string[] */
	public readonly array $sets;

	/** @var string[] discover.php arguments, without --data and --sets. */
	public readonly array $arguments;

	/** @var string[] the verify step's arguments; empty without one. */
	public readonly array $then;

	/**
	 * @param array<string, string> $form the posted form.
	 * @param string $folder version folder of the MAME directory, e.g. "mame_0289".
	 */
	public function __construct(array $form, public readonly string $folder, public readonly string $directory) {
		$this->sets = preg_split('/[\s,]+/', $form['sets'], -1, PREG_SPLIT_NO_EMPTY);
		$then       = isset($form['verify']) && array_filter(self::RUN, fn(string $name): bool => ($form[$name] ?? '') !== '');
		$arguments  = $verify = [];
		foreach (self::FLAGS as $flag) {
			if (!isset($form[$flag]))
				continue;
			if (!($then && $flag === 'verify'))
				$arguments[] = "--$flag";
			if (!in_array($flag, self::RUN_ONLY, true))
				$verify[] = "--$flag";
		}
		foreach (self::VALUES as $option) {
			if (($form[$option] ?? '') === '')
				continue;
			array_push($arguments, "--$option", $form[$option]);
			if (!in_array($option, self::RUN_ONLY, true))
				array_push($verify, "--$option", $form[$option]);
		}
		$extra = preg_split('/\s+/', $form['extra'], -1, PREG_SPLIT_NO_EMPTY);
		if ($extra) {
			array_push($arguments, '--', ...$extra);
			array_push($verify, '--', ...$extra);
		}
		// The tool's own parser rejects what the tool would.
		$sets = $this->sets ? ['--sets', implode(',', $this->sets)] : [];
		new Options([...$sets, ...$arguments]);
		if ($then)
			new Options([...$sets, ...$verify]);
		$this->arguments = $arguments;
		$this->then      = $then ? $verify : [];
	}

	public function title(): string {
		return "Profiler $this->folder " . implode(' ', $this->arguments) . ($this->then ? ' + verify' : '')
			. ($this->sets ? ' (' . count($this->sets) . ' sets)' : '');
	}

	/**
	 * The script body for Runs::start(); the sets file is read from the run's directory. The verify step starts only
	 * when the run ends by itself: the script stops at a step that exits non-zero (interrupted or failed).
	 */
	public function script(string $work): string {
		$quoted = escapeshellarg($this->directory);
		$script = "run=\$PWD\n" . Run::section($this->folder) . "cd $quoted\n" . $this->call($work, $this->arguments);
		return $this->then ? $script . Run::section("$this->folder:verify") . $this->call($work, $this->then) : $script;
	}

	/**
	 * @param string[] $arguments
	 */
	private function call(string $work, array $arguments): string {
		$quoted = escapeshellarg($this->directory);
		return "PATH=$quoted:\"\$PATH\" " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/mame-credits/discover.php')
			. ' --data ' . escapeshellarg($work)
			. ($this->sets ? ' --sets @"$run/' . self::SETS . '"' : '')
			. ($arguments ? ' ' . implode(' ', array_map('escapeshellarg', $arguments)) : '') . "\n";
	}

	/**
	 * @return array<string, string> the run's files.
	 */
	public function files(): array {
		return $this->sets ? [self::SETS => implode("\n", $this->sets) . "\n"] : [];
	}
}
