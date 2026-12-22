<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Coinage;
use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\Tsv;

/**
 * What the tools know of a MAME version's machines, cached in its folder because -listxml is slow and large: the
 * -listxml dump itself (gzip) and the tables one pass over it writes. All are rebuilt together when one is missing,
 * older than the binary or of other columns.
 */
final class Index {

	public const DUMP = 'listxml.xml.gz';

	private const TITLES = ['set', 'title', 'year', 'manufacturer'];

	/**
	 * @return array<string, Machine> keyed by set name, in -listxml order.
	 */
	public static function load(Mame $mame, string $cacheDir): array {
		self::refresh($mame, $cacheDir);
		$machines = [];
		foreach (Tsv::read("$cacheDir/index.tsv", Machine::FIELDS) as $row) {
			$machine = Machine::fromRow($row);
			$machines[$machine->name] = $machine;
		}
		return $machines;
	}

	/**
	 * @return array<string, array{title: string, year: string, manufacturer: string}> by set.
	 */
	public static function titles(Mame $mame, string $cacheDir): array {
		self::refresh($mame, $cacheDir);
		$titles = [];
		foreach (Tsv::read("$cacheDir/titles.tsv", self::TITLES) as [$set, $title, $year, $manufacturer])
			$titles[$set] = ['title' => $title, 'year' => $year, 'manufacturer' => $manufacturer];
		return $titles;
	}

	/**
	 * The -listxml dump, for tools that read it whole (the gameData generator): a path XMLReader opens as is.
	 */
	public static function dump(Mame $mame, string $cacheDir): string {
		self::refresh($mame, $cacheDir);
		return "compress.zlib://$cacheDir/" . self::DUMP;
	}

	/**
	 * Rebuilds every table from one -listxml pass when one is stale. Each file is written atomically: a reader
	 * never sees half of it, a second rebuild at the same time only repeats the work.
	 */
	public static function refresh(Mame $mame, string $cacheDir): void {
		$tables = [
			'index.tsv'   => [Machine::FIELDS, fn(\DOMElement $machine): array => [Machine::fromXml($machine)->toRow()]],
			'shapes.tsv'  => [ShapeDip::COLUMNS, ShapeDip::rows(...)],
			'coinage.tsv' => [Coinage::COLUMNS, fn(\DOMElement $machine): array => [[$machine->getAttribute('name'), Coinage::fromXml($machine)]]],
			'titles.tsv'  => [self::TITLES, fn(\DOMElement $machine): array => [[
				$machine->getAttribute('name'),
				(string) $machine->getElementsByTagName('description')->item(0)?->textContent,
				(string) $machine->getElementsByTagName('year')->item(0)?->textContent,
				(string) $machine->getElementsByTagName('manufacturer')->item(0)?->textContent,
			]]],
		];
		$built = filemtime($mame->binary);
		$fresh = fn(string $path, array $columns): bool
			=> is_file($path) && filemtime($path) >= $built && rtrim((new \SplFileObject($path))->fgets()) === implode("\t", $columns);
		if (array_filter(array_keys($tables), fn(string $name): bool => !$fresh("$cacheDir/$name", $tables[$name][0])) === [])
			return;
		if (!is_dir($cacheDir))
			mkdir($cacheDir, 0777, true);
		$dump = "$cacheDir/" . self::DUMP;
		if (!is_file($dump) || filemtime($dump) < $built) {
			$temp = tempnam($cacheDir, 'listxml-');
			$mame->writeListXml($temp);
			exec('gzip -1 -f ' . escapeshellarg($temp), result_code: $status);
			if ($status !== 0)
				throw new \RuntimeException("gzip $temp failed");
			chmod("$temp.gz", 0644);
			rename("$temp.gz", $dump);
		}
		$rows   = array_fill_keys(array_keys($tables), []);
		$reader = new \XMLReader();
		$reader->open("compress.zlib://$dump");
		while ($reader->read() && $reader->name !== 'machine');
		while ($reader->name === 'machine') {
			$machine = $reader->expand();
			foreach ($tables as $name => [, $rowsOf])
				array_push($rows[$name], ...$rowsOf($machine));
			$reader->next('machine');
		}
		$reader->close();
		foreach ($tables as $name => [$columns])
			Tsv::write("$cacheDir/$name", $columns, $rows[$name]);
	}
}
