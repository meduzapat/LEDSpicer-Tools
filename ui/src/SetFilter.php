<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\MameCredits\Machine;

/**
 * The Results page's filters on what the MAME version knows of a set; an empty value is off.
 */
final class SetFilter {

	public const FIELDS = ['category', 'from', 'to', 'manufacturer', 'driver', 'list', 'list_mode'];

	/** @var array<string, string> by field. */
	public readonly array $values;

	/**
	 * @param array<string, mixed> $request
	 */
	public function __construct(array $request) {
		$this->values = array_map(fn(string $field): string => (string) ($request[$field] ?? ''), array_combine(self::FIELDS, self::FIELDS));
	}

	/**
	 * The collection: runnable machines that are no BIOS, device or mechanical, not ignored, whose ROMs (or their
	 * parent's) are in the rompath.
	 *
	 * @param array<string, Machine> $machines
	 * @param array<string, true> $present Mame::present()
	 * @return list<string>
	 */
	public static function romSet(array $machines, array $present, Rules $ignore): array {
		return array_map('strval', array_keys(array_filter(
			$machines,
			fn(Machine $m): bool => !$m->isBios && !$m->isDevice && !$m->isMechanical && $m->isRunnable
				&& (isset($present[$m->name]) || isset($present[$m->cloneof]))
				&& !isset($ignore->lookup(...$m->ruleKeys())['cause'])
		)));
	}

	/**
	 * A set this MAME version lacks passes no filter.
	 *
	 * @param array{year: string, manufacturer: string, category: string} $known
	 * @param array<string, true> $listed the chosen list's sets.
	 */
	public function passes(?Machine $machine, array $known, array $listed, string $set): bool {
		$v = $this->values;
		// Unknown digits ("198?") make a span of years: it passes when the span meets the range.
		return ($v['list'] === '' || isset($listed[$set]) === ($v['list_mode'] !== 'out'))
			&& (!array_filter([$v['category'], $v['from'], $v['to'], $v['manufacturer'], $v['driver']], 'strlen') || $machine !== null && (
				($v['category'] === '' || str_starts_with($known['category'], $v['category']))
				&& ($v['from'] === '' || strtr($known['year'], '?', '9') >= $v['from'])
				&& ($v['to'] === '' || $known['year'] !== '' && strtr($known['year'], '?', '0') <= $v['to'])
				&& ($v['manufacturer'] === '' || stripos($known['manufacturer'], $v['manufacturer']) !== false)
				&& ($v['driver'] === '' || array_search($machine->driverStatus, Machine::STATUSES, true) <= array_search($v['driver'], Machine::STATUSES, true))
			));
	}
}
