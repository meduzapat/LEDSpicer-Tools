<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * Pricing DIPs: what a coinage setting's label costs, the settings that price a set's slots, free play. And whether
 * the profiler can set a set's coinage to 1 coin 1 credit by itself: every coinage DIP switch (names and the setting
 * as patterns.dips and patterns.coin1 in mame-credits/lua/patterns.lua) has that setting. Otherwise the game's own
 * menu may have it.
 */
final class Coinage {

	/// A set's coinage: every coinage switch has 1 coin 1 credit, some lack it, or it has no coinage switch.
	public const AUTOMATIC = 'automatic';
	public const NO_1C1C   = 'no_1c1c';
	public const NONE      = 'none';

	/// Pricing DIPs by kind, for ShapeDip: coin_<slot> prices one slot, coinage every slot or, when its labels name
	/// them, each.
	public const KINDS = [
		'coinage'   => '/^coinage$/i',
		'coin_1'    => '/^(coin (a|1|slot 1)|coinage left slot)$/i',
		'coin_2'    => '/^(coin (b|2|slot 2)|coinage right slot)$/i',
		'coin_3'    => '/^coin (c|3|slot 3)$/i',
		'coin_4'    => '/^coin (d|4|slot 4)$/i',
		'free_play' => '/^free play$/i',
	];

	/// The price of a free play setting.
	public const FREE = 'free';

	/// Slots a coinage switch with one price covers.
	private const EVERY = [1, 2, 3, 4];

	/// "<coins>[ Coins|C]/<credits>[ Credits|C]" or "<coins> coins <credits> credits", then what follows.
	private const PAIR   = '/^(\d+)\s*(?:coins?|c)?\s*(?:\/\s*|\s+(?=\d+\s*credit))(\d+)\s*(?:credits?\b|c\b)?(.*)$/i';
	/// Words a bonus after the price may hold ("1 Coin/1 Credit, 4 coins/5 credits", "1C/2C 5C/11C").
	private const BONUS  = '/\b\d+c\b|\b(coins?|credits?)\b/i';
	private const SLOTS  = '/\b[A-D]\s+(?=\d)/';
	private const SWITCH = '/^(coinage|coin [a-d1-4])$/i';
	private const COIN1  = '/^1 coins?\/1 credits?$/i';

	/// Cache columns: one row per set.
	public const COLUMNS = ['set', 'coinage'];

	/**
	 * A `<machine>` element's coinage.
	 */
	public static function fromXml(\DOMElement $machine): string {
		$switches = array_filter(
			iterator_to_array($machine->getElementsByTagName('dipswitch')),
			fn(\DOMElement $switch): bool => (bool) preg_match(self::SWITCH, trim($switch->getAttribute('name')))
		);
		if (!$switches)
			return self::NONE;
		foreach ($switches as $switch) {
			$settings = array_map(fn(\DOMElement $value): string => trim($value->getAttribute('name')), iterator_to_array($switch->getElementsByTagName('dipvalue')));
			if (!preg_grep(self::COIN1, $settings))
				return self::NO_1C1C;
		}
		return self::AUTOMATIC;
	}

	/**
	 * What a setting's label costs: free play, or coins and credits, one pair for every slot or one per slot when the
	 * label names them ("A 1C/3C B 3C/1C"); null when it can't be read. Bonuses after the price are left out.
	 *
	 * @return self::FREE|list<array{int, int}>|null
	 */
	public static function price(string $setting): string|array|null {
		$setting = trim($setting);
		// "Free Play (if Coin B too) or 1/1": free once every switch says so.
		if (preg_match('/^free play\b/i', $setting))
			return self::FREE;
		$prices = [];
		foreach (preg_match('/^A\s+\d/', $setting) ? array_slice(preg_split(self::SLOTS, $setting), 1) : [$setting] as $piece) {
			if (!preg_match(self::PAIR, trim($piece, ' ,'), $pair) || preg_match('/[a-z]/i', preg_replace(self::BONUS, '', $pair[3])))
				return null;
			$prices[] = [(int) $pair[1], (int) $pair[2]];
		}
		return $prices;
	}

