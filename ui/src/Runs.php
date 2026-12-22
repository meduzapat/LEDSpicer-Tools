<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * <work>/runs: the run in "current", one at a time, and the archived ones named "<start>-<n>", newest last.
 */
final class Runs {

	private const CURRENT = 'current';

	private readonly string $directory;

	public function __construct(string $work, private readonly int $keep) {
		$this->directory = "$work/runs";
		if (!is_dir($this->directory))
			mkdir($this->directory);
	}

	public function current(): ?Run {
		return is_dir("$this->directory/" . self::CURRENT) ? new Run("$this->directory/" . self::CURRENT) : null;
	}

	/**
	 * Archives an ended current run first; one run at a time, as the profiler requires.
	 *
	 * @param array<string, string> $files
	 */
	public function start(string $title, string $script, string $from, array $files = []): Run {
		$this->archive();
		if ($this->current())
			throw new \LogicException('A run is in progress');
		return Run::start("$this->directory/" . self::CURRENT, $title, $script, $from, $files);
	}

	/**
	 * Moves an ended current run to the history and prunes it to the newest runs kept.
	 *
	 * @return ?Run the archived run, null when none ended.
	 */
	public function archive(): ?Run {
		$current = $this->current();
		if (!$current || $current->state() === RunState::Running)
			return null;
		$name = date('Ymd-His', $current->started());
		for ($n = 2; is_dir("$this->directory/$name"); $n++)
			$name = date('Ymd-His', $current->started()) . "-$n";
		rename($current->path, "$this->directory/$name");
		foreach (array_slice($this->history(), $this->keep) as $old)
			$this->delete($old->name());
		return new Run("$this->directory/$name");
	}

	/**
	 * @return Run[] archived runs, newest first: by start, names change with the time zone.
	 */
	public function history(): array {
		$runs = array_map(fn(string $name): Run => new Run("$this->directory/$name"), array_values(array_diff(scandir($this->directory), ['.', '..', self::CURRENT])));
		usort($runs, fn(Run $a, Run $b): int => $b->started() <=> $a->started());
		return $runs;
	}

	public function get(string $name): Run {
		if ($name !== self::CURRENT && !in_array($name, array_map(fn(Run $run): string => $run->name(), $this->history()), true))
			throw new \InvalidArgumentException("No run $name");
		return new Run("$this->directory/$name");
	}

	public function delete(string $name): void {
		exec('rm -rf ' . escapeshellarg($this->get($name)->path));
	}
}
