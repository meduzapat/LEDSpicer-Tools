<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * A gameData v2 file as published: what the other tools read of it.
 */
final class GameDataFile {

	/**
	 * Players (ps) by set; a K line takes its M's unless it has its own.
	 *
	 * @return array<string, int>
	 */
	public static function players(string $path): array {
		$players = [];
		$parent  = 0;
		foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
			if (!preg_match('/^<([MK]) n="([^"]+)"(?:.* ps="(\d+)")?/', $line, $match))
				continue;
			$ps = isset($match[3]) ? (int) $match[3] : null;
			if ($match[1] === 'M')
				$parent = $ps ?? throw new \UnexpectedValueException("$path: $match[2] has no ps");
			$players[$match[2]] = $ps ?? $parent;
		}
		return $players;
	}
}