	/**
	 * The settings pricing a set's slots at coins/credits: each coinage switch at its default when that prices the
	 * most slots, else at the first setting that does; one pricing none stays at its default. Free play switches go
	 * off. With the slots so priced, 1-4 for a coinage switch of one price.
	 *
	 * @param list<ShapeDip> $dips the set's DIPs of KINDS.
	 * @return array{settings: array<string, int>, slots: list<int>}
	 */
	public static function settings(array $dips, int $coins, int $credits): array {
		$settings = [];
		$slots    = [];
		foreach ($dips as $dip) {
			if ($dip->kind === 'free_play') {
				$off                   = array_keys(preg_grep('/^\s*(off|no)\s*$/i', $dip->settings));
				$settings[$dip->key()] = $off[0] ?? $dip->default;
				continue;
			}
			$best   = $dip->default;
			$priced = self::priced($dip, $dip->default, $coins, $credits);
			foreach ($dip->settings as $value => $setting) {
				$these = self::priced($dip, $value, $coins, $credits);
				if (count($these) > count($priced)) {
					$best   = $value;
					$priced = $these;
				}
			}
			$settings[$dip->key()] = $best;
			$slots                 = [...$slots, ...$priced];
		}
		$slots = array_values(array_unique($slots));
		sort($slots);
		return ['settings' => $settings, 'slots' => $slots];
	}

	/**
	 * The settings turning free play on: a free play switch on, else each coinage switch that has it; empty without.
	 *
	 * @param list<ShapeDip> $dips the set's DIPs of KINDS.
	 * @return array<string, int>
	 */
	public static function free(array $dips): array {
		$settings = [];
		foreach ($dips as $dip) {
			$on = array_keys($dip->kind === 'free_play'
				? preg_grep('/^\s*(on|yes)\s*$/i', $dip->settings)
				: array_filter($dip->settings, fn(string $setting): bool => self::price($setting) === self::FREE));
			if ($on && $dip->kind === 'free_play')
				return [$dip->key() => $on[0]];
			if ($on)
				$settings[$dip->key()] = $on[0];
		}
		return $settings;
	}

	/**
	 * The prices the set's coinage switches offer, one slot's each, fewest coins then most credits first.
	 *
	 * @param list<ShapeDip> $dips the set's DIPs of KINDS.
	 * @return list<array{int, int}>
	 */
	public static function offered(array $dips): array {
		$offered = [];
		foreach ($dips as $dip) {
			foreach ($dip->kind === 'free_play' ? [] : $dip->settings as $setting) {
				foreach (is_array($price = self::price($setting)) ? $price : [] as $pair)
					$offered[implode('/', $pair)] = $pair;
			}
		}
		usort($offered, fn(array $a, array $b): int => [$a[0], -$a[1]] <=> [$b[0], -$b[1]]);
		return $offered;
	}

	/**
	 * The slots a coinage switch's setting prices at coins/credits.
	 *
	 * @return list<int>
	 */
	private static function priced(ShapeDip $dip, int $value, int $coins, int $credits): array {
		$prices = self::price($dip->settings[$value]);
		if (!is_array($prices))
			return [];
		$slots = match (true) {
			$dip->kind !== 'coinage' => [(int) substr($dip->kind, 5) => $prices[0]],
			count($prices) === 1     => array_fill_keys(self::EVERY, $prices[0]),
			default                  => array_combine(range(1, count($prices)), $prices),
		};
		return array_keys(array_filter($slots, fn(array $price): bool => $price === [$coins, $credits]));
	}

	/**
	 * Coinage by set, from the cache MameCredits\Index builds.
	 *
	 * @return array<string, string>
	 */
	public static function read(string $path): array {
		// Numeric set names ("1942") are integer keys: names stay as read.
		return array_column(Tsv::read($path, self::COLUMNS), 1, 0);
	}
}
