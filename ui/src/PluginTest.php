<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;

/**
 * Plugin tests by hand at the MAME window: <work>/plugin-test/ while one runs (MAME with the coinop plugin and tap.php
 * writing the plugin's lines to "events"), <work>/results/<version>/plugin-tests.tsv with the last test of every set.
 */
final class PluginTest {

	/// Port the plugin listens on unless its settings say otherwise (coinop/init.lua).
	public const PORT = 16163;

	/// Outcomes besides pass by row kind (the row key without its number), code => label; any row can also be
	/// "other:<text>". A set passes with every row pass.
	public const OUTCOMES = [
		'header' => ['wrong_players' => 'Wrong players', 'wrong_slots' => 'Wrong coin slots', 'wrong_price' => 'Wrong price'],
		'boot'   => ['garbage' => 'Garbage before settling', 'wrong_value' => 'Wrong start value'],
		'coin'   => ['no_coin' => 'No coin detected', 'no_rise' => "Credits don't rise", 'wrong_amount' => 'Wrong amount', 'no_player' => "Slot doesn't exist"],
		'start'  => ['no_started' => 'Start not detected', 'no_press' => 'Started without a press', 'not_taken' => 'Credits not taken', 'wrong_player' => 'Wrong player', 'no_player' => "Player doesn't exist"],
		'timer'  => ['never' => 'Never starts the game'],
		'pool'   => ['no_repeat' => 'No repeat start'],
	];

	/// by: hand here, auto for the automated tester; outcomes: JSON, outcome by row key.
	private const RESULTS = ['set', 'by', 'date', 'result', 'outcomes', 'notes'];

	private readonly string $session;

	public function __construct(private readonly string $work) {
		$this->session = "$work/plugin-test";
	}

	/**
	 * A row's label from its key alone, for tests whose header is gone.
	 */
	public static function label(string $key): string {
		$number = ltrim($key, 'a..z');
		return match (rtrim($key, '0123456789')) {
			'header' => 'Header',
			'boot'   => 'Boot',
			'coin'   => "Coin slot $number",
			'start'  => "Start P$number",
			'timer'  => 'Timer',
			'pool'   => 'Coin during play',
		};
	}

	/**
	 * The label of an outcome code of a row key: Pass, the kind's label, or Other's text.
	 */
	public static function outcome(string $key, string $code): string {
		return match (true) {
			$code === 'pass'                  => 'Pass',
			str_starts_with($code, 'other:') => 'Other: ' . substr($code, 6),
			default                           => self::OUTCOMES[rtrim($key, '0123456789')][$code],
		};
	}

	/**
	 * The set's credits.dat entry as key => value: every set and family line before it, its lines after; null when
	 * the dat has no entry for the set.
	 *
	 * @return ?array<string, string>
	 */
	public static function entry(string $dat, string $set): ?array {
		foreach (preg_split('/\n\n+/', preg_replace('/^;.*\n/m', '', file_get_contents($dat))) as $block) {
			preg_match_all('/^([^=\s]+):$/m', $block, $names);
			if (in_array($set, $names[1], true)) {
				preg_match_all('/^(\w+)=(.*)$/m', $block, $lines);
				return array_combine($lines[1], $lines[2]);
			}
		}
		return null;
	}

	/**
	 * The sets a credits.dat has an entry for, in file order; family entries ("@name:") are not sets.
	 *
	 * @return string[]
	 */
	public static function sets(string $dat): array {
		preg_match_all('/^(\w+):$/m', file_get_contents($dat), $names);
		return $names[1];
	}

	/**
	 * The plugin's port from its settings, <homepath>/coinop/plugin.cfg.
	 */
	public static function port(string $homepath): int {
		$settings = "$homepath/coinop/plugin.cfg";
		return is_file($settings) ? (int) json_decode(file_get_contents($settings), true, flags: JSON_THROW_ON_ERROR)['port'] : self::PORT;
	}

	/**
	 * @return ?array{set: string, version: string, profile: string, open: bool} the session, null when none.
	 */
	public function active(): ?array {
		if (!is_file("$this->session/pid"))
			return null;
		[$set, $version, $profile] = explode("\n", file_get_contents("$this->session/test"));
		return ['set' => $set, 'version' => $version, 'profile' => $profile, 'open' => Detached::alive($this->session)];
	}

