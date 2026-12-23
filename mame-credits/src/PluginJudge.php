<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

/**
 * Judges a plugin test run by tester.lua: its events against the set's credits.dat entry, the machine as tester.lua
 * found it and -listxml, as rows of the Plugin test page (Common\PluginTests).
 */
final class PluginJudge {

	/**
	 * Outcome code by row key, in row order, and a note per row that did not pass or passed with a remark; a pool game
	 * whose player 1 never started has no pool row.
	 *
	 * @param string $events tester.lua's lines, "<emulated seconds> <plugin line or @step>", every run of the set.
	 * @param array<string, string> $entry
	 * @return array{array<string, string>, string}
	 */
	public static function judge(string $events, array $entry, Machine $machine): array {
		[$header, $found, $boot, $steps] = self::parse($events);
		$entries  = self::entries($header);
		$found    = self::entries($found);
		$profile  = $entry['profile'];
		$slots    = self::pairs($entries['coin'] ?? '');
		$begins   = $entries['begin'] === 'coin' ? [['coin', 1]] : self::pairs($entries['begin']);
		$players  = array_values(array_unique(array_column($begins, 1)));
		$prices   = isset($entries['price']) ? array_map('intval', explode(',', $entries['price'])) : [];
		$outcomes = $notes = [];

		$costs = [];
		foreach ($players as $player)
			$costs[$player] = (int) (explode(',', $entry["start$player"] ?? '')[1] ?? 0);
		// A players DIP's setting (gijoe: 2 or 4) decides; without one either the start inputs (defender: -listxml says
		// 1 for alternating games) or -listxml (mk4: its board has 4 start inputs) will do.
		$expected   = $found['players'] !== ''
			? ['players DIP' => (int) $found['players']]
			: ['start inputs' => (int) $found['starts'], 'MAME players' => $machine->players];
		$sources    = implode(', ', array_map(fn(string $source, int $count): string => "$source $count", array_keys($expected), $expected));
		$wrongPrice = array_filter($players, fn(int $player): bool => ($prices[$player - 1] ?? 0) !== 0 && $prices[$player - 1] !== $costs[$player]);
		[$outcomes['header'], $notes['header']] = match (true) {
			// A coin started game names no players.
			$entries['begin'] !== 'coin' && !in_array(count($players), $expected, true)
				=> ['wrong_players', count($players) . " players, $sources"],
			count($slots) > $machine->coins => ['wrong_slots', count($slots) . " slots, MAME has $machine->coins"],
			(bool) $wrongPrice              => ['wrong_price', "price={$entries['price']}, dat costs " . implode(',', $costs)],
			default                         => ['pass', ''],
		};

		if ($profile !== 'extend') {
			// Power up self tests write patterns (0x55) before the game clears its counters: only where it settles counts.
			$changing = count(array_unique($boot)) > 1;
			[$outcomes['boot'], $notes['boot']] = match (true) {
				!$boot                                  => ['wrong_value', 'no credits before the first coin'],
				!array_filter(explode(',', end($boot))) => ['pass', $changing ? 'credits ' . implode(' -> ', $boot) : ''],
				$changing                               => ['garbage', 'credits ' . implode(' -> ', $boot)],
				default                                 => ['wrong_value', "credits $boot[0]"],
			};
		}

		// A slot only has to credit something: the cabinet's pricing (2C1C) is its own, the dat's coinage is the
		// profiler's 1C1C, and the plugin uses it only to list the slots. A game with a counter reports its credits,
		// never the coin.
		$counter = isset($entry['credits']) || isset($entry['credits1']);
		foreach ($slots as $index => [, $player]) {
			$slot = $index + 1;
			$step = $steps["coin$slot"];
			if (self::counterless($step['after'], $player)) {
				[$outcomes["coin$slot"], $notes["coin$slot"]] = ['no_player', "player $player, credits {$step['after']}"];
				continue;
			}
			$rise = self::count($step['after'], $player) - self::count($step['before'], $player);
			[$outcomes["coin$slot"], $notes["coin$slot"]] = match (true) {
				!$counter && !in_array(['coin', (string) $slot], $step['facts'], true) => ['no_coin', ''],
				$profile === 'extend'                                                 => ['pass', ''],
				$rise > 0 || $profile === 'coin' && self::started($step, 1)           => ['pass', ''],
				default                                                               => ['no_rise', ''],
			};
		}

		foreach ($players as $player) {
			$step    = $steps["start$player"];
			if (self::counterless($step['after'], $player)) {
				[$outcomes["start$player"], $notes["start$player"]] = ['no_player', "credits {$step['after']}"];
				continue;
			}
			$started = array_values(array_unique(array_map('intval', array_column(array_filter($step['facts'], fn(array $fact): bool => $fact[0] === 'started'), 1))));
			// Credits the start took: the drop from the last credits before the first press.
			$paid  = self::count($step['press'] === null ? $step['after'] : $step['credits'], $player);
			$taken = $paid - self::count($step['after'], $player);
			$price = $prices[$player - 1] ?? 0;
			[$outcomes["start$player"], $notes["start$player"]] = match (true) {
				!$started && $taken > 0                     => ['no_started', "credits -$taken"],
				!$started                                   => ['not_taken', 'credits ' . self::text($step['after'])],
				!in_array($player, $started, true)          => ['wrong_player', 'started ' . implode(',', $started)],
				$profile === 'press' && $step['early']      => ['no_press', ''],
				in_array($profile, ['extend', 'coin'], true) || $price === 0 || $taken === $price => ['pass', ''],
				default                                     => ['other:took ' . $taken . ', price ' . $price, ''],
			};
		}

		if ($profile === 'press_timer')
			[$outcomes['timer'], $notes['timer']] = self::started($steps['timer'], 1) ? ['pass', ''] : ['never', ''];
		// Only a game that started can take a coin during play.
		if ($profile === 'pool' && isset($steps['pool']))
			[$outcomes['pool'], $notes['pool']] = self::started($steps['pool'], 1) ? ['pass', ''] : ['no_repeat', ''];

		$failed = array_filter(array_map(
			fn(string $key, string $note): string => $outcomes[$key] === 'pass' && $note === '' ? '' : trim("$key: $note", ': '),
			array_keys($notes),
			$notes
		));
		return [$outcomes, implode('; ', $failed)];
	}

