<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\MameCredits\Machine;

/**
 * <work>/lists/<name>.txt: one set per line, usable as discover.php --sets @file. Shared by every MAME version. Besides
 * them, read-only lists the tool makes, one per outcome, named with a space so no list file can take the name.
 */
final class Lists {

	/// The list the Deploy page copies: a set's Deploy mark.
	public const DEPLOY = 'deploy';

	private const NAME = '/^[\w.-]+$/';

	private readonly string $directory;

	/** @var ?array<string, string[]> the outcome lists, made on first use. */
	private ?array $outcomes = null;

	/**
	 * @param ?\Closure(): array<string, string[]> $outcomes makes the outcome lists, sets by name.
	 */
	public function __construct(string $work, private readonly ?\Closure $made = null) {
		$this->directory = "$work/lists";
		if (!is_dir($this->directory))
			mkdir($this->directory);
	}

	/**
	 * @return array<string, int> set count by list name.
	 */
	public function all(): array {
		$lists = [];
		foreach (glob("$this->directory/*.txt") as $path)
			$lists[basename($path, '.txt')] = count(file($path, FILE_SKIP_EMPTY_LINES));
		return $lists;
	}

	/**
	 * What a set picker offers: the list files, then the outcome lists.
	 *
	 * @return array<string, int> set count by list name.
	 */
	public function picker(): array {
		return $this->all() + array_map('count', $this->outcomes());
	}

	/**
	 * A list file's sets, or an outcome list's.
	 *
	 * @return string[]
	 */
	public function get(string $name): array {
		return $this->outcomes()[$name] ?? file($this->path($name), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	}

	/**
	 * How a picker names a list: a file as "List <name>", an outcome list by its own name.
	 */
	public static function label(string $name): string {
		return preg_match(self::NAME, $name) ? "List $name" : $name;
	}

	/**
	 * @param string[] $sets duplicates are dropped, the first occurrence keeps its place.
	 */
	public function save(string $name, array $sets): void {
		if (!preg_match(self::NAME, $name))
			throw new \InvalidArgumentException("List names are letters, digits, '_', '-' and '.': $name");
		file_put_contents("$this->directory/$name.txt", implode("\n", array_unique($sets)) . "\n");
	}

	/**
	 * Adds the sets missing from the list, creating it, or removes them.
	 *
	 * @param string[] $sets
	 */
	public function mark(string $name, array $sets, bool $on): void {
		$listed = array_key_exists($name, $this->all()) ? $this->get($name) : [];
		$this->save($name, $on ? [...$listed, ...$sets] : array_diff($listed, $sets));
	}

	/**
	 * Set names from pasted or imported text: separated by spaces, commas or lines; "#" starts a comment.
	 *
	 * @return string[]
	 */
	public static function parse(string $text): array {
		return preg_split('/[\s,]+/', preg_replace('/#.*/', '', $text), -1, PREG_SPLIT_NO_EMPTY);
	}

	/**
	 * Sets of this MAME version spelled close to a name it lacks: at most 5 within 2 edits, closest first, a
	 * parent before its clones, then the longest common start.
	 *
	 * @param array<string, Machine> $machines
	 * @return list<string>
	 */
	public static function candidates(string $name, array $machines): array {
		$ranks = [];
		foreach ($machines as $set => $machine) {
			$distance = levenshtein($name, (string) $set);
			if ($distance <= 2)
				$ranks[$set] = [$distance, $machine->cloneof !== '', -strspn($name ^ (string) $set, "\0"), (string) $set];
		}
		asort($ranks);
		return array_map('strval', array_slice(array_keys($ranks), 0, 5));
	}

	public function delete(string $name): void {
		unlink($this->path($name));
	}

	/**
	 * Sets of an index.tsv whose name, parent, driver source file or BIOS is the key: a family of clones,
	 * a driver, a BIOS system.
	 *
	 * @return string[]
	 */
	public static function family(string $index, string $key): array {
		$sets = [];
		foreach (Tsv::read($index, Machine::FIELDS) as $row) {
			$machine = array_combine(Machine::FIELDS, $row);
			if (in_array($key, [$machine['name'], $machine['cloneof'], $machine['sourcefile'], $machine['bios']], true))
				$sets[] = $machine['name'];
		}
		return $sets;
	}

	/**
	 * @return array<string, string[]>
	 */
	private function outcomes(): array {
		return $this->outcomes ??= $this->made === null ? [] : ($this->made)();
	}

	private function path(string $name): string {
		if (!array_key_exists($name, $this->all()))
			throw new \InvalidArgumentException("No list $name");
		return "$this->directory/$name.txt";
	}
}
