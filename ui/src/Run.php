<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * One run: a shell script started detached, in its own session, from its own directory.
 * Everything lives in files (run.sh, pid, log, exit, stopped), so a run outlives the browser and the server.
 */
final class Run {

	public const SCRIPT = 'run.sh';

	/// Section marker a script echoes before each tool call, e.g. "== mame_0264".
	public const SECTION = '== ';

	/// discover.php's line per finished set: "[done/total] set status:reason elapseds".
	private const PROGRESS = '/^\[(\d+)\/(\d+)\] (\S+) (\S+)/';

	public function __construct(public readonly string $path) {}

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
		$pid = exec(
			'cd ' . escapeshellarg($path) . ' && setsid sh -c \'sh ' . self::SCRIPT . ' > log 2>&1; echo $? > exit\''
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
	 * Per section of the log: sets done, sets total, counts by "status:reason", the last set line.
	 *
	 * @return array<string, array{done: int, total: int, counts: array<string, int>, last: string}>
	 */
	public function progress(): array {
		$sections = [];
		$section  = '';
		foreach (explode("\n", $this->log()) as $line) {
			if (str_starts_with($line, self::SECTION)) {
				$section = substr($line, strlen(self::SECTION));
				continue;
			}
			if (!preg_match(self::PROGRESS, $line, $match))
				continue;
			$sections[$section] ??= ['done' => 0, 'total' => 0, 'counts' => [], 'last' => ''];
			$current           = &$sections[$section];
			$current['done']   = (int) $match[1];
			$current['total']  = (int) $match[2];
			$current['last']   = $line;
			$current['counts'][$match[4]] = ($current['counts'][$match[4]] ?? 0) + 1;
			unset($current);
		}
		foreach ($sections as &$current)
			arsort($current['counts']);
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
			if (str_starts_with($line, self::SECTION))
				$section = substr($line, strlen(self::SECTION));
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
