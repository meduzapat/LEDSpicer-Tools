<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\MameCredits\Machine;

/**
 * A list's sets by family: a parent and its clones. Prune keeps the variants wanted and drops the rest.
 */
final class Pruner {

	/**
	 * Families with more than one member in the list, by parent, members in list order; sets this MAME version
	 * lacks belong to none.
	 *
	 * @param string[] $sets
	 * @param array<string, Machine> $machines
	 * @return array<string, list<string>>
	 */
	public static function families(array $sets, array $machines): array {
		$families = [];
		foreach ($sets as $set)
			if (isset($machines[$set]))
				$families[$machines[$set]->cloneof ?: $set][] = $set;
		return array_filter($families, fn(array $members): bool => count($members) > 1);
	}

	/**
	 * The list where every family the picks reach keeps only the picked members; other families stay whole.
	 *
	 * @param string[] $sets
	 * @param string[] $picks
	 * @param array<string, Machine> $machines
	 * @return list<string>
	 */
	public static function keepPicks(array $sets, array $picks, array $machines): array {
		$family  = fn(string $set): ?string => isset($machines[$set]) ? ($machines[$set]->cloneof ?: $set) : null;
		$picked  = array_flip($picks);
		$reached = array_flip(array_filter(array_map($family, $picks)));
		return array_values(array_filter(
			$sets,
			fn(string $set): bool => isset($picked[$set]) || !isset($reached[$family($set) ?? ''])
		));
	}

	/**
	 * The set's preview: its first snap or title image among the Deploy resources' sources; null without one.
	 *
	 * @param array<string, string[]> $sources Resources::sources()
	 */
	public static function preview(string $set, array $sources): ?string {
		foreach ([...$sources['snap'] ?? [], ...$sources['titles'] ?? []] as $directory)
			foreach (['png', 'jpg'] as $extension)
				if (is_file("$directory/$set.$extension"))
					return "$directory/$set.$extension";
		return null;
	}
}
