<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;

/**
 * The widest paid machine a set can be: each shape DIP at its setting with the most players, then coin slots, the
 * default on a tie, the layout (upright, cocktail) kept as the default has it. Profiling it proves every player and slot
 * a cabinet may use; a deployment with fewer is trimmed at publish. Not part of requires=: the counters do not depend
 * on it, unless the widest failed and the factory shape was profiled instead. Whether slots are common or individual
 * is a payment choice, not a count: it stays as the factory set it.
 */
final class MaxShape {

	/**
	 * @param array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> $sets ShapeDip::read()
	 */
	public function __construct(private readonly array $sets, private readonly ShapeMap $map) {}

	/**
	 * MAMECREDITS_SHAPE for discover.lua: "<cfg port>/<mask>=<value>;...", empty when the defaults are the widest.
	 */
	public function lua(string $set): string {
		$settings = [];
		foreach ($this->widest($set) as [$dip, $best])
			if ($best !== $dip->default)
				$settings[] = $dip->key() . "=$best";
		return implode(';', $settings);
	}

	/**
	 * requires= entries of the factory shape where it is not the widest, "<port>/<mask>=<setting>;...".
	 */
	public function factory(string $set): string {
		$settings = [];
		foreach ($this->widest($set) as [$dip, $best])
			if ($best !== $dip->default)
				$settings[] = sprintf(':%s/%x=%s', $dip->tag, $dip->mask, $dip->settings[$dip->default]);
		return implode(';', $settings);
	}

	/**
	 * The players the widest machine boots with, null when no shape DIP sets them.
	 */
	public function players(string $set): ?int {
		$players = null;
		foreach ($this->widest($set) as [$dip, $best]) {
			$ps      = $this->map->values($dip, $best)['ps'] ?? $this->map->values($dip, $dip->default)['ps'] ?? null;
			$players = $ps === null ? $players : max($players ?? 0, (int) $ps);
		}
		return $players;
	}

	/**
	 * @return list<array{ShapeDip, int}> each shape DIP with its widest setting.
	 */
	private function widest(string $set): array {
		$widest = [];
		foreach ($this->sets[$set]['dips'] ?? [] as $dip) {
			$defaults = $this->map->values($dip, $dip->default);
			$rank     = fn(array $values): array => [(int) ($values['ps'] ?? $defaults['ps'] ?? 0), (int) ($values['cs'] ?? $defaults['cs'] ?? 0)];
			$best     = $dip->default;
			$most     = $rank($defaults);
			foreach (array_keys($dip->settings) as $value) {
				$values = $this->map->values($dip, $value);
				if (($values['layout'] ?? $defaults['layout'] ?? null) === ($defaults['layout'] ?? null) && $rank($values) > $most) {
					$best = $value;
					$most = $rank($values);
				}
			}
			$widest[] = [$dip, $best];
		}
		return $widest;
	}
}
