<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * Whether the profiler can set a set's coinage to 1 coin 1 credit by itself: every coinage DIP switch (names and the
 * setting as patterns.dips and patterns.coin1 in mame-credits/lua/patterns.lua) has that setting. Otherwise the game's
 * own menu may have it.
 */
final class Coinage {

	/// A set's coinage: every coinage switch has 1 coin 1 credit, some lack it, or it has no coinage switch.
	public const AUTOMATIC = 'automatic';
	public const NO_1C1C   = 'no_1c1c';
	public const NONE      = 'none';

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
	 * Coinage by set, from the cache MameCredits\Index builds.
	 *
	 * @return array<string, string>
	 */
	public static function read(string $path): array {
		// Numeric set names ("1942") are integer keys: names stay as read.
		return array_column(Tsv::read($path, self::COLUMNS), 1, 0);
	}
}
