<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Rules;

/**
 * Run settings for sets that need other than the defaults, see config/tuning.txt.
 * seconds and timeout replace the --seconds and --timeout limits, drc=0 runs MAME with -nodrc;
 * the rest reach discover.lua.
 */
final class Tuning {

	/// Settings discover.lua reads from MAMECREDITS_TUNING.
	private const LUA = ['boot', 'quiet_boot'];

	private Rules $rules;

	/**
	 * @param string[] $paths
	 */
	public function __construct(array $paths, string $version) {
		$this->rules = new Rules($paths, true, $version);
		foreach ($this->rules->entries() as $key => $values) {
			foreach ($values as $name => $value) {
				if (!in_array($name, ['seconds', 'timeout', 'drc', ...self::LUA], true) || !ctype_digit($value))
					throw new \UnexpectedValueException(implode(', ', $paths) . ": $key: unknown setting or not a number: $name=$value");
			}
		}
	}

	/**
	 * Defaults grow with the players past two: each one is started from a reset of its own.
	 *
	 * @return array{int, int} emulated seconds and wall clock timeout for the machine.
	 */
	public function limits(Machine $machine, int $seconds, int $timeout): array {
		$values = $this->rules->lookup(...$machine->ruleKeys());
		$scale  = max(2, $machine->players) / 2;
		return [(int) ($values['seconds'] ?? $seconds * $scale), (int) ($values['timeout'] ?? $timeout * $scale)];
	}

	/**
	 * @return string[] MAME arguments for the machine.
	 */
	public function arguments(Machine $machine): array {
		return ($this->rules->lookup(...$machine->ruleKeys())['drc'] ?? '1') === '0' ? ['-nodrc'] : [];
	}

	/**
	 * MAMECREDITS_TUNING for discover.lua: "name=value,...".
	 */
	public function lua(Machine $machine): string {
		$values = array_intersect_key($this->rules->lookup(...$machine->ruleKeys()), array_flip(self::LUA));
		return implode(',', array_map(fn(string $name, string $value): string => "$name=$value", array_keys($values), $values));
	}
}
