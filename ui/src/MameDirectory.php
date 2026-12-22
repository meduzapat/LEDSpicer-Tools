<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\GameData\Catver;
use LEDSpicerTools\GameData\Nplayers;

/**
 * A MAME version's own directory: the binary, mame.ini and every directory the ini names.
 * MAME reads mame.ini from its working directory, so all MAME calls run from here, as the tools do.
 */
final class MameDirectory {

	/// Support files kept in MAME's category folder, each with the section that proves a download is that file.
	public const SUPPORT = ['catver.ini' => '[Category]', 'nplayers.ini' => '[NPlayers]'];

	public readonly Mame $mame;

	/** @var array<string, string> -showconfig values by key. */
	public readonly array $config;

	public function __construct(public readonly string $path) {
		chdir($path);
		if (!is_file('mame.ini'))
			self::run(['./mame', '-createconfig']);
		$this->mame = new Mame("$path/mame");
		preg_match_all('/^(\w+)[ \t]+(.*)$/m', self::run(['./mame', '-showconfig']), $matches, PREG_SET_ORDER);
		$this->config = array_column($matches, 2, 1);
	}

	/**
	 * Creates the missing search directories and catver.ini's directory inside this directory; absolute paths
	 * elsewhere are the user's.
	 */
	public function prepare(): void {
		foreach ([...$this->searchDirectories(), dirname($this->mame->catver)] as $directory)
			if (!str_starts_with($directory, '/') && !is_dir($this->resolve($directory)))
				mkdir($this->resolve($directory), 0777, true);
	}

	/**
	 * @return list<array{string, bool, string}> label, passed, detail.
	 */
	public function check(): array {
		$checks = [['MAME', true, $this->mame->build]];
		foreach ($this->searchDirectories() as $directory) {
			$full     = $this->resolve($directory);
			$exists   = is_dir($full);
			$checks[] = [
				$directory,
				$exists,
				$exists ? count(scandir($full)) - 2 . ' entries' . (is_link($full) ? ', link to ' . readlink($full) : '') : 'missing'
			];
		}
		$plugin   = $this->plugin();
		$checks[] = ['coinop plugin', is_dir($plugin), self::describe($plugin)];
		$checks[] = ['credits.dat', is_file("$plugin/credits.dat"), self::describe("$plugin/credits.dat")];
		$catver   = $this->resolve($this->mame->catver);
		$checks[] = ['catver.ini', is_file($catver), is_file($catver) ? self::describe($catver) . ', MAME ' . ((new Catver($catver))->version ?: 'unknown') : "missing: fetch it below, or copy it to $catver"];
		$nplayers = $this->resolve($this->mame->nplayers);
		$checks[] = ['nplayers.ini', is_file($nplayers), is_file($nplayers) ? self::describe($nplayers) . ', MAME ' . ((new Nplayers($nplayers))->version ?: 'unknown') : 'missing, optional: without it gameData has no play modes'];
		return $checks;
	}

	/**
	 * Copies a support file from a URL or a local path to where MAME's category folder keeps it. A download
	 * without the file's section (an error page, another file) is refused, and the file in place stays.
	 */
	public function fetch(string $name, string $source): void {
		$target = $this->resolve(match ($name) {
			'catver.ini'   => $this->mame->catver,
			'nplayers.ini' => $this->mame->nplayers,
		});
		if (!is_dir(dirname($target)))
			mkdir(dirname($target), 0777, true);
		copy($source, "$target.tmp");
		if (!preg_match('/^' . preg_quote(self::SUPPORT[$name], '/') . '\r?$/m', file_get_contents("$target.tmp"))) {
			unlink("$target.tmp");
			throw new \UnexpectedValueException("$source is not a $name: it has no " . self::SUPPORT[$name] . ' section');
		}
		rename("$target.tmp", $target);
	}

	/**
	 * Title by set (mame -listfull) of the MAME in a directory, kept in the cache file until the binary changes.
	 *
	 * @return array<string, string>
	 */
	public static function titles(string $path, string $cache): array {
		if (!is_file($cache) || filemtime($cache) < filemtime("$path/mame")) {
			if (!is_dir(dirname($cache)))
				mkdir(dirname($cache), 0777, true);
			chdir($path);
			preg_match_all('/^(\S+)\s+"(.*)"$/m', self::run(['./mame', '-listfull']), $titles);
			Tsv::write($cache, ['set', 'title'], array_map(null, $titles[1], $titles[2]));
		}
		return array_column(Tsv::read($cache, ['set', 'title']), 1, 0);
	}

	/**
	 * The coinop plugin's folder: in the first plugins path, where MAME looks first.
	 */
	public function plugin(): string {
		return $this->resolve(explode(';', $this->config['pluginspath'])[0]) . '/coinop';
	}

	/**
	 * Where MAME keeps each set's cfg: DIP switches, configuration settings, inputs.
	 */
	public function cfg(): string {
		return $this->resolve($this->mame->cfg);
	}

	/**
	 * Where MAME keeps each set's NVRAM.
	 */
	public function nvram(): string {
		return $this->resolve($this->mame->nvram);
	}

	/**
	 * Where plugins keep their settings: the first home path.
	 */
	public function homepath(): string {
		return $this->resolve(explode(';', $this->config['homepath'])[0]);
	}

	/**
	 * The search paths the user fills: ROMs and plugins.
	 *
	 * @return string[]
	 */
	private function searchDirectories(): array {
		return [...$this->mame->rompathDirectories(), ...explode(';', $this->config['pluginspath'])];
	}

	/**
	 * "present", "missing", or the link's target and whether it exists.
	 */
	private static function describe(string $path): string {
		if (!is_link($path))
			return file_exists($path) ? 'present' : 'missing';
		return 'link to ' . readlink($path) . (file_exists($path) ? '' : ', target missing');
	}

	private function resolve(string $relative): string {
		return str_starts_with($relative, '/') ? $relative : "$this->path/$relative";
	}

	/**
	 * @param string[] $command
	 */
	private static function run(array $command): string {
		$pipes   = [];
		$process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
		$output  = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		$code = proc_close($process);
		if ($code !== 0)
			throw new \RuntimeException(implode(' ', $command) . " failed with exit code $code");
		return $output;
	}
}
