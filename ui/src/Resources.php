<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;

/**
 * Where Deploy finds each set's resources (artwork, videos...): <work>/config/resources.tsv, type and source
 * directory per row, several sources of a type tried in order.
 */
final class Resources {

	public const TYPES = [
		'artpreview', 'artwork', 'bosses', 'cabinets', 'covers', 'cpanel', 'ends', 'extra', 'flyers', 'gameover', 'howto',
		'icons', 'logo', 'manuals', 'marquees', 'movies', 'pcb', 'scores', 'select', 'snap', 'titles', 'versus', 'warning',
		'wheel',
	];

	private const COLUMNS = ['type', 'source'];

	private readonly string $path;

	public function __construct(string $work) {
		$this->path = "$work/config/resources.tsv";
	}

	/**
	 * @return list<array{string, string}> type and source, in order.
	 */
	public function rows(): array {
		return is_file($this->path) ? Tsv::read($this->path, self::COLUMNS) : [];
	}

	/**
	 * @param list<array{string, string}> $rows rows without a source are left out.
	 */
	public function save(array $rows): void {
		$rows = array_values(array_filter($rows, fn(array $row): bool => trim($row[1]) !== ''));
		foreach ($rows as [$type])
			if (!in_array($type, self::TYPES, true))
				throw new \InvalidArgumentException("Unknown resource type $type");
		if (!is_dir(dirname($this->path)))
			mkdir(dirname($this->path), 0777, true);
		Tsv::write($this->path, self::COLUMNS, array_map(fn(array $row): array => [$row[0], rtrim(trim($row[1]), '/')], $rows));
	}

	/**
	 * Sources by type, in order.
	 *
	 * @return array<string, string[]>
	 */
	public function sources(): array {
		$sources = [];
		foreach ($this->rows() as [$type, $source])
			$sources[$type][] = $source;
		return $sources;
	}
}
