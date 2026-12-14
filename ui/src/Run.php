<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * One run: a shell script started detached, in its own session, from its own directory.
 * Everything lives in files (run.sh, pid, log, exit, stopped), so a run outlives the browser and the server.
 */
final class Run {

	public const SCRIPT = 'run.sh';

	/// Section line a script echoes before each tool call, with its start time: "== mame_0264 1734150000".
	private const SECTION = '/^== (\S+)(?: (\d+))?$/';

	/// discover.php's line per finished set: "[done/total] set status:reason elapseds".
	private const PROGRESS = '/^\[(\d+)\/(\d+)\] (\S+) (\S+)/';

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
	 * @param array<string, string> $files extra files by name, read by the script from its directory.
	 */
	public static function start(string $path, string $title, string $script, array $files = []): self {
		mkdir($path);
		file_put_contents("$path/" . self::SCRIPT, "#!/bin/sh\n# $title\nset -e\n$script");
		foreach ($files as $name => $content)
			file_put_contents("$path/$name", $content);
		// The server's sockets are inherited: closing them lets the server restart while the run goes on.
		$pid = exec(
			'cd ' . escapeshellarg($path) . ' && setsid bash -c \'for fd in /proc/$$/fd/*; do fd=${fd##*/}; [ $fd -gt 2 ] && exec {fd}>&-; done;'
			. ' sh ' . self::SCRIPT . ' > log 2>&1; echo $? > exit\''
			. ' < /dev/null > /dev/null 2>&1 & echo $!'
		);
		file_put_contents("$path/pid", $pid);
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
		foreach (array_diff(scandir($this->path), ['.', '..', self::SCRIPT, 'pid', 'log', 'exit', 'stopped']) as $name)
			$files[$name] = file_get_contents("$this->path/$name");
		return $files;
	}

	public function started(): int {
		return filemtime($this->path . '/' . self::SCRIPT);
	}

	public function state(): RunState {
		return match (true) {
			is_file("$this->path/exit")    => RunState::Finished,
			$this->alive()                 => RunState::Running,
			is_file("$this->path/stopped") => RunState::Stopped,
			default                        => RunState::Killed,
		};
	}

	/**
	 * The pid is alive and still ours: after a reboot another process may hold the number.
	 */
	private function alive(): bool {
		$cwd = '/proc/' . file_get_contents("$this->path/pid") . '/cwd';
		return is_readable($cwd) && readlink($cwd) === realpath($this->path);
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
	 * Per section of the log: sets done, sets total, counts by "status:reason", the last set line,
	 * seconds elapsed and, while it runs, seconds left at its pace so far; null when the log has no start time.
	 *
	 * @return array<string, array{done: int, total: int, counts: array<string, int>, last: string, elapsed: ?int, left: ?int}>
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
			if (!preg_match(self::PROGRESS, $line, $match))
				continue;
			$sections[$section] ??= ['done' => 0, 'total' => 0, 'counts' => [], 'last' => '', 'elapsed' => null, 'left' => null];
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
			$current['left']    = $elapsed !== null && $running && !isset($ends[$name])
				? (int) round($elapsed / $current['done'] * ($current['total'] - $current['done']))
				: null;
		}
		return $sections;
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
