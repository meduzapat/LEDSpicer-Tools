<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;

/**
 * A profiler results.tsv, read with whatever columns its header names.
 */
final class ResultsTable {

	/** @var string[] */
	public readonly array $columns;

	/** @var array<string, array<string, string>> rows by set, then column. */
	public readonly array $rows;

	public function __construct(public readonly string $path) {
		$this->columns = explode("\t", rtrim((new \SplFileObject($path))->fgets(), "\n"));
		$rows          = [];
		foreach (Tsv::read($path, $this->columns) as $row)
			$rows[$row[0]] = array_combine($this->columns, $row);
		$this->rows = $rows;
	}

	/**
	 * Version folders ("mame_0264") of the working directory that hold results, newest first.
	 *
	 * @return string[]
	 */
	public static function folders(string $work): array {
		return array_map('basename', array_map('dirname', array_reverse(glob("$work/results/mame_*/results.tsv"))));
	}

	public static function open(string $work, string $folder): self {
		if (!in_array($folder, self::folders($work), true))
			throw new \InvalidArgumentException("No results for $folder");
		return new self("$work/results/$folder/results.tsv");
	}

	/**
	 * @return array<string, int> rows by "status:reason", most first.
	 */
	public function counts(): array {
		$counts = array_count_values(array_map(fn(array $row): string => "$row[status]:$row[reason]", $this->rows));
		arsort($counts);
		return $counts;
	}
}
