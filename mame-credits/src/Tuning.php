<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Rules;

/**
 * Run settings for sets that need other than the defaults, see config/tuning.txt.
 * seconds and timeout raise the --seconds and --timeout limits, drc=0 runs MAME with -nodrc;
 * the rest reach the Lua probes: boot, quiet_boot, reset and timer in seconds, dip=<switch>:<setting> ("_" for spaces) a DIP
 * setting to profile with.
 */
final class Tuning {

	/// Settings the Lua probes read from MAMECREDITS_TUNING.
	private const LUA = ['boot', 'quiet_boot', 'reset', 'dip', 'timer'];

	private Rules $rules;

	/**
	 * @param string[] $paths
	 */
	public function __construct(array $paths, string $version) {
		$this->rules = new Rules($paths, true, $version);
		foreach ($this->rules->entries() as $key => $values) {
			foreach ($values as $name => $value) {
				$valid = $name === 'dip' ? preg_match('/^[^:,]+:[^:,]+$/', $value) : in_array($name, ['seconds', 'timeout', 'drc', ...self::LUA], true) && ctype_digit($value);
				if (!$valid)
					throw new \UnexpectedValueException(implode(', ', $paths) . ": $key: unknown setting or bad value: $name=$value");
			}
		}
	}

	/**
	 * Defaults grow with the players past two: each one is started from a reset of its own. A tuned value is the least
	 * a set gets: the playing pass's defaults are longer.
	 *
	 * @return array{int, int} emulated seconds and wall clock timeout for the machine.
	 */
	public function limits(Machine $machine, int $seconds, int $timeout): array {
		$values = $this->rules->lookup(...$machine->ruleKeys());
		$scale  = max(2, $machine->players) / 2;
		return [(int) max($values['seconds'] ?? 0, $seconds * $scale), (int) max($values['timeout'] ?? 0, $timeout * $scale)];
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