	/**
	 * The first header, the first machine line, the credits before the first step and each step's facts by its name,
	 * its first occurrence: credits when it began and ended, the credits when its first press came (null without a
	 * press) and whether a start came before that press. Credits are as the plugin wrote them ("1,0"), null before a
	 * run's first.
	 *
	 * @return array{string, string, string[], array<string, array{before: ?string, after: ?string, credits: ?string, press: ?int, early: bool, facts: list<array{string, string}>}>}
	 */
	private static function parse(string $events): array {
		$header  = $found = null;
		$boot    = $steps = [];
		$step    = $credits = null;
		foreach (explode("\n", trim($events)) as $line) {
			$text = explode(' ', $line, 2)[1];
			if ($text === '@press') {
				if ($steps[$step]['press'] === null) {
					$steps[$step]['press']   = count($steps[$step]['facts']);
					$steps[$step]['credits'] = $credits;
				}
				continue;
			}
			if ($text[0] === '@') {
				if ($step !== null)
					$steps[$step]['after'] = $credits;
				$name = substr($text, 1);
				// A set's later runs boot again; their start is a step of its own.
				$step = $name === 'end' || isset($steps[$name]) ? null : $name;
				if ($step !== null)
					$steps[$step] = ['before' => $credits, 'after' => null, 'credits' => null, 'press' => null, 'early' => false, 'facts' => []];
				continue;
			}
			[$fact, $value] = explode(' ', $text, 2) + [1 => ''];
			if ($fact === 'rom') {
				$header ??= $text;
				// A run begins: its credits are its own.
				$credits = null;
				continue;
			}
			if ($fact === 'machine') {
				$found ??= $text;
				continue;
			}
			if ($fact === 'credits') {
				$credits = $value;
				if (!isset($steps['boot']))
					$boot[] = $value;
			}
			if ($step !== null) {
				$steps[$step]['facts'][] = [$fact, $value];
				if ($fact === 'started' && $steps[$step]['press'] === null)
					$steps[$step]['early'] = true;
			}
		}
		return [$header, $found, $boot, $steps];
	}

	/**
	 * The header's key=value entries.
	 *
	 * @return array<string, string>
	 */
	private static function entries(string $header): array {
		preg_match_all('/ (\w+)=(\S*)/', $header, $entries);
		return array_combine($entries[1], $entries[2]);
	}

	/**
	 * "<input>:<player>,..." as [input, player] pairs.
	 *
	 * @return list<array{string, int}>
	 */
	private static function pairs(string $list): array {
		return array_map(fn(string $pair): array => [strtok($pair, ':'), (int) strtok(':')], explode(',', $list));
	}

	/**
	 * Credits `player` holds: its own counter, the shared one, all counters for player 0; 0 before any.
	 */
	private static function count(?string $credits, int $player): int {
		if ($credits === null)
			return 0;
		$counts = array_map('intval', explode(',', $credits));
		return count($counts) === 1 ? $counts[0] : ($player === 0 ? array_sum($counts) : $counts[$player - 1]);
	}

	/**
	 * Whether `player` lacks its own counter among several (a header slot or start for player 4 of 3 counters).
	 */
	private static function counterless(?string $credits, int $player): bool {
		$counters = $credits === null ? 1 : substr_count($credits, ',') + 1;
		return $counters > 1 && $player > $counters;
	}

	private static function text(?string $credits): string {
		return $credits ?? 'none';
	}

	/**
	 * @param array{facts: list<array{string, string}>} $step
	 */
	private static function started(array $step, int $player): bool {
		return in_array(['started', (string) $player], $step['facts'], true);
	}
}
