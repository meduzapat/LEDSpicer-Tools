<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Rules;

/**
 * Reviewed per-set result values for what discovery cannot measure, see config/overrides.txt.
 */
final class Overrides {

	private Rules $rules;

	public function __construct(string $path, string $version) {
		$this->rules = new Rules($path, true, $version);
	}

	/**
	 * The row with the machine's overrides; a row whose counter was found becomes success.
	 *
	 * @param array<string, string> $row every results column.
	 * @return array<string, string>
	 */
	public function apply(array $row, Machine $machine): array {
		$values = $this->rules->lookup(...$machine->ruleKeys());
		if (!$values || $row['address'] === '')
			return $row;
		return [...$row, ...$values, 'status' => Status::Success->value, 'reason' => 'override'];
	}
}
