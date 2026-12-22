<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class PluginTestTest extends TestCase {

	use TempDirectory;

	/// A MAME whose plugin waits for hi, says what the port's file holds, then quits; it records the seed it got.
	private const MAME = <<<'SH'
		#!/bin/sh
		while [ $# -gt 0 ]; do
			case "$1" in
				-nvram_directory) nvram=$2; shift ;;
				-window|-plugin|coinop) ;;
				-cfg_directory)   shift ;;
				*)                set=$1 ;;
			esac
			shift
		done
		cat "$nvram/$set/eeprom"
		exec php -r '$server = stream_socket_server("tcp://127.0.0.1:" . $argv[1]); $client = stream_socket_accept($server);
			fgets($client); fwrite($client, file_get_contents("plugin.txt"));' "$(cat port)"
		SH;

	private const HEADER = 'rom robby begin=START1:1,START2:2 coin=COIN1:0,COIN2:0 cabinet=upright price=1,2';

	public function testPortFromThePluginSettings(): void {
		$this->assertSame(16163, PluginTest::port($this->temp));
		mkdir("$this->temp/coinop");
		file_put_contents("$this->temp/coinop/plugin.cfg", '{"port": 17000}');
		$this->assertSame(17000, PluginTest::port($this->temp));
	}

	public function testRowsFollowTheHeaderAndProfile(): void {
		$entries = ['coin' => 'COIN1:0,COIN2:0', 'begin' => 'START1:1,START2:2'];
		$rows    = PluginTest::rows($entries, 'press', '0', [1 => 1], [1 => 1]);
		$this->assertSame(['header', 'boot', 'coin1', 'coin2', 'start1', 'start2'], array_keys($rows));
		$this->assertSame([false, true, true, false, true, false], array_column($rows, 2));
		$this->assertFalse(PluginTest::rows($entries, 'press', '0,9', [], [])['boot'][2], 'garbage on a per-player counter');
		$this->assertSame(['header', 'boot', 'coin1', 'coin2', 'start1', 'start2', 'timer'], array_keys(PluginTest::rows($entries, 'press_timer', null, [], [])));
		$this->assertTrue(PluginTest::rows($entries, 'pool', null, [], [2 => 2])['pool'][2]);
		$this->assertSame(['header', 'coin1', 'start1'], array_keys(PluginTest::rows(['coin' => 'COIN1:1', 'begin' => 'START1:1'], 'extend', null, [], [])));
		$this->assertSame('Coin starts P1', PluginTest::rows(['coin' => 'COIN1:0', 'begin' => 'coin'], 'coin', null, [], [])['start1'][0]);
	}

	public function testExplainSaysTheHeaderInPlainWords(): void {
		$this->assertSame([
			'4 coin slots (key 5 (COIN1), key 6 (COIN2), key 7 (COIN3), key 8 (COIN4)), all adding to one credit count. Test every slot.',
			'Player 1 starts with key 1 (START1).',
			'Player 2 starts with key 2 (START2).',
			"Each player's start costs 2 credits.",
			'A start button spends the credits and starts the player.',
		], PluginTest::explain(['coin' => 'COIN1:0,COIN2:0,COIN3:0,COIN4:0', 'begin' => 'START1:1,START2:2', 'price' => '2,2'], 'press'));
		$this->assertSame(
			"Player 2's start begins a 2-player game for 2 credits.",
			PluginTest::explain(['coin' => 'COIN1:0', 'begin' => 'START1:1,START2:2', 'price' => '1,2', 'max' => '9'], 'press')[3]
		);
		$this->assertSame('Free play: no credits needed.', PluginTest::explain(['coin' => 'COIN1:1,COIN2:2', 'begin' => 'START1:1,P1_BUTTON1:1,START2:2', 'price' => '0,0'], 'press')[3]);
		$this->assertSame('Player 1 starts with key 1 (START1) or key Left Ctrl (P1_BUTTON1).', PluginTest::explain(['coin' => 'COIN1:1', 'begin' => 'START1:1,P1_BUTTON1:1'], 'press')[1]);
		$this->assertSame('press key 7 (COIN3): credits go up by the coinage', PluginTest::rows(['coin' => 'COIN1:0,COIN2:0,COIN3:0', 'begin' => 'START1:1'], 'press', null, [], [])['coin3'][1]);
		$this->assertSame(
			['Coin slot 1', 'press key 5 (COIN1): credits go up by the coinage; mark it, the plugin reports credits, not coins', false],
			PluginTest::rows(['coin' => 'COIN1:0', 'begin' => 'START1:1'], 'press', '0', [], [])['coin1']
		);
	}

	public function testLaunchPlaysTheSeedAndRecordsThePlugin(): void {
		[$test, $mame] = $this->mame("09:00:00 x\n" . self::HEADER . "\ncredits 0\ncoin 2\ncredits 1\ncredits 0\nstarted 1\n");
		mkdir("$this->temp/seeds/nvram/robby", 0777, true);
		file_put_contents("$this->temp/seeds/nvram/robby/eeprom", 'seed');
		$test->launch('robby', 'mame_0999', 'press', $mame, (int) file_get_contents("$mame/port"), "$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
		try {
			$test->launch('other', 'mame_0999', 'press', $mame, 1, "$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
			$this->fail('Two sessions');
		}
		catch (\LogicException) {
		}
		$this->closed($test);
		$state = $test->state();
		$this->assertSame(self::HEADER, $state['header']);
		$this->assertSame(['shared' => ['0', 1, 0], 'P1' => [null, 0, 1]], $state['players']);
		$this->assertSame(['header' => false, 'boot' => true, 'coin1' => false, 'coin2' => true, 'start1' => true, 'start2' => false], array_map(fn(array $row): bool => $row[2], $state['rows']));
		$this->assertSame('seed', $state['log']);
		$this->assertMatchesRegularExpression('/^\d\d:\d\d:\d\d credits 1$/m', $state['events']);
	}

	public function testSaveNeedsEveryRowMarked(): void {
		[$test, $mame] = $this->mame(self::HEADER . "\ncredits 0\ncoin 1\ncoin 2\n");
		mkdir("$this->temp/results/mame_0999", 0777, true);
		$test->launch('robby', 'mame_0999', 'press', $mame, (int) file_get_contents("$mame/port"), "$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
		$this->closed($test);
		try {
			$test->save(['header' => 'pass', 'start1' => 'pass'], [], '');
			$this->fail('start2 open');
		}
		catch (\LogicException) {
		}
		$test->save(['header' => 'pass', 'start1' => 'other', 'start2' => 'no_player'], ['start1' => " needs\ttwo  presses "], "P2\tdead");
		$this->assertNull($test->active());
		$this->assertSame([
			'robby' => ['set' => 'robby', 'by' => 'hand', 'date' => date('Y-m-d H:i'), 'result' => 'fail',
				'outcomes' => ['header' => 'pass', 'boot' => 'pass', 'coin1' => 'pass', 'coin2' => 'pass', 'start1' => 'other:needs two presses', 'start2' => 'no_player'],
				'notes' => 'P2 dead'],
		], $test->results('mame_0999'));
		$this->assertSame("Player doesn't exist", PluginTest::outcome('start2', 'no_player'));
		$this->assertSame('Coin slot 2', PluginTest::label('coin2'));
	}

	public function testUnknownOutcomeOrEmptyOtherFails(): void {
		[$test, $mame] = $this->mame(self::HEADER . "\n");
		$test->launch('robby', 'mame_0999', 'press', $mame, (int) file_get_contents("$mame/port"), "$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
		$this->closed($test);
		foreach ([['header' => 'no_coin'], ['header' => 'other']] as $outcomes) {
			try {
				$test->save($outcomes, ['header' => ' '], '');
				$this->fail('saved ' . json_encode($outcomes));
			}
			catch (\InvalidArgumentException) {
			}
		}
	}

	public function testRetestReplacesTheSetsRow(): void {
		[$test, $mame] = $this->mame(self::HEADER . "\ncredits 0\ncoin 1\ncoin 2\n");
		mkdir("$this->temp/results/mame_0999", 0777, true);
		foreach (['wrong_price', 'pass'] as $outcome) {
			$test->launch('robby', 'mame_0999', 'press', $mame, (int) file_get_contents("$mame/port"), "$this->temp/seeds/nvram", "$this->temp/seeds/cfg");
			$this->closed($test);
			$test->save(['header' => $outcome, 'start1' => 'pass', 'start2' => 'pass'], [], '');
		}
		$this->assertSame(['pass'], array_column($test->results('mame_0999'), 'result'));
	}

	/**
	 * A MAME directory whose plugin will say these lines on a free port.
	 *
	 * @return array{PluginTest, string}
	 */
	private function mame(string $lines): array {
		$mame = "$this->temp/mame";
		mkdir($mame);
		file_put_contents("$mame/mame", self::MAME);
		chmod("$mame/mame", 0755);
		file_put_contents("$mame/plugin.txt", $lines);
		$server = stream_socket_server('tcp://127.0.0.1:0');
		file_put_contents("$mame/port", explode(':', stream_socket_get_name($server, false))[1]);
		fclose($server);
		return [new PluginTest($this->temp), $mame];
	}

	private function closed(PluginTest $test): void {
		for ($wait = 0; $wait < 100 && $test->active()['open']; $wait++)
			usleep(50000);
		$this->assertFalse($test->active()['open']);
	}
}
