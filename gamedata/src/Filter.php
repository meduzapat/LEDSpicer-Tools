<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Rules;

/**
 * Keeps arcade games only: the reason a set is excluded, or null to keep it.
 */
final class Filter {

	/**
	 * @param Rules    $ignore     config/ignore.txt, a cause per set or driver.
	 * @param string[] $categories excluded catver categories, see config/categories.txt.
	 */
	public function __construct(
		private readonly Catver $catver,
		private readonly Rules $ignore,
		private readonly array $categories,
	) {}

	/**
	 * @param bool $arcade reviewed as arcade: the catver category is not checked.
	 * @return array{string, string}|null reason and detail.
	 */
	public function reason(Machine $machine, bool $arcade): ?array {
		$cause    = $this->ignore->lookup(...$machine->ruleKeys())['cause'] ?? null;
		$gap      = $machine->gap();
		$control  = array_values(array_intersect($machine->types, Machine::EXCLUDED_CONTROLS))[0] ?? null;
		// A clone catver doesn't know yet takes its parent's category.
		$category = $this->catver->category($machine->name) ?? $this->catver->category($machine->cloneof);
		return match (true) {
			$cause !== null            => ['ignored', $cause],
			$machine->isBios           => ['bios', ''],
			$machine->isDevice         => ['device', ''],
			$machine->isMechanical     => ['mechanical', ''],
			!$machine->isRunnable      => ['not_runnable', ''],
			$machine->players === 0    => ['no_players', ''],
			$control !== null          => ['control', $control],
			!self::hasInput($machine)  => ['no_input', ''],
			$gap !== null              => ['control_gap', "P$gap"],
			$arcade                    => null,
			$category === null         => ['no_category', ''],
			$this->excluded($category) => ['category', $category],
			default                    => null,
		};
	}

	/**
	 * A control other than buttons alone, or a button.
	 */
	private static function hasInput(Machine $machine): bool {
		return array_filter($machine->buttons)
			|| str_replace('<C t="only_buttons"/>', '', implode('', $machine->layouts)) !== '';
	}

	/**
	 * Whether the category is one of the excluded ones or below one: "Music" covers "Music / Player",
	 * not "Music Game / Dance". The "* Mature *" mark is not part of the category.
	 */
	private function excluded(string $category): bool {
		$path = str_replace(' * Mature *', '', $category) . ' /';
		foreach ($this->categories as $excluded) {
			if (str_starts_with($path, "$excluded /"))
				return true;
		}
		return false;
	}
}
