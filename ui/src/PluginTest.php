<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\PluginTests;

/**
 * Plugin tests by hand at the MAME window: <work>/plugin-test/ while one runs (MAME with the coinop plugin and tap.php
 * writing the plugin's lines to "events"), <work>/results/<version>/plugin-tests.tsv with the last test of every set.
 */
final class PluginTest {

	/// Port the plugin listens on unless its settings say otherwise (coinop/init.lua).
	public const PORT = 16163;

	/// MAME's default keys for the inputs a header names; a remapped key is the user's to know.
	private const KEYS = [
		'COIN1'      => '5',         'COIN2'      => '6',        'COIN3'      => '7',     'COIN4'      => '8',
		'START1'     => '1',         'START2'     => '2',        'START3'     => '3',     'START4'     => '4',
		'P1_BUTTON1' => 'Left Ctrl', 'P1_BUTTON2' => 'Left Alt', 'P1_BUTTON3' => 'Space', 'P1_BUTTON4' => 'Left Shift',
		'P2_BUTTON1' => 'A',         'P2_BUTTON2' => 'S',        'P2_BUTTON3' => 'Q',     'P2_BUTTON4' => 'W',
	];

	/// What a profile means for the tester.
	private const PROFILES = [
		'press'       => 'A start button spends the credits and starts the player.',
		'press_timer' => 'A start button starts the player; left alone, a timer starts the game by itself.',
		'coin'        => 'The coin itself starts the game: there is no start button.',
		'extend'      => 'Coins buy health or time; a start button joins a player after a coin.',
		'pool'        => 'Coins during play turn into lives for the player at once.',
	];

