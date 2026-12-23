<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;

/**
 * Whether a machine keeps NVRAM, as MAME shows when it quits a set cleanly: it writes the CFG then, and NVRAM only
 * for a machine that has some. Known sets are cached per MAME version in <work>/cache/<version>/nvram.tsv.
 */
final class NvramProbe {

	private const COLUMNS = ['set', 'nvram'];

	/** @var array<string, string> yes or no by set. */
	private array $known;

	public function __construct(private readonly string $path, private readonly string $mame) {
		$this->known = is_file($path) ? array_column(Tsv::read($path, self::COLUMNS), 1, 0) : [];
	}

	/**
	 * Boots an unknown set for two seconds, headless, into a throwaway directory.
	 *
	 * @return bool|string whether it keeps NVRAM, or MAME's output when it fails on the set: nothing is known then.
	 */
	public function has(string $set): bool|string {
		if (!isset($this->known[$set])) {
			$scratch = sys_get_temp_dir() . '/ledspicer-probe-' . getmypid();
			// SDL opens a window even under -video none unless its video driver is the dummy one.
			exec('cd ' . escapeshellarg($this->mame) . ' && SDL_VIDEODRIVER=dummy ./mame ' . escapeshellarg($set) . ' -seconds_to_run 2 -nothrottle -video none -sound none'
				. ' -nvram_directory ' . escapeshellarg("$scratch/nvram") . ' -cfg_directory ' . escapeshellarg("$scratch/cfg") . ' 2>&1', $output, $status);
			$this->learn($set, $status, "$scratch/nvram", "$scratch/cfg");
			exec('rm -rf ' . escapeshellarg($scratch));
			if (!isset($this->known[$set]))
				return implode("\n", $output);
		}
		return $this->known[$set] === 'yes';
	}

	/**
	 * Takes the answer from a MAME run of the set that quit with the status, writing into these directories.
	 */
	public function learn(string $set, int $status, string $nvram, string $cfg): void {
		if ($status !== 0 || !is_file("$cfg/$set.cfg"))
			return;
		$this->known[$set] = is_dir("$nvram/$set") ? 'yes' : 'no';
		ksort($this->known, SORT_STRING);
		if (!is_dir(dirname($this->path)))
			mkdir(dirname($this->path), 0777, true);
		Tsv::write($this->path, self::COLUMNS, array_map(fn(int|string $set, string $nvram): array => [(string) $set, $nvram], array_keys($this->known), $this->known));
	}
}
