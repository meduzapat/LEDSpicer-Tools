<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * One run: a shell script started detached, in its own session, from its own directory.
 * Everything lives in files (run.sh, pid, log, exit, stopped), so a run outlives the browser and the server.
 */
final class Run {

	public const SCRIPT = 'run.sh';

	/// File of a run of Home's steps: their names, one per line, in order.
	public const STEPS = 'steps.txt';

	/// Section line a script echoes before each tool call, with its start time: "== mame_0264 1734150000"; a second
	/// step on the same version is "<folder>:<step>".
	private const SECTION = '/^== (\S+)(?: (\d+))?$/';

	/// discover.php's line per finished set: "[done/total] set status:reason elapseds".
	private const PROGRESS = '/^\[(\d+)\/(\d+)\] (\S+) (\S+)/';

	/// discover.php's first line: the sets it runs and why the others do not.
	private const QUEUE = '/^Queue: (\d+) of \d+ sets/';

	public function __construct(public readonly string $path) {}

	/**
	 * The shell line that opens a section.
	 */
	public static function section(string $name): string {
		return 'echo ' . escapeshellarg("== $name") . " \"\$(date +%s)\"\n";
	}

	/**
	 * Writes the script, its files and starts it; the script's second line is "# <title>".
	 *
	 * @param string $from the page that started it, which the run page goes back to.
	 * @param array<string, string> $files extra files by name, read by the script from its directory.
	 */
	public static function start(string $path, string $title, string $script, string $from, array $files = []): self {
		mkdir($path);
		file_put_contents("$path/" . self::SCRIPT, "#!/bin/sh\n# $title\nset -e\n$script");
		file_put_contents("$path/from", $from);
		foreach ($files as $name => $content)
			file_put_contents("$path/$name", $content);
		Detached::start($path, 'sh ' . self::SCRIPT . ' > log 2>&1; echo $? > exit');
		return new self($path);
	}

	public function name(): string {
		return basename($this->path);
	}

	public function title(): string {
		return substr(file($this->path . '/' . self::SCRIPT, FILE_IGNORE_NEW_LINES)[1], 2);
	}

	/**
	 * The script without its header lines, as start() takes it.
	 */
	public function script(): string {
		return implode('', array_slice(file($this->path . '/' . self::SCRIPT), 3));
	}

	/**
	 * @return array<string, string> the extra files by name.
	 */
	public function files(): array {
		$files = [];
		foreach (array_diff(scandir($this->path), ['.', '..', self::SCRIPT, 'from', 'pid', 'log', 'exit', 'stopped']) as $name)
			$files[$name] = file_get_contents("$this->path/$name");
		return $files;
	}

	/**
	 * The page that started the run; Home for runs older than this record.
	 */
	public function from(): string {
		return is_file("$this->path/from") ? file_get_contents("$this->path/from") : '/';
	}

	public function started(): int {
		return filemtime($this->path . '/' . self::SCRIPT);
	}

	public function state(): RunState {
		return match (true) {
			is_file("$this->path/exit")    => RunState::Finished,
			Detached::alive($this->path)   => RunState::Running,
			is_file("$this->path/stopped") => RunState::Stopped,
			default                        => RunState::Killed,
		};
	}

	public function exitCode(): ?int {
		return is_file("$this->path/exit") ? (int) file_get_contents("$this->path/exit") : null;
	}

	/**
	 * The log from a byte offset on; empty until the script wrote something.
	 */
	public function log(int $offset = 0): string {
		return is_file("$this->path/log") ? (string) file_get_contents("$this->path/log", false, null, $offset) : '';
	}

