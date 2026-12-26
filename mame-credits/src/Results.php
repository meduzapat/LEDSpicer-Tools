<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Tsv;

/**
 * A results file of one MAME version: one row per set, resumable, sorted by set on save.
 */
final class Results {

	/// Stable column order; values a run does not resolve stay empty.
	public const COLUMNS = [
		'set', 'status', 'reason', 'family', 'method', 'driver_status', 'bios',
		'cpu', 'space', 'address', 'size', 'encoding', 'max_credits', 'coins_per_credit', 'credit_scope',
		'profile', 'start_field', 'start_cost',
		'freeplay', 'freeplay_default', 'dips', 'requires', 'lockout_suspected', 'power_cycle', 'candidates', 'verified',
		'elapsed', 'date',
	];

	/// Columns of the playing pass (playing.tsv): the byte that tells play from attract, its value in each, the continue
	/// countdowns (per player "|" separated), and the seconds from the coin to each of the two games' end.
	public const PLAYING = ['set', 'status', 'reason', 'cpu', 'space', 'address', 'idle', 'playing', 'continue', 'ended', 'candidates', 'elapsed'];

	/** @var array<string, array<string, string>> rows keyed by set, then column. */
	private array $rows = [];

	/** @var resource append handle, every finished row is on disk immediately. */
	private $journal;

	/**
	 * @param string[] $columns
	 */
	public function __construct(private readonly string $path, private readonly array $columns = self::COLUMNS) {
		if (is_file($path)) {
			$this->rows = self::read($path, $columns);
			if (self::dateless($path, $columns))
				Tsv::write($path, $columns, $this->rows);
		}
		else
			file_put_contents($path, Tsv::line($columns));
		$this->journal = fopen($path, 'a');
	}

	/**
	 * Rows of a results file without opening it for writing, e.g. another MAME version's.
	 *
	 * @param string[] $columns
	 * @return array<string, array<string, string>>
	 */
	public static function read(string $path, array $columns = self::COLUMNS): array {
		$dateless = self::dateless($path, $columns);
		$rows     = [];
		foreach (Tsv::read($path, $dateless ? array_slice($columns, 0, -1) : $columns) as $row)
			$rows[$row[0]] = array_combine($columns, $dateless ? [...$row, ''] : $row);
		return $rows;
	}

	/**
	 * A results file written before the date column: its rows have none.
	 *
	 * @param string[] $columns
	 */
	private static function dateless(string $path, array $columns): bool {
		return $columns === self::COLUMNS && rtrim((new \SplFileObject($path))->fgets(), "\n") === implode("\t", array_slice(self::COLUMNS, 0, -1));
	}

	/**
	 * @return array<string, string>|null
	 */
	public function row(string $set): ?array {
		return $this->rows[$set] ?? null;
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	public function rows(): array {
		return $this->rows;
	}

	/**
	 * Stores a row; a later row for the same set replaces the earlier one.
	 *
	 * @param array<string, string> $values known columns only, the rest are left empty.
	 */
	public function add(array $values): void {
		$unknown = array_diff_key($values, array_flip($this->columns));
		if ($unknown)
			throw new \UnexpectedValueException('Unknown result columns: ' . implode(', ', array_keys($unknown)));
		$row = array_merge(array_fill_keys($this->columns, ''), $values);
		// When the result was found: a seed changed since makes it outdated.
		if ($this->columns === self::COLUMNS)
			$row['date'] = date('Y-m-d H:i:s');
		$this->rows[$row['set']] = $row;
		fwrite($this->journal, Tsv::line($row));
	}

	/**
	 * Forgets a set's row, e.g. one that is skipped now; the file changes on save().
	 */
	public function remove(string $set): void {
		unset($this->rows[$set]);
	}

	/**
	 * Rewrites the file sorted and without superseded rows.
	 */
	public function save(): void {
		fclose($this->journal);
		ksort($this->rows, SORT_STRING);
		Tsv::write($this->path, $this->columns, $this->rows);
		$this->journal = fopen($this->path, 'a');
	}

	/**
	 * @return array<string, int> row count per "status:reason", and per "verified:value" of successes
	 *                            ("verified:" not verified yet) in a file with that column.
	 */
	public function summary(): array {
		$counts = [];
		foreach ($this->rows as $row) {
			$keys = ["{$row['status']}:{$row['reason']}"];
			if ($row['status'] === Status::Success->value && isset($row['verified']))
				$keys[] = "verified:{$row['verified']}";
			foreach ($keys as $key)
				$counts[$key] = ($counts[$key] ?? 0) + 1;
		}
		ksort($counts);
		return $counts;
	}
}
