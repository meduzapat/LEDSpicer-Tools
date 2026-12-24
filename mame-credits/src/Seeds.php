<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

/**
 * Sets' starting NVRAM and CFG, put in a run's directory before MAME starts: the seeds (<data>/seeds, Discovery: saved
 * right after a first-boot setup by hand: calibration, settings, jumpers: G-NET rewrites its flash on every boot until
 * JP1 is off) for the profiler, MAME's own (Deployment: the cabinet's setup) for the plugin test. A Discovery seed
 * serves its family's sets on the same hardware too, until one has its own.
 */
final class Seeds {

	/** @var array<string, list<string>> sets by family and hardware, the family's parent first. */
	private array $groups = [];

	/**
	 * @param array<string, Machine> $machines by name: with them, a set without a seed of its own takes one of its
	 *        family's on the same hardware (Machine::$hardware); without, every set has its own or none.
	 */
	public function __construct(
		private readonly string $nvram,
		private readonly string $cfg,
		array $machines = [],
	) {
		foreach ($machines as $machine)
			$this->groups[self::key($machine)][] = $machine->name;
		foreach ($this->groups as $key => &$members) {
			$parent = strstr($key, "\t", true);
			usort($members, fn(string $a, string $b): int => ($b === $parent) <=> ($a === $parent));
		}
	}

	/**
	 * The set whose seed the machine starts from: its own, else the first seeded set of its group; null for none.
	 */
	public function source(Machine $machine): ?string {
		if ($this->own($machine->name))
			return $machine->name;
		foreach ($this->groups[self::key($machine)] ?? [] as $member) {
			if ($this->own($member))
				return $member;
		}
		return null;
	}

	/**
	 * The sets sharing the machine's seed, the machine among them, the family's parent first.
	 *
	 * @return list<string>
	 */
	public function group(Machine $machine): array {
		return $this->groups[self::key($machine)] ?? [$machine->name];
	}

	public function has(Machine $machine): bool {
		return $this->source($machine) !== null;
	}

	/**
	 * Every set with a seed, its own or its group's, and the set it comes from.
	 *
	 * @return array<string, string>
	 */
	public function covered(): array {
		$covered = [];
		$own     = array_unique([
			...array_map('basename', glob("$this->nvram/*", GLOB_ONLYDIR)),
			...array_map(fn(string $path): string => basename($path, '.cfg'), glob("$this->cfg/*.cfg")),
		]);
		foreach ($own as $set)
			$covered[$set] = $set;
		foreach ($this->groups as $members) {
			$seeded = array_values(array_intersect($members, $own));
			if ($seeded) {
				foreach ($members as $member)
					$covered[$member] ??= $seeded[0];
			}
		}
		ksort($covered, SORT_STRING);
		return $covered;
	}

	/**
	 * Puts the set's seed, its own or its group's, in MAME's nvram and cfg directories, over what is there; a
	 * group's CFG takes the set's name, or MAME would not read it.
	 */
	public function place(Machine $machine, string $nvram, string $cfg): void {
		$source = $this->source($machine);
		if ($source === null)
			return;
		$target = "$nvram/{$machine->name}";
		if (is_dir("$this->nvram/$source")) {
			if (is_dir($target))
				self::remove($target);
			self::copy("$this->nvram/$source", $target);
		}
		if (is_file("$this->cfg/$source.cfg")) {
			if (!is_dir($cfg))
				mkdir($cfg, 0777, true);
			if ($source === $machine->name) {
				copy("$this->cfg/$source.cfg", "$cfg/$source.cfg");
				return;
			}
			$document = new \DOMDocument();
			$document->load("$this->cfg/$source.cfg");
			$document->getElementsByTagName('system')->item(0)->setAttribute('name', $machine->name);
			$document->save("$cfg/{$machine->name}.cfg");
		}
	}

	private function own(string $set): bool {
		return is_dir("$this->nvram/$set") || is_file("$this->cfg/$set.cfg");
	}

	/**
	 * The machine's family (its parent's name) and hardware.
	 */
	private static function key(Machine $machine): string {
		return ($machine->cloneof ?: $machine->name) . "\t$machine->hardware";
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
