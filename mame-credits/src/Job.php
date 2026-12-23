<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Mame;

/**
 * One headless MAME process for one set, in its own temporary directory (created by the caller).
 */
final class Job {

	/// Reasons for MAME exit codes, see src/emu/main.h.
	private const EXIT_REASONS = [
		1 => 'validity',
		2 => 'missing_files',
		3 => 'fatal',
		4 => 'device',
		5 => 'no_such_system',
		6 => 'config',
	];

	/// MAME options that keep every run headless, deterministic and away from the user's setup.
	private const OPTIONS = [
		'-noreadconfig', '-noplugins',
		'-video', 'none', '-sound', 'none', '-nothrottle', '-output', 'none',
		'-keyboardprovider', 'none', '-mouseprovider', 'none', '-lightgunprovider', 'none',
		'-joystickprovider', 'none', '-midiprovider', 'none',
	];

	/// Environment for every run: with a display present, SDL opens a window even under -video none.
	private const ENV = ['SDL_VIDEODRIVER' => 'dummy'];

	/// Writable directories redirected into the run's temporary directory.
	private const DIRECTORIES = ['nvram', 'cfg', 'diff', 'snapshot'];

	/// Seconds between SIGTERM and SIGKILL on timeout.
	private const KILL_GRACE = 5;

	/** @var resource */
	private $process;

	private float
		$started,
		$killAt;

	/// Stopping: on timeout or user interrupt.
	private bool $killed = false;

	/**
	 * @param string[] $command full MAME command line.
	 * @param array<string, string> $env variables for the script.
	 * @param array<string, string> $blank every column of the result row, the script's values go over it.
	 * @param bool $factory booted at the factory shape, the widest failed.
	 */
	public function __construct(
		public readonly Machine $machine,
		public readonly string $tempDir,
		private readonly array $command,
		private readonly array $env,
		private readonly array $blank,
		private readonly int $timeout,
		public readonly bool $powerCycled = false,
		public readonly bool $factory = false,
	) {
		$this->started = microtime(true);
		$this->killAt  = $this->started + $timeout;
		$this->process = proc_open(
			$command,
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->logFile(), 'w'], 2 => ['redirect', 1]],
			$pipes,
			null,
			[...getenv(), ...self::ENV, ...$env, 'MAMECREDITS_OUT' => $this->resultFile()]
		);
	}

	/**
	 * Command line for one discovery run.
	 *
	 * @param string[] $extra user supplied MAME arguments.
	 * @return string[]
	 */
	public static function command(Mame $mame, Machine $machine, string $tempDir, string $script, int $seconds, array $extra): array {
		$command = [$mame->binary, $machine->name, ...self::OPTIONS, '-rompath', $mame->rompath, '-str', (string) $seconds];
		foreach (self::DIRECTORIES as $directory)
			array_push($command, "-{$directory}_directory", "$tempDir/$directory");
		if ($machine->bios !== '')
			array_push($command, '-bios', $machine->bios);
		return [...$command, '-autoboot_script', $script, ...$extra];
	}

	/**
	 * Result row once MAME has exited (every results column), null while it still runs.
	 *
	 * @return array<string, string>|null
	 */
	public function poll(): ?array {
		$status = proc_get_status($this->process);
		if ($status['running']) {
			if (microtime(true) >= $this->killAt)
				$this->kill();
			return null;
		}
		proc_close($this->process);
		$row = $this->row($status['signaled'] ? -1 : $status['exitcode']);
		$row['elapsed'] = sprintf('%.1f', microtime(true) - $this->started);
		return $row;
	}

	/**
	 * The same run again on the NVRAM this one saved, like switching the cabinet off and on:
	 * games that initialize their NVRAM on first boot (robotron) only work from the second, and
	 * discover.lua lets it boot before coins (altbeast counts boot coins up to its credit limit).
	 *
	 * @param bool $keepHints verify runs have nothing but their hint; a discovery drops them, as a hint
	 *                        can lead the first run astray (a parent's coin total, cencourt).
	 */
	public function powerCycle(bool $keepHints): self {
		unlink($this->resultFile());
		$env = [...($keepHints ? $this->env : array_diff_key($this->env, ['MAMECREDITS_HINTS' => true])), 'MAMECREDITS_POWER_CYCLED' => '1'];
		return new self($this->machine, $this->tempDir, $this->command, $env, $this->blank, $this->timeout, true, $this->factory);
	}

	/**
	 * Stops MAME, used on timeout and on user interrupt.
	 */
	public function kill(): void {
		if (!$this->killed) {
			$this->killed = true;
			$this->killAt = microtime(true) + self::KILL_GRACE;
			proc_terminate($this->process, SIGTERM);
		}
		elseif (microtime(true) >= $this->killAt) {
			proc_terminate($this->process, SIGKILL);
		}
	}

	public function resultFile(): string {
		return "$this->tempDir/result";
	}

	public function logFile(): string {
		return "$this->tempDir/mame.log";
	}

	/**
	 * @return array<string, string> every results column, empty when the run did not report it.
	 */
	private function row(int $exitCode): array {
		$row = $this->blank;
		if (!$this->killed && $exitCode !== 0)
			return [...$row, 'status' => Status::Error->value, 'reason' => self::EXIT_REASONS[$exitCode] ?? "exit_$exitCode"];
		// The scripts report their own errors; discover.lua saves each proven player (success:partial). No result means
		// a time cap (-str, or the kill) ended the run first.
		if (!is_file($this->resultFile()))
			return [...$row, 'status' => Status::Error->value, 'reason' => 'timeout'];
		return [...$row, ...self::parse($this->resultFile())];
	}

	/**
	 * Reads the script's key=value lines.
	 *
	 * @return array<string, string>
	 */
	private static function parse(string $path): array {
		$values = [];
		foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
			[$key, $value] = explode('=', $line, 2);
			$values[$key]  = $value;
		}
		return $values;
	}
}
