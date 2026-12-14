<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;

/**
 * Seeds made by hand at the MAME window, in <work>/seeds: nvram/<set>/ and cfg/<set>.cfg as the profiler reads them,
 * scratch/<set>/ where MAME records a session, review.tsv with the outcome of every reviewed set.
 */
final class Seeder {

	/// Causes of an Ignore line, the ignore.txt word.
	public const CAUSES = ['broken', 'seeding_fails', 'not_working'];

	private const REVIEW = ['set', 'version', 'outcome', 'note', 'date'];

	private readonly string $directory;

	public function __construct(private readonly string $work) {
		$this->directory = "$work/seeds";
		if (!is_dir($this->directory))
			mkdir($this->directory);
	}

	/**
	 * The sets without an outcome, in order.
	 *
	 * @param string[] $sets
	 * @return string[]
	 */
	public function queue(array $sets): array {
		return array_values(array_diff($sets, array_keys($this->reviewed())));
	}

	/**
	 * @return array<string, string> outcome by set.
	 */
	public function reviewed(): array {
		$path = "$this->directory/review.tsv";
		return is_file($path) ? array_column(Tsv::read($path, self::REVIEW), 2, 0) : [];
	}

	/**
	 * The set seeding now: its session exists until an outcome (or Skip) ends it. One at a time.
	 */
	public function active(): ?string {
		$sessions = glob("$this->directory/scratch/*", GLOB_ONLYDIR);
		return $sessions ? basename($sessions[0]) : null;
	}

	/**
	 * Opens the set in a MAME window recording into an empty scratch directory; MAME runs from its own directory.
	 * Only the active set may open again (Rerun), once its MAME has quit.
	 */
	public function open(string $set, string $version, string $mame): void {
		$active = $this->active();
		if ($active !== null && ($active !== $set || $this->session($set)['open']))
			throw new \LogicException("Seeding $active: give it an outcome first");
		$scratch = $this->scratch($set);
		exec('rm -rf ' . escapeshellarg($scratch));
		mkdir($scratch, 0777, true);
		file_put_contents("$scratch/version", $version);
		Detached::start($scratch, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window'
			. ' -nvram_directory ' . escapeshellarg("$scratch/nvram") . ' -cfg_directory ' . escapeshellarg("$scratch/cfg") . ') > log 2>&1');
	}

	/**
	 * The set's session: null when not opened, else its MAME version, whether MAME is still open, the NVRAM files
	 * written with their sizes, whether a CFG was written and MAME's output.
	 *
	 * @return ?array{version: string, open: bool, nvram: array<string, int>, cfg: bool, log: string}
	 */
	public function session(string $set): ?array {
		$scratch = $this->scratch($set);
		if (!is_file("$scratch/pid"))
			return null;
		$nvram = [];
		if (is_dir("$scratch/nvram/$set"))
			foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$scratch/nvram/$set", \FilesystemIterator::SKIP_DOTS)) as $file)
				$nvram[substr($file->getPathname(), strlen("$scratch/nvram/$set/"))] = $file->getSize();
		return [
			'version' => file_get_contents("$scratch/version"),
			'open'    => Detached::alive($scratch),
			'nvram'   => $nvram,
			'cfg'     => is_file("$scratch/cfg/$set.cfg"),
			'log'     => is_file("$scratch/log") ? file_get_contents("$scratch/log") : '',
		];
	}

	/**
	 * The session's NVRAM, and its CFG when kept, replace the set's seed.
	 */
	public function good(string $set, string $version, bool $keepCfg): void {
		$scratch = $this->scratch($set);
		if (!is_dir("$scratch/nvram/$set") && !$keepCfg)
			throw new \LogicException("MAME wrote no NVRAM for $set: nothing to keep");
		if (is_dir("$scratch/nvram/$set")) {
			exec('rm -rf ' . escapeshellarg("$this->directory/nvram/$set"));
			if (!is_dir("$this->directory/nvram"))
				mkdir("$this->directory/nvram");
			rename("$scratch/nvram/$set", "$this->directory/nvram/$set");
		}
		if ($keepCfg) {
			if (!is_dir("$this->directory/cfg"))
				mkdir("$this->directory/cfg");
			rename("$scratch/cfg/$set.cfg", "$this->directory/cfg/$set.cfg");
		}
		$this->record($set, $version, 'good', '');
	}

	public function notNeeded(string $set, string $version, string $note): void {
		$this->record($set, $version, 'not_needed', $note);
	}

	/**
	 * Adds "<set> <cause>" to the user's ignore.txt, read by the profiler over the repository's.
	 */
	public function ignore(string $set, string $version, string $cause, string $note): void {
		if (!in_array($cause, self::CAUSES, true))
			throw new \InvalidArgumentException("Unknown cause $cause");
		if (!is_dir("$this->work/config"))
			mkdir("$this->work/config");
		file_put_contents("$this->work/config/ignore.txt", "$set $cause\n", FILE_APPEND);
		$this->record($set, $version, 'ignore', $note);
	}

	/**
	 * Drops the set's session, recording nothing.
	 */
	public function discard(string $set): void {
		exec('rm -rf ' . escapeshellarg($this->scratch($set)));
	}

	/**
	 * @return array<string, array{nvram: ?int, cfg: bool, date: int}> seeds by set: NVRAM bytes, CFG kept, last change.
	 */
	public function seeds(): array {
		$seeds = [];
		foreach (glob("$this->directory/nvram/*", GLOB_ONLYDIR) as $path)
			$seeds[basename($path)]['nvram'] = (int) exec('du -sb ' . escapeshellarg($path) . ' | cut -f1');
		foreach (glob("$this->directory/cfg/*.cfg") as $path)
			$seeds[basename($path, '.cfg')]['cfg'] = true;
		ksort($seeds);
		foreach ($seeds as $set => &$seed) {
			$seed += ['nvram' => null, 'cfg' => false];
			$seed['date'] = max(array_map('filemtime', glob("$this->directory/{nvram/$set,cfg/$set.cfg}", GLOB_BRACE)));
		}
		return $seeds;
	}

	public function delete(string $set): void {
		if ($this->active() === $set)
			throw new \LogicException("Seeding $set: give it an outcome first");
		exec('rm -rf ' . escapeshellarg("$this->directory/nvram/$set") . ' ' . escapeshellarg("$this->directory/cfg/$set.cfg"));
	}

	private function record(string $set, string $version, string $outcome, string $note): void {
		$path = "$this->directory/review.tsv";
		$row  = [$set, $version, $outcome, preg_replace('/\s+/', ' ', trim($note)), date('Y-m-d H:i')];
		if (is_file($path))
			file_put_contents($path, Tsv::line($row), FILE_APPEND);
		else
			Tsv::write($path, self::REVIEW, [$row]);
		$this->discard($set);
	}

	private function scratch(string $set): string {
		if (!preg_match('/^\w+$/', $set))
			throw new \InvalidArgumentException("Not a set name: $set");
		return "$this->directory/scratch/$set";
	}
}
