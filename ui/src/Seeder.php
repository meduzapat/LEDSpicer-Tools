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
	 * Opens the set in a MAME window recording into a scratch directory, empty or holding a copy of the set's seed
	 * (to change its settings); MAME runs from its own directory. Only the active set may open again (Rerun), once
	 * its MAME has quit.
	 */
	public function open(string $set, string $version, string $mame, bool $fromSeed, string $back = ''): void {
		$active = $this->active();
		if ($active !== null && $active !== $set)
			throw new \LogicException("Seeding $active: give it an outcome first");
		// Rerun keeps where the session returns.
		$back = $back ?: $this->back($set);
		$this->discard($set);
		$scratch = $this->scratch($set);
		mkdir("$scratch/nvram", 0777, true);
		mkdir("$scratch/cfg");
		file_put_contents("$scratch/version", $version);
		file_put_contents("$scratch/from", $fromSeed ? 'seed' : 'empty');
		file_put_contents("$scratch/back", $back);
		if ($fromSeed) {
			if (is_dir("$this->directory/nvram/$set"))
				exec('cp -a ' . escapeshellarg("$this->directory/nvram/$set") . ' ' . escapeshellarg("$scratch/nvram/"));
			if (is_file("$this->directory/cfg/$set.cfg"))
				copy("$this->directory/cfg/$set.cfg", "$scratch/cfg/$set.cfg");
		}
		Detached::start($scratch, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window'
			. ' -nvram_directory ' . escapeshellarg("$scratch/nvram") . ' -cfg_directory ' . escapeshellarg("$scratch/cfg") . ') > log 2>&1; echo $? > exit');
	}

	/**
	 * The page the set's session returns to once it has an outcome; empty: it stays on Prepare.
	 */
	public function back(string $set): string {
		$path = $this->scratch($set) . '/back';
		return is_file($path) ? file_get_contents($path) : '';
	}

	/**
	 * Plays the session's recording in a throwaway copy, deleted when MAME quits: the recording stays as it was.
	 */
	public function test(string $set, string $mame): void {
		$scratch = $this->scratch($set);
		$this->idle($set);
		mkdir("$scratch/test/cfg", 0777, true);
		exec('cp -a ' . escapeshellarg("$scratch/nvram") . ' ' . escapeshellarg("$scratch/test/nvram"));
		self::settings("$scratch/cfg/$set.cfg")?->save("$scratch/test/cfg/$set.cfg");
		Detached::start("$scratch/test", '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window'
			. ' -nvram_directory ' . escapeshellarg("$scratch/test/nvram") . ' -cfg_directory ' . escapeshellarg("$scratch/test/cfg") . ') > /dev/null 2>&1;'
			. ' rm -rf ' . escapeshellarg("$scratch/test"));
	}

	/**
	 * The set's session: null when not opened, else its MAME version, whether MAME is still open recording or
	 * testing, how it quit (null while open), the NVRAM files written with their sizes, the DIP switch and
	 * configuration settings differing from the factory ones and MAME's output.
	 *
	 * @return ?array{version: string, from: string, open: bool, testing: bool, exit: ?int, nvram: array<string, int>, settings: int, log: string}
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
			'version'  => file_get_contents("$scratch/version"),
			'from'     => file_get_contents("$scratch/from"),
			'open'     => Detached::alive($scratch),
			// The copy's own rm -rf takes its pid file before the directory: testing until the directory is gone.
			'testing'  => is_dir("$scratch/test") && (!is_file("$scratch/test/pid") || Detached::alive("$scratch/test")),
			'exit'     => is_file("$scratch/exit") ? (int) file_get_contents("$scratch/exit") : null,
			'nvram'    => $nvram,
			'settings' => is_file("$scratch/cfg/$set.cfg") ? self::settings("$scratch/cfg/$set.cfg")?->getElementsByTagName('port')->length ?? 0 : 0,
			'log'      => is_file("$scratch/log") ? file_get_contents("$scratch/log") : '',
		];
	}

	/**
	 * Gives the probe how the session's MAME quit, once it has.
	 */
	public function teach(string $set, NvramProbe $probe): void {
		$scratch = $this->scratch($set);
		if (is_file("$scratch/exit"))
			$probe->learn($set, (int) file_get_contents("$scratch/exit"), "$scratch/nvram", "$scratch/cfg");
	}

	/**
	 * The session's NVRAM and DIP settings replace what the set had saved.
	 */
	public function good(string $set, string $version): void {
		$scratch  = $this->scratch($set);
		$settings = is_file("$scratch/cfg/$set.cfg") ? self::settings("$scratch/cfg/$set.cfg") : null;
		if (!is_dir("$scratch/nvram/$set") && $settings === null)
			throw new \LogicException("MAME wrote no NVRAM and no DIP settings for $set: nothing to keep");
		if (is_dir("$scratch/nvram/$set")) {
			exec('rm -rf ' . escapeshellarg("$this->directory/nvram/$set"));
			if (!is_dir("$this->directory/nvram"))
				mkdir("$this->directory/nvram");
			rename("$scratch/nvram/$set", "$this->directory/nvram/$set");
		}
		if (is_file("$this->directory/cfg/$set.cfg"))
			unlink("$this->directory/cfg/$set.cfg");
		if ($settings !== null) {
			if (!is_dir("$this->directory/cfg"))
				mkdir("$this->directory/cfg");
			$settings->save("$this->directory/cfg/$set.cfg");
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
		$this->idle($set);
		exec('rm -rf ' . escapeshellarg($this->scratch($set)));
	}

	/**
	 * Stops the set's MAME, recording or testing, and drops its session, recording nothing.
	 */
	public function abort(string $set): void {
		$scratch = $this->scratch($set);
		foreach (["$scratch/test", $scratch] as $directory) {
			if (!is_file("$directory/pid"))
				continue;
			exec('pkill -KILL -x mame -s ' . (int) file_get_contents("$directory/pid"));
			while (is_file("$directory/pid") && Detached::alive($directory))
				usleep(100000);
		}
		$this->discard($set);
	}

	/**
	 * Fails while MAME runs on the session: removing its files under it would lose the recording.
	 */
	private function idle(string $set): void {
		$session = $this->session($set);
		if ($session !== null && ($session['open'] || $session['testing']))
			throw new \LogicException("MAME is still running $set: quit it first");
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

	/**
	 * Copies the set's seed to sets of the same hardware, recorded as good: the NVRAM under their name, the CFG with
	 * its system renamed.
	 *
	 * @param string[] $sets without a seed.
	 */
	public function copy(string $set, array $sets, string $version): void {
		foreach ($sets as $target) {
			if ($this->seeded($target))
				throw new \LogicException("$target has a seed already");
			if (is_dir("$this->directory/nvram/$set"))
				exec('cp -a ' . escapeshellarg("$this->directory/nvram/$set") . ' ' . escapeshellarg("$this->directory/nvram/$target"));
			if (is_file("$this->directory/cfg/$set.cfg")) {
				$cfg = new \DOMDocument();
				$cfg->load("$this->directory/cfg/$set.cfg");
				$cfg->getElementsByTagName('system')->item(0)->setAttribute('name', $target);
				$cfg->save("$this->directory/cfg/$target.cfg");
			}
			$this->record($target, $version, 'good', "copied from $set");
		}
	}

	/**
	 * Moves every seed, recording and outcome to <work>/seeds_old, replacing the last ones there: Prepare starts over.
	 */
	public function clean(): void {
		if ($this->active() !== null)
			throw new \LogicException('Seeding ' . $this->active() . ': give it an outcome first');
		exec('rm -rf ' . escapeshellarg("{$this->directory}_old"));
		rename($this->directory, "{$this->directory}_old");
		touch("{$this->directory}_old");
		mkdir($this->directory);
	}

	/**
	 * When the last clean moved the seeds to seeds_old; null without one.
	 */
	public function cleaned(): ?int {
		return is_dir("{$this->directory}_old") ? filemtime("{$this->directory}_old") : null;
	}

	public function seeded(string $set): bool {
		return is_dir("$this->directory/nvram/$set") || is_file("$this->directory/cfg/$set.cfg");
	}

	public function delete(string $set): void {
		if ($this->active() === $set)
			throw new \LogicException("Seeding $set: give it an outcome first");
		exec('rm -rf ' . escapeshellarg("$this->directory/nvram/$set") . ' ' . escapeshellarg("$this->directory/cfg/$set.cfg"));
	}

	/**
	 * Removes the seed's CFG alone: the set boots its NVRAM with the default settings.
	 */
	public function deleteCfg(string $set): void {
		if ($this->active() === $set)
			throw new \LogicException("Seeding $set: give it an outcome first");
		unlink("$this->directory/cfg/$set.cfg");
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

	/**
	 * The CFG's DIP switch and configuration ports alone, MAME's way of keeping the settings differing from the
	 * factory ones; null without any. Key maps, counters and video choices stay out.
	 */
	private static function settings(string $path): ?\DOMDocument {
		$cfg = new \DOMDocument();
		$cfg->load($path);
		$xpath   = new \DOMXPath($cfg);
		$setting = 'self::port[@type="DIPSWITCH" or @type="CONFIG"]';
		if (!$xpath->query("/mameconfig/system/input/*[$setting]")->length)
			return null;
		foreach ($xpath->query("/mameconfig/system/*[not(self::input)] | /mameconfig/system/input/*[not($setting)]") as $node)
			$node->parentNode->removeChild($node);
		return $cfg;
	}

	private function scratch(string $set): string {
		if (!preg_match('/^\w+$/', $set))
			throw new \InvalidArgumentException("Not a set name: $set");
		return "$this->directory/scratch/$set";
	}
}
