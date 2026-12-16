<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * Reads gameData v2 lines the way the LEDSpicer emitter does and lists what it would reject or misread.
 */
final class Check {

	/// C types the emitter maps, see Machine.
	private const TYPES = ['joy', ...Machine::TYPES];

	/**
	 * @param string[] $lines
	 * @return string[] errors, empty when the file is valid.
	 */
	public static function errors(array $lines): array {
		$errors = $names = $ids = [];
		$parent = null;
		if (!str_starts_with($lines[0], '<GD v="2"'))
			$errors[] = 'line 1: not a v2 header';
		foreach (array_slice($lines, 1, null, true) as $index => $line) {
			$where   = 'line ' . ($index + 1);
			$element = self::element($line);
			$tag     = $element->tagName;
			$values  = self::attributes($element);
			if (!preg_match('/^<(L id|M n|K n)="/', $line)) {
				$errors[] = "$where: not an L, M or K line starting with its id or name";
				continue;
			}
			if ($tag === 'L') {
				if ($parent !== null)
					$errors[] = "$where: L after the first M";
				if (isset($ids[$values['id']]))
					$errors[] = "$where: duplicated L id {$values['id']}";
				$ids[$values['id']] = true;
				$errors = [...$errors, ...self::layoutErrors($element, $where)];
				continue;
			}
			if (isset($names[$values['n']]))
				$errors[] = "$where: duplicated name {$values['n']}";
			$names[$values['n']] = true;
			if ($tag === 'M')
				$parent = $values;
			elseif ($parent === null) {
				$errors[] = "$where: K before any M";
				continue;
			}
			$errors = [...$errors, ...self::recordErrors($tag === 'M' ? $values : [...$parent, ...$values], $ids, $where)];
		}
		return $errors;
	}

	/**
	 * @param array<string, string> $record an M, or a K over its M.
	 * @param array<string, true>   $ids    L ids seen.
	 * @return string[]
	 */
	private static function recordErrors(array $record, array $ids, string $where): array {
		$errors  = [];
		$players = (int) ($record['ps'] ?? 0);
		$slots   = isset($record['c']) ? explode(',', $record['c']) : [];
		if ($players < 1)
			$errors[] = "$where: ps missing or below 1";
		if (count($slots) > $players)
			$errors[] = "$where: c has more slots than ps";
		foreach (array_filter($slots, 'strlen') as $id) {
			if (!isset($ids[$id]))
				$errors[] = "$where: unknown L id $id";
		}
		if (isset($record['b']) && !in_array(count(explode(',', $record['b'])), [1, count($slots)], true))
			$errors[] = "$where: b is neither one value nor as long as c";
		if (isset($record['pm']) && !in_array($record['pm'], Machine::PLAY_MODES, true))
			$errors[] = "$where: unknown pm {$record['pm']}";
		if (isset($record['sm']) && !in_array($record['sm'], Machine::START_MODES, true))
			$errors[] = "$where: unknown sm {$record['sm']}";
		return $errors;
	}

	/**
	 * @return string[]
	 */
	private static function layoutErrors(\DOMElement $layout, string $where): array {
		$errors = [];
		$ways   = true;
		foreach ($layout->getElementsByTagName('C') as $control) {
			$values = self::attributes($control);
			if (array_diff(array_keys($values), ['t', 'w']) || !in_array($values['t'] ?? '', self::TYPES, true))
				$errors[] = "$where: a C needs a known t and may only have w";
			if (isset($values['w']) && $values['t'] !== 'joy')
				$errors[] = "$where: w on a {$values['t']}";
			if (isset($values['w']) && !$ways)
				$errors[] = "$where: a C with w after one without";
			$ways = $ways && isset($values['w']);
		}
		return $errors;
	}

	private static function element(string $line): \DOMElement {
		$document = new \DOMDocument();
		$document->loadXML($line);
		return $document->documentElement;
	}

	/**
	 * @return array<string, string>
	 */
	private static function attributes(\DOMElement $element): array {
		$values = [];
		foreach ($element->attributes as $attribute)
			$values[$attribute->name] = $attribute->value;
		return $values;
	}
}
