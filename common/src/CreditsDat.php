<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * Reads a credits.dat, the coinop plugin's data (written by the profiler's MameCredits\Dat).
 */
final class CreditsDat {

	/**
	 * The set's entry as key => value: every set and family line before it, its lines after; null when the dat has
	 * no entry for the set.
	 *
	 * @return ?array<string, string>
	 */
	public static function entry(string $dat, string $set): ?array {
		foreach (preg_split('/\n\n+/', preg_replace('/^;.*\n/m', '', file_get_contents($dat))) as $block) {
			preg_match_all('/^([^=\s]+):$/m', $block, $names);
			if (in_array($set, $names[1], true)) {
				preg_match_all('/^(\w+)=(.*)$/m', $block, $lines);
				return array_combine($lines[1], $lines[2]);
			}
		}
		return null;
	}

	/**
	 * The sets the dat has an entry for, in file order; family entries ("@name:") are not sets.
	 *
	 * @return string[]
	 */
	public static function sets(string $dat): array {
		preg_match_all('/^(\w+):$/m', file_get_contents($dat), $names);
		return $names[1];
	}

	/**
	 * The dat with only these sets' entries and the families they use; the comments stay.
	 *
	 * @param string[] $sets
	 */
	public static function only(string $dat, array $sets): string {
		$wanted  = array_flip($sets);
		$content = file_get_contents($dat);
		preg_match('/\A(?:;.*\n)*/', $content, $header);
		$families = [];
		$entries  = [];
		foreach (preg_split('/\n\n+/', trim(substr($content, strlen($header[0])))) as $block) {
			if (preg_match('/^@([^:\s]+):\n/', $block, $family)) {
				$families[$family[1]] = $block;
				continue;
			}
			preg_match_all('/^(\w+):$/m', $block, $names);
			$kept = array_filter($names[1], fn(string $name): bool => isset($wanted[$name]));
			if ($kept)
				$entries[] = implode(":\n", $kept) . ":\n" . preg_replace('/^\w+:\n/m', '', $block);
		}
		preg_match_all('/^family=(\S+)$/m', implode("\n", $entries), $used);
		$blocks = [...array_values(array_intersect_key($families, array_flip($used[1]))), ...$entries];
		return $header[0] . "\n" . implode('', array_map(fn(string $block): string => "$block\n\n", $blocks));
	}
}
