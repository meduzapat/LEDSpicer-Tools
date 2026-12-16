<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * nplayers.ini (nplayers.arcadebelgium.be): whether players play at the same time or take turns.
 */
final class Nplayers {

	/// MAME release from the header comment, e.g. "0.278"; empty when the file has none.
	public readonly string $version;

	/** @var array<string, string> "sim" or "alt" keyed by set name; mixed entries ("4P alt / 2P sim") are left out. */
	private array $modes = [];

	public function __construct(string $path) {
		$version = '';
		foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
			$line = rtrim($line, "\r");
			if (preg_match('/^;; NPlayers (\d+\.\d+)/', $line, $match))
				$version = $match[1];
			elseif (preg_match('/^([^;=]+)=\d+P (sim|alt)$/', $line, $match))
				$this->modes[$match[1]] = $match[2];
		}
		$this->version = $version;
	}

	public function mode(string $name): ?string {
		return $this->modes[$name] ?? null;
	}
}
