<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

/**
 * Known counter locations to verify before searching, best first: the set's own previous result, the parent, the
 * BIOS family once PROMOTE parents agree, then the set and its parent in a hints file (another MAME version's results).
 */
final class Hints {

	/// Parents of a BIOS family that must agree before their counter is tried on the other members.
	public const PROMOTE = 3;

	/** @var array<string, array<string, string>> rows of the hints file, none without one. */
	private array $file = [];

	/** @var array<string, array<string, array<string, true>>> family, then location, then voting parents. */
	private array $votes = [];

	/**
	 * @param array<string, Machine> $machines
	 */
	public function __construct(private readonly array $machines, ?string $file, Results $results) {
		if ($file !== null)
			$this->file = Results::read($file);
		foreach ($results->rows() as $row)
			$this->record($row);
	}

	/**
	 * BIOS a set belongs to through its romof chain, empty when none.
	 */
	public function family(Machine $machine): string {
		$romof = $this->machines[$machine->romof] ?? null;
		return $romof === null ? '' : ($romof->isBios ? $romof->name : $this->family($romof));
	}

	/**
	 * Counts a result's location for its family, when the set is a parent that succeeded.
	 *
	 * @param array<string, string> $row
	 */
	public function record(array $row): void {
		$machine  = $this->machines[$row['set']];
		$family   = $this->family($machine);
		$location = self::location($row);
		if ($location !== null && $family !== '' && $machine->cloneof === '')
			$this->votes[$family][$location][$machine->name] = true;
	}

	/**
	 * Hints for discover.lua, "method,cpu,space,address,encoding;...".
	 */
	public function for(Machine $machine, Results $results): string {
		$hints = [
			self::hint('previous', $results->row($machine->name)),
			self::hint('parent', $results->row($machine->cloneof)),
		];
		foreach ($this->votes[$this->family($machine)] ?? [] as $location => $parents) {
			if (count($parents) >= self::PROMOTE)
				$hints[] = "family,$location";
		}
		$hints[] = self::hint('file', $this->file[$machine->name] ?? null);
		$hints[] = self::hint('file_parent', $this->file[$machine->cloneof] ?? null);
		// One try per location, the best method's: a hint that fails costs its whole confirmation time
		// (defence: the same location from two methods outran -str).
		$unique = [];
		foreach (array_filter($hints) as $hint)
			$unique[explode(',', $hint, 2)[1]] ??= $hint;
		return implode(';', $unique);
	}

	/**
	 * "cpu,space,address,encoding" of a success row; player 1's for per player counters.
	 *
	 * @param array<string, string> $row
	 */
	public static function location(array $row): ?string {
		if ($row['status'] !== Status::Success->value || $row['address'] === '')
			return null;
		return implode(',', array_map(fn(string $column): string => explode('|', $row[$column])[0], ['cpu', 'space', 'address', 'encoding']));
	}

	/**
	 * A result not verified yet is a hint, the run confirms it; one that failed verify is none.
	 *
	 * @param array<string, string>|null $row
	 */
	private static function hint(string $method, ?array $row): ?string {
		if ($row === null || $row['verified'] === 'no')
			return null;
		$location = self::location($row);
		return $location === null ? null : "$method,$location";
	}
}
