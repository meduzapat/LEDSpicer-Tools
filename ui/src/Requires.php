<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\MameCredits\Results;

/**
 * The DIP settings each profiler result was found with, its dat's requires=: the Deployment needs them too, or the
 * plugin reads the counter wrong.
 */
final class Requires {

	/**
	 * The required DIPs by set and the setting each needs, by DIP key. The DIPs come from -listxml once per results
	 * file, kept in the cache's requires.tsv.
	 *
	 * @param string $results the version's results.tsv.
	 * @param string $dump the -listxml dump, as Index::dump gives it.
	 * @param string $cache the version's cache directory, with Index's index.tsv.
	 * @return array<string, array{dips: list<ShapeDip>, settings: array<string, int>}>
	 */
	public static function load(string $results, string $dump, string $cache): array {
		if (!is_file($results))
			return [];
		// Setting name by DIP key, ":<tag>/<mask>" with the mask in decimal as ShapeDip keys it.
		$wanted = [];
		foreach (Results::read($results) as $set => $row) {
			foreach (array_filter(explode(';', $row['requires'])) as $require) {
				if (!preg_match('#^(.+)/([0-9a-f]+)=(.+)$#', $require, $part))
					throw new \UnexpectedValueException("$set: requires=$require");
				$wanted[$set][$part[1] . '/' . hexdec($part[2])] = $part[3];
			}
		}
		$path = "$cache/requires.tsv";
		// index.tsv is rebuilt with the dump.
		if (!is_file($path) || filemtime($path) < max(filemtime($results), filemtime("$cache/index.tsv")))
			self::build($path, $dump, $wanted);
		$found = ShapeDip::read($path);
		$sets  = [];
		foreach ($wanted as $set => $names) {
			$sets[$set] = ['dips' => $found[$set]['dips'] ?? [], 'settings' => []];
			foreach ($sets[$set]['dips'] as $dip) {
				$value = array_search($names[$dip->key()], $dip->settings, true);
				if ($value === false)
					throw new \UnexpectedValueException("$set: no setting {$names[$dip->key()]} for {$dip->name}");
				$sets[$set]['settings'][$dip->key()] = $value;
			}
			if (count($sets[$set]['settings']) !== count($names))
				throw new \UnexpectedValueException("$set: required DIPs missing from -listxml: " . implode(', ', array_keys(array_diff_key($names, $sets[$set]['settings']))));
		}
		return $sets;
	}

	/**
	 * Writes the cache rows of the wanted DIPs: one pass over the dump, only the sets that require any.
	 *
	 * @param array<string, array<string, string>> $wanted
	 */
	private static function build(string $path, string $dump, array $wanted): void {
		$rows   = [];
		$reader = new \XMLReader();
		$reader->open($dump);
		while ($reader->read() && $reader->name !== 'machine');
		while ($reader->name === 'machine') {
			if (isset($wanted[$reader->getAttribute('name')])) {
				$machine = $reader->expand();
				$keys    = $wanted[$machine->getAttribute('name')];
				$rows    = [...$rows, ...array_filter(
					ShapeDip::rows($machine, ['requires' => '/./']),
					fn(array $row): bool => isset($keys[":$row[6]/$row[7]"])
				)];
			}
			$reader->next('machine');
		}
		$reader->close();
		Tsv::write($path, ShapeDip::COLUMNS, $rows);
	}
}
