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

	/// Effective pluginspath, expanded like the rompath; relative paths are MAME's: from the working directory.
	public readonly string $pluginspath;

	/// Effective cfg_directory, expanded like the rompath: where MAME keeps each set's cfg.
	public readonly string $cfg;

	/// Effective nvram_directory, expanded like the rompath: where MAME keeps each set's NVRAM.
	public readonly string $nvram;

	/// catver.ini in the first categorypath directory holding one, else where the first expects it;
	/// relative paths are MAME's: from the working directory. categorypath is a UI option: MAME reads it
	/// from the first ui.ini on its inipath, and -showconfig never shows it.
	public readonly string $catver;

	/// nplayers.ini, found like catver.ini.
	public readonly string $nplayers;

	public function __construct(public readonly string $binary) {
		$this->build   = trim(self::capture([$binary, '-version']));
		$this->version = explode(' ', $this->build)[0];
		$this->folder  = 'mame_' . str_replace('.', '', $this->version);
		$config        = self::capture([$binary, '-showconfig']);
		$this->rompath     = self::setting($config, 'rompath');
		$this->pluginspath = self::setting($config, 'pluginspath');
		$this->cfg         = self::setting($config, 'cfg_directory');
		$this->nvram       = self::setting($config, 'nvram_directory');
		$ui             = current(array_filter(self::files($config, 'inipath', 'ui.ini'), 'is_file'));
		// Without a ui.ini MAME uses its default.
		$ui             = $ui ? file_get_contents($ui) : "categorypath folders\n";
		$this->catver   = self::found($ui, 'categorypath', 'catver.ini');
		$this->nplayers = self::found($ui, 'categorypath', 'nplayers.ini');
	}

	/**
	 * Writes the -listxml output to a file: complete, or these machines with the devices they use.
	 *
	 * @param string[] $machines
	 */
	public function writeListXml(string $path, array $machines = []): void {
		self::run([$this->binary, '-listxml', ...$machines], ['file', $path, 'w']);
	}

	/**
	 * @return string[]
	 */
	public function rompathDirectories(): array {
		return explode(';', $this->rompath);
	}

	/**
	 * Names found in the rompath as archives or directories; clones of merged sets live in the parent's.
	 *
	 * @return array<string, true>
	 */
	public function present(): array {
		$present = [];
		foreach ($this->rompathDirectories() as $directory) {
			if (!is_dir($directory))
				continue;
			foreach (array_diff(scandir($directory), ['.', '..']) as $entry)
				$present[pathinfo($entry, PATHINFO_FILENAME)] = true;
		}
		return $present;
	}

	/**
	 * A -showconfig value, environment variables expanded.
	 */
	private static function setting(string $config, string $key): string {
		preg_match("/^{$key}[ \\t]+(.*)$/m", $config, $match);
		return preg_replace_callback(
			'/\$(?:\{(\w+)\}|(\w+))/',
			fn(array $m): string => (string) getenv($m[1] !== '' ? $m[1] : $m[2]),
			trim($match[1])
		);
	}

	/**
	 * The file in each directory of a path setting, in order.
	 *
	 * @return string[]
	 */
	private static function files(string $config, string $key, string $name): array {
		return array_map(fn(string $directory): string => "$directory/$name", explode(';', self::setting($config, $key)));
	}

	/**
	 * The file in the first directory of a path setting that holds it, else where the first expects it.
	 */
	private static function found(string $config, string $key, string $name): string {
		$files = self::files($config, $key, $name);
		return current(array_filter($files, 'is_file')) ?: $files[0];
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
