<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\MameCredits\Options;

/**
 * The profiler form as a run script: discover.php in the MAME directory.
 */
final class ProfilerCommand {

	/// File of the run holding the selected sets, one per line.
	public const SETS = 'sets.txt';

	/// Form checkboxes, each the discover.php flag of the same name.
	public const FLAGS = ['present', 'force', 'retry-errors', 'verify'];

	/// Form values, each the discover.php option of the same name; empty or not sent (disabled) = the tool's default.
	public const VALUES = ['jobs', 'timeout', 'seconds', 'status', 'hints'];

	/** @var string[] */
	public readonly array $sets;

	/** @var string[] discover.php arguments, without --data and --sets. */
	public readonly array $arguments;

	/**
	 * @param array<string, string> $form the posted form.
	 * @param string $folder version folder of the MAME directory, e.g. "mame_0289".
	 */
	public function __construct(array $form, public readonly string $folder, public readonly string $directory) {
		$this->sets = preg_split('/[\s,]+/', $form['sets'], -1, PREG_SPLIT_NO_EMPTY);
		$arguments  = [];
		foreach (self::FLAGS as $flag)
			if (isset($form[$flag]))
				$arguments[] = "--$flag";
		foreach (self::VALUES as $option)
			if (($form[$option] ?? '') !== '')
				array_push($arguments, "--$option", $form[$option]);
		$extra = preg_split('/\s+/', $form['extra'], -1, PREG_SPLIT_NO_EMPTY);
		if ($extra)
			array_push($arguments, '--', ...$extra);
		// The tool's own parser rejects what the tool would.
		new Options([...$this->sets ? ['--sets', implode(',', $this->sets)] : [], ...$arguments]);
		$this->arguments = $arguments;
	}

	public function title(): string {
		return "Profiler $this->folder " . implode(' ', $this->arguments)
			. ($this->sets ? ' (' . count($this->sets) . ' sets)' : '');
	}

	/**
	 * The script body for Runs::start(); the sets file is read from the run's directory.
	 */
	public function script(string $work): string {
		$discover = escapeshellarg(dirname(__DIR__, 2) . '/mame-credits/discover.php');
		$quoted   = escapeshellarg($this->directory);
		return "run=\$PWD\n" . Run::section($this->folder) . "cd $quoted\n"
			. "PATH=$quoted:\"\$PATH\" " . escapeshellarg(PHP_BINARY) . " $discover --data " . escapeshellarg($work)
			. ($this->sets ? ' --sets @"$run/' . self::SETS . '"' : '')
			. ($this->arguments ? ' ' . implode(' ', array_map('escapeshellarg', $this->arguments)) : '') . "\n";
	}

	/**
	 * @return array<string, string> the run's files.
	 */
	public function files(): array {
		return $this->sets ? [self::SETS => implode("\n", $this->sets) . "\n"] : [];
	}
}
