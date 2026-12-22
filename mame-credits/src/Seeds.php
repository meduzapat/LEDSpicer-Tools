<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

/**
 * Sets' starting NVRAM and CFG, put in a run's directory before MAME starts: the seeds (<data>/seeds, Discovery: saved
 * right after a first-boot setup by hand: calibration, settings, jumpers: G-NET rewrites its flash on every boot until
 * JP1 is off) for the profiler, MAME's own (Deployment: the cabinet's setup) for the plugin test.
 */
final class Seeds {

	public function __construct(
		private readonly string $nvram,
		private readonly string $cfg,
	) {}

	/**
	 * Puts the set's seed in place in `$tempDir`, over what an earlier run left there.
	 */
	public function place(Machine $machine, string $tempDir): void {
		$seed  = "$this->nvram/{$machine->name}";
		$cfg   = "$this->cfg/{$machine->name}.cfg";
		$nvram = "$tempDir/nvram/{$machine->name}";
		if (is_dir($seed)) {
			if (is_dir($nvram))
				self::remove($nvram);
			self::copy($seed, $nvram);
		}
		if (is_file($cfg)) {
			if (!is_dir("$tempDir/cfg"))
				mkdir("$tempDir/cfg");
			copy($cfg, "$tempDir/cfg/{$machine->name}.cfg");
		}
	}

	public function has(Machine $machine): bool {
		return is_dir("$this->nvram/{$machine->name}") || is_file("$this->cfg/{$machine->name}.cfg");
	}

	public static function copy(string $from, string $to): void {
		mkdir($to, 0700, true);
		foreach (array_diff(scandir($from), ['.', '..']) as $entry) {
			if (is_dir("$from/$entry"))
				self::copy("$from/$entry", "$to/$entry");
			else
				copy("$from/$entry", "$to/$entry");
		}
	}

	public static function remove(string $path): void {
		if (is_dir($path) && !is_link($path)) {
			foreach (array_diff(scandir($path), ['.', '..']) as $entry)
				self::remove("$path/$entry");
			rmdir($path);
		}
		else {
			unlink($path);
		}
	}
}
