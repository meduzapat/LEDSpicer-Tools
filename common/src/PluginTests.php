<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * Plugin test results of one MAME version, <work>/results/<version folder>/plugin-tests.tsv: one row per set, the
 * last test, by hand (Tools UI) or auto (the profiler's plugin test mode).
 */
final class PluginTests {

	/// Outcome codes by row kind (the row key without its number), with their labels; every row also takes "pass"
	/// and "other:<text>".
	public const OUTCOMES = [
		'header' => ['wrong_players' => 'Wrong players', 'wrong_slots' => 'Wrong coin slots', 'wrong_price' => 'Wrong price'],
		'boot'   => ['garbage' => 'Garbage before settling', 'wrong_value' => 'Wrong start value'],
		'coin'   => ['no_coin' => 'No coin detected', 'no_rise' => "Credits don't rise", 'wrong_amount' => 'Wrong amount', 'no_player' => "Slot doesn't exist"],
		'start'  => ['no_started' => 'Start not detected', 'no_press' => 'Started without a press', 'not_taken' => 'Credits not taken', 'wrong_player' => 'Wrong player', 'no_player' => "Player doesn't exist"],
		'timer'  => ['never' => 'Never starts the game'],
		'pool'   => ['no_repeat' => 'No repeat start'],
	];

	/// by: hand or auto; outcomes: JSON, outcome by row key, in row order.
	private const COLUMNS = ['set', 'by', 'date', 'result', 'outcomes', 'notes'];

	public function __construct(public readonly string $path) {}

	/**
	 * The tested sets, newest first, outcomes decoded.
	 *
	 * @return array<string, array{set: string, by: string, date: string, result: string, outcomes: array<string, string>, notes: string}>
	 */
	public function rows(): array {
		$rows = [];
		foreach (is_file($this->path) ? array_reverse(Tsv::read($this->path, self::COLUMNS)) : [] as $row) {
			$row = array_combine(self::COLUMNS, $row);
			$row['outcomes'] = json_decode($row['outcomes'], true, flags: JSON_THROW_ON_ERROR);
			// Numeric set names ("1942") become integer keys: the name stays in the row.
			$rows[$row['set']] = $row;
		}
		return $rows;
	}

	/**
	 * Records a set's test, replacing its last one: pass with every outcome pass, fail with any other.
	 *
	 * @param array<string, string> $outcomes outcome code by row key, in row order; open rows left out.
	 */
	public function put(string $set, string $by, array $outcomes, string $notes): void {
		foreach ($outcomes as $key => $code) {
			if ($code !== 'pass' && !str_starts_with($code, 'other:') && !isset(self::OUTCOMES[rtrim($key, '0123456789')][$code]))
				throw new \InvalidArgumentException("$key: unknown outcome $code");
		}
		$rows   = is_file($this->path) ? array_filter(Tsv::read($this->path, self::COLUMNS), fn(array $row): bool => $row[0] !== $set) : [];
		$rows[] = [
			$set, $by, date('Y-m-d H:i'), array_diff($outcomes, ['pass']) ? 'fail' : 'pass',
			json_encode($outcomes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), self::line($notes),
		];
		if (!is_dir(dirname($this->path)))
			mkdir(dirname($this->path), 0755, true);
		Tsv::write($this->path, self::COLUMNS, $rows);
	}

	/**
	 * Text on one line, as a TSV field holds it.
	 */
	public static function line(string $text): string {
		return preg_replace('/\s+/', ' ', trim($text));
	}
}