	/**
	 * Opens the set in a MAME window with the coinop plugin, playing a fresh copy of the set's seed; tap.php connects
	 * to the plugin, reconnecting after a reset, until MAME quits. The session keeps its events across launches.
	 */
	public function launch(string $set, string $version, string $profile, string $mame, int $port, string $seeds): void {
		$active = $this->active();
		if ($active !== null && ($active['set'] !== $set || $active['open']))
			throw new \LogicException("Testing $active[set]: save or skip it first");
		if (!preg_match('/^\w+$/', $set))
			throw new \InvalidArgumentException("Not a set name: $set");
		exec('rm -rf ' . escapeshellarg("$this->session/nvram") . ' ' . escapeshellarg("$this->session/cfg"));
		mkdir("$this->session/nvram", 0777, true);
		mkdir("$this->session/cfg");
		if (is_dir("$seeds/nvram/$set"))
			exec('cp -a ' . escapeshellarg("$seeds/nvram/$set") . ' ' . escapeshellarg("$this->session/nvram/"));
		if (is_file("$seeds/cfg/$set.cfg"))
			copy("$seeds/cfg/$set.cfg", "$this->session/cfg/$set.cfg");
		file_put_contents("$this->session/test", "$set\n$version\n$profile");
		Detached::start($this->session, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window -plugin coinop'
			. ' -nvram_directory ' . escapeshellarg("$this->session/nvram") . ' -cfg_directory ' . escapeshellarg("$this->session/cfg") . ') > log 2>&1 &'
			. ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=' . escapeshellarg(date_default_timezone_get()) . ' ' . escapeshellarg(dirname(__DIR__) . '/tap.php') . " $port \$! >> events; wait");
	}

	/**
	 * What the plugin said: its last header, last credits, coins by slot and starts by player; the checklist rows
	 * the header and profile call for, each with whether its fact was seen; MAME's output and the event lines.
	 *
	 * @return array{header: ?string, players: array<string, array{?string, int, int}>,
	 *     rows: array<string, array{string, string, bool}>, events: string, log: string}
	 */
	public function state(): array {
		$active  = $this->active();
		$events  = is_file("$this->session/events") ? file_get_contents("$this->session/events") : '';
		$header  = $credits = $boot = null;
		$coins   = $started = [];
		// Lines are "HH:MM:SS <what the plugin said>".
		foreach (explode("\n", $events) as $line) {
			$fact = explode(' ', substr($line, 9));
			if ($fact[0] === 'rom')
				$header = substr($line, 9);
			elseif ($fact[0] === 'credits') {
				$credits = $fact[1];
				$boot  ??= $credits;
			}
			elseif ($fact[0] === 'coin')
				$coins[(int) $fact[1]] = ($coins[(int) $fact[1]] ?? 0) + 1;
			elseif ($fact[0] === 'started')
				$started[(int) $fact[1]] = ($started[(int) $fact[1]] ?? 0) + 1;
		}
		return [
			'header'  => $header,
			'players' => $header === null ? [] : self::players(self::entries($header), $credits, $coins, $started),
			'rows'    => $header === null ? [] : self::rows(self::entries($header), $active['profile'], $boot, $coins, $started),
			'events'  => $events,
			'log'     => is_file("$this->session/log") ? file_get_contents("$this->session/log") : '',
		];
	}

	/**
"	 * The header's key=value entries.
	 *
	 * @return array<string, string>
	 */
	private static function entries(string $header): array {
		preg_match_all('/ (\w+)=(\S+)/', $header, $entries);
		return array_combine($entries[1], $entries[2]);
	}

	/**
	 * Credits, coins and starts by player ("shared" for player 0): coins by their slot's player in coin=, credits
	 * on the shared row unless counted per player.
	 *
	 * @param array<string, string> $entries
	 * @param array<int, int> $coins
	 * @param array<int, int> $started
	 * @return array<string, array{?string, int, int}>
	 */
	private static function players(array $entries, ?string $credits, array $coins, array $started): array {
		$counts  = $credits === null ? [] : explode(',', $credits);
		$players = [];
		foreach (explode(',', $entries['coin']) as $slot => $input) {
			$player             = (int) explode(':', $input)[1];
			$players[$player] ??= [null, 0, 0];
			$players[$player][1] += $coins[$slot + 1] ?? 0;
		}
		foreach ($started as $player => $count)
			$players[$player] = [null, $players[$player][1] ?? 0, $count];
		foreach ($counts as $index => $count)
			$players[count($counts) === 1 ? 0 : $index + 1][0] = $count;
		ksort($players);
		$named = [];
		foreach ($players as $player => $row)
			$named[$player === 0 ? 'shared' : "P$player"] = $row + [null, 0, 0];
		return $named;
	}

	/**
	 * Checklist by key: label, what to look for, seen.
	 *
	 * @param array<string, string> $entries
	 * @param array<int, int> $coins
	 * @param array<int, int> $started
	 * @return array<string, array{string, string, bool}>
	 */
	public static function rows(array $entries, string $profile, ?string $boot, array $coins, array $started): array {
		$rows    = ['header' => ['Header matches the game', 'players, coin slots, price', false]];
		if ($profile !== 'extend')
			$rows['boot'] = ['Boot shows credits 0', 'no garbage before the game settles', $boot !== null && !array_filter(explode(',', $boot))];
		foreach (explode(',', $entries['coin']) as $slot => $input) {
			$slot++;
			$rows["coin$slot"] = ["Coin slot $slot", "coin $slot, credits up by the coinage (" . strtok($input, ':') . ')', isset($coins[$slot])];
		}
		$players = $entries['begin'] === 'coin' ? [1] : array_unique(array_map(fn(string $begin): int => (int) explode(':', $begin)[1], explode(',', $entries['begin'])));
		foreach ($players as $player)
			$rows["start$player"] = match ($profile) {
				'coin'   => ["Coin starts P$player", "started $player with no start press", isset($started[$player])],
				'extend' => ["P$player joins after a coin", "started $player on the start press", isset($started[$player])],
				default  => ["Start P$player", "started $player, credits down by the price", isset($started[$player])],
			};
		$rows += match ($profile) {
			'press_timer' => ['timer' => ['Timer starts the game', 'started with no start press', false]],
			'pool'        => ['pool' => ['Coin during play', 'started again for the playing player', (bool) array_filter($started, fn(int $count): bool => $count > 1)]],
			default       => [],
		};
		return $rows;
	}

	/**
	 * Records the session's outcomes as the set's test, replacing its last one, and ends it: pass with every row
	 * pass, fail with any other outcome; rows may stay open only beside a failed one.
	 *
	 * @param array<string, string> $outcomes outcome code by row key, over the seen rows' pass; saved in row order.
	 * @param array<string, string> $others Other's text by row key.
	 */
	public function save(array $outcomes, array $others, string $notes): void {
		$active = $this->active();
		$this->idle($active);
		$outcomes = array_merge(array_map(fn(array $row): string => $row[2] ? 'pass' : '', $this->state()['rows']), $outcomes);
		foreach ($outcomes as $key => $code) {
			if ($code === 'other')
				$outcomes[$key] = 'other:' . (self::line($others[$key] ?? '') ?: throw new \InvalidArgumentException("$key: Other needs a text"));
			elseif ($code !== '' && $code !== 'pass' && !isset(self::OUTCOMES[rtrim($key, '0123456789')][$code]))
				throw new \InvalidArgumentException("$key: unknown outcome $code");
		}
		$failed = array_diff($outcomes, ['', 'pass']);
		if (!$failed && in_array('', $outcomes, true))
			throw new \LogicException('Mark every open row first: ' . implode(', ', array_keys($outcomes, '', true)));
		$path = $this->path($active['version']);
		$rows = is_file($path) ? array_filter(Tsv::read($path, self::RESULTS), fn(array $row): bool => $row[0] !== $active['set']) : [];
		$rows[] = [$active['set'], 'hand', date('Y-m-d H:i'), $failed ? 'fail' : 'pass', json_encode(array_diff($outcomes, ['']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), self::line($notes)];
		Tsv::write($path, self::RESULTS, $rows);
		$this->discard();
	}

	/**
	 * Text on one line, as a TSV field holds it.
	 */
	private static function line(string $text): string {
		return preg_replace('/\s+/', ' ', trim($text));
	}

	public function path(string $version): string {
		return "$this->work/results/$version/plugin-tests.tsv";
	}

	/**
	 * Ends the session without a result, killing MAME first when it still runs; the set's last test stays.
	 */
	public function skip(): void {
		if ($this->active()['open']) {
			$this->stop();
			for ($wait = 0; $this->active()['open']; $wait++) {
				if ($wait === 100)
					throw new \RuntimeException('MAME did not quit');
				usleep(50000);
			}
		}
		$this->discard();
	}

	public function discard(): void {
		$this->idle($this->active());
		exec('rm -rf ' . escapeshellarg($this->session));
		// PHP's stat cache still holds the files rm took.
		clearstatcache();
	}

	/**
	 * Kills MAME, which can ignore SIGTERM; nothing is lost, its NVRAM is a throwaway copy. tap.php sees the
	 * connection close and ends with it.
	 */
	public function stop(): void {
		exec('pkill -KILL -x mame -s ' . (int) file_get_contents("$this->session/pid"));
	}

	/**
	 * The version's tested sets, newest first, outcomes decoded.
	 *
	 * @return array<string, array{set: string, by: string, date: string, result: string, outcomes: array<string, string>, notes: string}>
	 */
	public function results(string $version): array {
		$path = $this->path($version);
		$rows = [];
		foreach (is_file($path) ? array_reverse(Tsv::read($path, self::RESULTS)) : [] as $row) {
			$row = array_combine(self::RESULTS, $row);
			$row['outcomes'] = json_decode($row['outcomes'], true, flags: JSON_THROW_ON_ERROR);
			$rows[$row['set']] = $row;
		}
		return $rows;
	}

	/**
	 * Fails while MAME runs: the session's files are in use.
	 */
	private function idle(?array $active): void {
		if ($active['open'])
			throw new \LogicException("MAME is still running $active[set]: quit it first");
	}
}