	/**
	 * Per section of the log: its queue line, sets done, sets total, counts by "status:reason", the last set line,
	 * seconds elapsed and, while it runs, seconds left at its pace so far; null when the log has no start time or
	 * no set is done.
	 *
	 * @return array<string, array{queue: string, done: int, total: int, counts: array<string, int>, last: string, elapsed: ?int, left: ?int}>
	 */
	public function progress(): array {
		$sections = [];
		$section  = '';
		$starts   = [];
		$ends     = [];
		foreach (explode("\n", $this->log()) as $line) {
			if (preg_match(self::SECTION, $line, $match)) {
				// A section ends where the next one starts.
				if (isset($match[2]) && isset($starts[$section]))
					$ends[$section] = (int) $match[2];
				$section = $match[1];
				if (isset($match[2]))
					$starts[$section] = (int) $match[2];
				continue;
			}
			if (preg_match(self::QUEUE, $line, $match)) {
				$sections[$section] = ['queue' => $line, 'done' => 0, 'total' => (int) $match[1], 'counts' => [], 'last' => '', 'elapsed' => null, 'left' => null];
				continue;
			}
			if (!preg_match(self::PROGRESS, $line, $match))
				continue;
			$sections[$section] ??= ['queue' => '', 'done' => 0, 'total' => 0, 'counts' => [], 'last' => '', 'elapsed' => null, 'left' => null];
			$current           = &$sections[$section];
			$current['done']   = (int) $match[1];
			$current['total']  = (int) $match[2];
			$current['last']   = $line;
			$current['counts'][$match[4]] = ($current['counts'][$match[4]] ?? 0) + 1;
			unset($current);
		}
		$running = $this->state() === RunState::Running;
		foreach ($sections as $name => &$current) {
			arsort($current['counts']);
			$elapsed            = isset($starts[$name]) ? ($ends[$name] ?? ($running ? time() : filemtime("$this->path/log"))) - $starts[$name] : null;
			$current['elapsed'] = $elapsed;
			$current['left']    = $elapsed !== null && $current['done'] > 0 && $running && !isset($ends[$name])
				? (int) round($elapsed / $current['done'] * ($current['total'] - $current['done']))
				: null;
		}
		return $sections;
	}

	/**
	 * Home's steps the run goes through and how each stands: "done", "running", "stopped", "failed" or "next"; none
	 * for a run of one tool.
	 *
	 * @return array<string, string> by step.
	 */
	public function steps(): array {
		if (!is_file("$this->path/" . self::STEPS))
			return [];
		$steps   = file("$this->path/" . self::STEPS, FILE_IGNORE_NEW_LINES);
		preg_match_all('/^== [^\s:]+:(\w+) \d+$/m', $this->log(), $sections);
		$started = array_values(array_intersect($steps, $sections[1]));
		$last    = match (true) {
			$this->state() === RunState::Running  => 'running',
			$this->exitCode() === 0               => 'done',
			$this->state() === RunState::Finished => 'failed',
			default                               => 'stopped',
		};
		return array_fill_keys(array_slice($started, 0, -1), 'done') + array_fill_keys(array_slice($started, -1), $last) + array_fill_keys($steps, 'next');
	}

	/**
	 * The run as one command to paste in a terminal: a subshell that writes its files in a new directory and runs the
	 * script there.
	 */
	public function command(): string {
		$files = '';
		foreach (array_diff_key($this->files(), [self::STEPS => '']) as $name => $content)
			$files .= "cat > $name <<'END'\n{$content}END\n";
		return "(\nset -e\n" . ($files === '' ? '' : "cd \"\$(mktemp -d)\"\n$files") . $this->script() . ")\n";
	}

	/**
	 * Sets the run finished, by log section.
	 *
	 * @return array<string, string[]>
	 */
	public function sets(): array {
		$sets    = [];
		$section = '';
		foreach (explode("\n", $this->log()) as $line) {
			if (preg_match(self::SECTION, $line, $match))
				$section = $match[1];
			elseif (preg_match(self::PROGRESS, $line, $match))
				$sets[$section][] = $match[3];
		}
		return $sets;
	}

	/**
	 * Interrupts the whole session: discover.php traps SIGTERM like Ctrl+C and leaves a resumable state.
	 */
	public function stop(): void {
		touch("$this->path/stopped");
		exec('kill -TERM -' . (int) file_get_contents("$this->path/pid"));
	}
}