	/// Outcomes besides pass by row kind (the row key without its number), code => label; any row can also be
	/// "other:<text>". A set passes with every row pass.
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
			default                           => PluginTests::OUTCOMES[rtrim($key, '0123456789')][$code],
		};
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
		[$set, $version, $profile, $back] = explode("\n", file_get_contents("$this->session/test"));
		return ['set' => $set, 'version' => $version, 'profile' => $profile, 'back' => $back, 'open' => Detached::alive($this->session)];
	}

	/**
	 * Opens the set in a MAME window with the coinop plugin, playing a fresh copy of the set's Deployment files (MAME's
	 * own nvram and cfg), so the test plays what the cabinet runs without changing it; tap.php connects to the plugin,
	 * reconnecting after a reset, until MAME quits. The session keeps its events across launches.
	 */
	public function launch(string $set, string $version, string $profile, string $mame, int $port, string $nvram, string $cfg, string $back): void {
		$active = $this->active();
		if ($active !== null && ($active['set'] !== $set || $active['open']))
			throw new \LogicException("Testing $active[set]: save or skip it first");
		if (!preg_match('/^\w+$/', $set))
			throw new \InvalidArgumentException("Not a set name: $set");
		exec('rm -rf ' . escapeshellarg("$this->session/nvram") . ' ' . escapeshellarg("$this->session/cfg"));
		mkdir("$this->session/nvram", 0777, true);
		mkdir("$this->session/cfg");
		if (is_dir("$nvram/$set"))
			exec('cp -a ' . escapeshellarg("$nvram/$set") . ' ' . escapeshellarg("$this->session/nvram/"));
		if (is_file("$cfg/$set.cfg"))
			copy("$cfg/$set.cfg", "$this->session/cfg/$set.cfg");
		file_put_contents("$this->session/test", "$set\n$version\n$profile\n$back");
		Detached::start($this->session, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window -plugin coinop'
			. ' -nvram_directory ' . escapeshellarg("$this->session/nvram") . ' -cfg_directory ' . escapeshellarg("$this->session/cfg") . ') > log 2>&1 &'
			. ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=' . escapeshellarg(date_default_timezone_get()) . ' ' . escapeshellarg(dirname(__DIR__) . '/tap.php') . " $port \$! >> events; wait");
	}

	/**
	 * What the plugin said: its last header, last credits, coins by slot (games without a counter only) and starts
	 * by player; the checklist rows the header and profile call for, each with whether its fact was seen; MAME's
	 * output and the event lines.
	 *
	 * @return array{header: ?string, counter: bool, players: array<string, array{?string, int, int}>,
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
			'counter' => $boot !== null,
			'players' => $header === null ? [] : self::players(self::entries($header), $credits, $coins, $started),
			'rows'    => $header === null ? [] : self::rows(self::entries($header), $active['profile'], $boot, $coins, $started),
			'explain' => $header === null ? [] : self::explain(self::entries($header), $active['profile']),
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
	 * The header in plain sentences, for a tester who does not read the protocol.
	 *
	 * @param array<string, string> $entries
	 * @return string[]
	 */
	public static function explain(array $entries, string $profile): array {
		$slots    = explode(',', $entries['coin']);
		$shared   = str_ends_with($slots[0], ':0');
		$lines    = [count($slots) . ' coin ' . (count($slots) === 1 ? 'slot' : 'slots') . ' ('
			. implode(', ', array_map(fn(string $slot): string => self::key(strtok($slot, ':')), $slots)) . ')'
			. ($shared ? ', all adding to one credit count.' : ', each crediting its own player.') . ' Test every slot.'];
		if ($entries['begin'] !== 'coin') {
			$starts = [];
			foreach (explode(',', $entries['begin']) as $begin) {
				[$input, $player] = explode(':', $begin);
				$starts[$player][] = self::key($input);
			}
			foreach ($starts as $player => $inputs)
				$lines[] = "Player $player starts with " . implode(' or ', $inputs) . '.';
		}
		if (isset($entries['price'])) {
			$prices  = array_map('intval', explode(',', $entries['price']));
			// A start taking twice the first player's price starts both players (PROTOCOL.md).
			$both    = $shared && count($prices) > 1 && $prices[1] === 2 * $prices[0];
			$lines[] = match (true) {
				!array_filter($prices)             => 'Free play: no credits needed.',
				$both                              => "Player 2's start begins a 2-player game for $prices[1] credits.",
				count(array_unique($prices)) === 1 => "Each player's start costs $prices[0] " . ($prices[0] === 1 ? 'credit.' : 'credits.'),
				default                            => 'Start prices by player: ' . implode(', ', $prices) . ' credits.',
			};
		}
		if (isset($entries['max']))
			$lines[] = "Credits stop at $entries[max]: coins past that are lost.";
		$lines[] = self::PROFILES[$profile];
		return $lines;
	}

	/**
	 * An input with its default key, "key 7 (COIN3)", or its name alone when MAME has no default key for it.
	 */
	private static function key(string $input): string {
		return isset(self::KEYS[$input]) ? 'key ' . self::KEYS[$input] . " ($input)" : $input;
	}

	/**
	 * Checklist by key: label, what to do and see, seen.
	 *
	 * @param array<string, string> $entries
	 * @param array<int, int> $coins
	 * @param array<int, int> $started
	 * @return array<string, array{string, string, bool}>
	 */
	public static function rows(array $entries, string $profile, ?string $boot, array $coins, array $started): array {
		$rows    = ['header' => ['Header matches the game', 'the sentences under Plugin are true for this game', false]];
		if ($profile !== 'extend')
			$rows['boot'] = ['Boot shows credits 0', 'before any coin, the plugin reports 0 credits once the game settles', $boot !== null && !array_filter(explode(',', $boot))];
		// A game with a counter reports credits, never the coin: slots are checked only on games without one.
		if ($boot === null)
			foreach (explode(',', $entries['coin']) as $slot => $input) {
				$slot++;
				$rows["coin$slot"] = ["Coin slot $slot", 'press ' . self::key(strtok($input, ':')) . ': credits go up by the coinage', isset($coins[$slot])];
			}
		$inputs = [];
		if ($entries['begin'] !== 'coin')
			foreach (explode(',', $entries['begin']) as $begin) {
				[$input, $player] = explode(':', $begin);
				$inputs[(int) $player][] = self::key($input);
			}
		foreach ($entries['begin'] === 'coin' ? [1] : array_keys($inputs) as $player) {
			$press = 'press ' . implode(' or ', $inputs[$player] ?? []);
			$rows["start$player"] = match ($profile) {
				'coin'   => ["Coin starts P$player", 'insert a coin: the game starts with no button', isset($started[$player])],
				'extend' => ["P$player joins after a coin", "insert a coin, then $press: player $player joins", isset($started[$player])],
				default  => ["Start P$player", "with credits in, $press: player $player starts, credits go down by the price", isset($started[$player])],
			};
		}
		$rows += match ($profile) {
			'press_timer' => ['timer' => ['Timer starts the game', 'insert a coin and press nothing: the game starts by itself', false]],
			'pool'        => ['pool' => ['Coin during play', 'insert a coin while playing: the player gets more play at once', (bool) array_filter($started, fn(int $count): bool => $count > 1)]],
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
				$outcomes[$key] = 'other:' . (PluginTests::line($others[$key] ?? '') ?: throw new \InvalidArgumentException("$key: Other needs a text"));
		}
		$failed = array_diff($outcomes, ['', 'pass']);
		if (!$failed && in_array('', $outcomes, true))
			throw new \LogicException('Mark every open row first: ' . implode(', ', array_keys($outcomes, '', true)));
		$this->tests($active['version'])->put($active['set'], 'hand', array_diff($outcomes, ['']), $notes);
		$this->discard();
	}

	public function tests(string $version): PluginTests {
		return new PluginTests("$this->work/results/$version/plugin-tests.tsv");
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
		return $this->tests($version)->rows();
	}

	/**
	 * Fails while MAME runs: the session's files are in use.
	 */
	private function idle(?array $active): void {
		if ($active['open'])
			throw new \LogicException("MAME is still running $active[set]: quit it first");
	}
}
