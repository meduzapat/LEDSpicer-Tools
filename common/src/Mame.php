<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * The MAME binary: identity and user configuration.
 */
final class Mame {

	/// Full build string, e.g. "0.264 (mame0264-140-gd062c313a35-dirty)".
	public readonly string $build;

	/// Release number, e.g. "0.264".
	public readonly string $version;

	/// Per-version folder name for results and cache, e.g. "mame_0264".
	public readonly string $folder;

	/// Effective rompath from the user's configuration, environment variables expanded:
	/// MAME expands them when reading its ini files, never on the command line.
	public readonly string $rompath;

	/// catver.ini in the first categorypath directory holding one, else where the first expects it;
	/// relative paths are MAME's: from the working directory.
	public readonly string $catver;

	public function __construct(public readonly string $binary) {
		$this->build   = trim(self::capture([$binary, '-version']));
		$this->version = explode(' ', $this->build)[0];
		$this->folder  = 'mame_' . str_replace('.', '', $this->version);
		$config        = self::capture([$binary, '-showconfig']);
		$this->rompath = self::setting($config, 'rompath');
		$catvers       = array_map(fn(string $directory): string => "$directory/catver.ini", explode(';', self::setting($config, 'categorypath')));
		$this->catver  = current(array_filter($catvers, 'is_file')) ?: $catvers[0];
	}

	/**
	 * Writes the complete -listxml output to a file.
	 */
	public function writeListXml(string $path): void {
		self::run([$this->binary, '-listxml'], ['file', $path, 'w']);
	}

	/**
	 * @return string[]
	 */
	public function rompathDirectories(): array {
		return explode(';', $this->rompath);
	}

	/**
	 * A -showconfig value, environment variables expanded.
	 */
	private static function setting(string $config, string $key): string {
		preg_match("/^$key\\s+(.*)$/m", $config, $match);
		return preg_replace_callback(
			'/\$(?:\{(\w+)\}|(\w+))/',
			fn(array $m): string => (string) getenv($m[1] !== '' ? $m[1] : $m[2]),
			trim($match[1])
		);
	}

	private static function capture(array $command): string {
		$output = tempnam(sys_get_temp_dir(), 'mame-credits-');
		self::run($command, ['file', $output, 'w']);
		$content = file_get_contents($output);
		unlink($output);
		return $content;
	}

	private static function run(array $command, array $stdout): void {
		$pipes = [];
		$process = proc_open(
			$command,
			[
				0 => ['file', '/dev/null', 'r'],
				1 => $stdout,
				2 => ['file', '/dev/null', 'w']
			],
			$pipes
		);
		$code = proc_close($process);
		if ($code !== 0)
			throw new \RuntimeException(implode(' ', $command) . " failed with exit code $code");
	}
}
