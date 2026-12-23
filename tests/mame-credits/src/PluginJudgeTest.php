<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use PHPUnit\Framework\TestCase;

final class PluginJudgeTest extends TestCase {

	private const ROBBY = ['credits' => ':maincpu,program,e1fa,1,any', 'profile' => 'press', 'start1' => 'START1,1', 'start2' => 'START2,2', 'coinage' => '1/1||'];

	/// tester.lua on robby (MAME 0.264): the run for player 1, then the one for player 2.
	private const ROBBY_EVENTS = <<<'EVENTS'
		0.05 rom robby begin=START1:1,START2:2 coin=COIN1:0 price=1,2
		0.06 machine starts=2 players=
		1.03 credits 0
		23.08 @boot
		23.08 @coin1
		23.10 coin 1
		23.25 credits 1
		27.23 @start1
		27.23 @press
		27.28 credits 0
		27.28 started 1
		32.75 @end
		0.05 rom robby begin=START1:1,START2:2 coin=COIN1:0 price=1,2
		0.06 machine starts=2 players=
		1.03 credits 0
		23.08 @boot
		23.08 @start2
		23.10 coin 1
		23.25 credits 1
		24.23 coin 1
		24.38 credits 2
		28.36 @press
		28.41 credits 0
		28.41 started 2
		33.89 @end
		EVENTS;

	private static function machine(int $players, int $coins): Machine {
		return new Machine('set', 'driver.cpp', '', '', '', 'good', $players, $coins, false, false, false, true, ['joy']);
	}

	public function testEveryRowPasses(): void {
		$this->assertSame(
			[['header' => 'pass', 'boot' => 'pass', 'coin1' => 'pass', 'start1' => 'pass', 'start2' => 'pass'], ''],
			PluginJudge::judge(self::ROBBY_EVENTS, self::ROBBY, self::machine(2, 3))
		);
	}

	public function testHeaderWithFewerPlayersThanStartInputs(): void {
		$events = str_replace('machine starts=2', 'machine starts=4', self::ROBBY_EVENTS);
		[$outcomes, $notes] = PluginJudge::judge($events, self::ROBBY, self::machine(4, 4));
		$this->assertSame('wrong_players', $outcomes['header']);
		$this->assertSame('header: 2 players, start inputs 4, MAME players 4', $notes);
	}

	public function testPlayersDipOverStartInputs(): void {
		// gijoe: four start inputs, set up for 2 players.
		$events = str_replace('machine starts=2 players=', 'machine starts=4 players=2', self::ROBBY_EVENTS);
		$this->assertSame('pass', PluginJudge::judge($events, self::ROBBY, self::machine(4, 4))[0]['header']);
	}

	public function testBoardWithMoreStartInputsThanTheGame(): void {
		// mk4: its board has 4 start inputs, the game 2 players.
		$events = str_replace('machine starts=2', 'machine starts=4', self::ROBBY_EVENTS);
		$this->assertSame('pass', PluginJudge::judge($events, self::ROBBY, self::machine(2, 3))[0]['header']);
	}

	public function testAlternatingGameListedForOnePlayer(): void {
		// defender: -listxml says 1 player, the cabinet has both starts.
		$this->assertSame('pass', PluginJudge::judge(self::ROBBY_EVENTS, self::ROBBY, self::machine(1, 3))[0]['header']);
	}

	public function testPriceDifferentFromTheDat(): void {
		[$outcomes] = PluginJudge::judge(self::ROBBY_EVENTS, ['start2' => 'START2,1'] + self::ROBBY, self::machine(2, 3));
		$this->assertSame('wrong_price', $outcomes['header']);
	}

	public function testSelfTestPatternSettlingToZero(): void {
		$events = str_replace("1.03 credits 0\n23.08 @boot\n23.08 @coin1", "1.03 credits 0\n1.50 credits 85\n2.00 credits 0\n23.08 @boot\n23.08 @coin1", self::ROBBY_EVENTS);
		$this->assertSame(
			[['header' => 'pass', 'boot' => 'pass', 'coin1' => 'pass', 'start1' => 'pass', 'start2' => 'pass'], 'boot: credits 0 -> 85 -> 0'],
			PluginJudge::judge($events, self::ROBBY, self::machine(2, 3))
		);
	}

	public function testBootGarbage(): void {
		$events = str_replace("1.03 credits 0\n23.08 @boot\n23.08 @coin1", "1.03 credits 0\n2.00 credits 3\n23.08 @boot\n23.08 @coin1", self::ROBBY_EVENTS);
		[$outcomes, $notes] = PluginJudge::judge($events, self::ROBBY, self::machine(2, 3));
		$this->assertSame('garbage', $outcomes['boot']);
		$this->assertStringStartsWith('boot: credits 0 -> 3;', $notes);
	}

	public function testCabinetPricingIsItsOwn(): void {
		// Deployed at 2 coins 1 credit, the dat's coinage is the profiler's 1/1.
		$events = str_replace("23.10 coin 1\n23.25 credits 1\n27.23 @start1", "23.10 coin 1\n24.20 coin 1\n24.35 credits 1\n27.23 @start1", self::ROBBY_EVENTS);
		$this->assertSame('pass', PluginJudge::judge($events, self::ROBBY, self::machine(2, 3))[0]['coin1']);
	}

	public function testSlotOfAPlayerWithoutCounter(): void {
		// bbusters family: 3 counters, the header gives COIN4 to player 4.
		$events = str_replace(['coin=COIN1:0', 'credits 0', 'credits 1', 'credits 2'], ['coin=COIN1:4', 'credits 0,0,0', 'credits 0,0,1', 'credits 0,0,2'], self::ROBBY_EVENTS);
		[$outcomes, $notes] = PluginJudge::judge($events, self::ROBBY, self::machine(2, 3));
		$this->assertSame('no_player', $outcomes['coin1']);
		$this->assertStringContainsString('coin1: player 4, credits 0,0,1', $notes);
	}

	public function testCounterGameReportsCreditsOnly(): void {
		$events = str_replace("23.10 coin 1\n", '', self::ROBBY_EVENTS);
		$this->assertSame('pass', PluginJudge::judge($events, self::ROBBY, self::machine(2, 3))[0]['coin1']);
	}

	public function testCoinWithoutFactInAGameWithoutCounter(): void {
		$events = str_replace("23.10 coin 1\n", '', self::ROBBY_EVENTS);
		$entry  = array_diff_key(self::ROBBY, ['credits' => true]);
		$this->assertSame('no_coin', PluginJudge::judge($events, $entry, self::machine(2, 3))[0]['coin1']);
	}

	public function testDropWithoutStarted(): void {
		$events = str_replace("28.41 started 2\n", '', self::ROBBY_EVENTS);
		[$outcomes, $notes] = PluginJudge::judge($events, self::ROBBY, self::machine(2, 3));
		$this->assertSame('no_started', $outcomes['start2']);
		$this->assertSame('start2: credits -2', $notes);
	}

	public function testStartTheGameIgnored(): void {
		$events = str_replace("28.41 credits 0\n28.41 started 2\n", '', self::ROBBY_EVENTS);
		[$outcomes] = PluginJudge::judge($events, self::ROBBY, self::machine(2, 3));
		$this->assertSame('not_taken', $outcomes['start2']);
	}

	public function testStartedBeforeThePress(): void {
		$events = str_replace("27.23 @press\n27.28 credits 0\n27.28 started 1", "27.20 credits 0\n27.20 started 1\n27.23 @press", self::ROBBY_EVENTS);
		[$outcomes] = PluginJudge::judge($events, self::ROBBY, self::machine(2, 3));
		$this->assertSame('no_press', $outcomes['start1']);
	}

	public function testTimerStartsTheGameAlone(): void {
		$timer  = "0.05 rom robby begin=START1:1,START2:2 coin=COIN1:0 price=1,2\n1.03 credits 0\n23.08 @boot\n23.08 @timer\n23.10 coin 1\n23.25 credits 1\n";
		$entry  = ['profile' => 'press_timer'] + self::ROBBY;
		$this->assertSame('never', PluginJudge::judge(self::ROBBY_EVENTS . "\n{$timer}83.25 @end", $entry, self::machine(2, 3))[0]['timer']);
		$this->assertSame('pass', PluginJudge::judge(self::ROBBY_EVENTS . "\n{$timer}40.00 credits 0\n40.00 started 1\n41.00 @end", $entry, self::machine(2, 3))[0]['timer']);
	}

	public function testPoolCoinDuringPlayStartsAgain(): void {
		$entry = ['profile' => 'pool'] + self::ROBBY;
		$pool  = "32.00 @pool\n32.10 coin 1\n";
		$this->assertSame('no_repeat', PluginJudge::judge(str_replace('32.75 @end', "{$pool}36.00 @end", self::ROBBY_EVENTS), $entry, self::machine(2, 3))[0]['pool']);
		$this->assertSame('pass', PluginJudge::judge(str_replace('32.75 @end', "{$pool}32.20 started 1\n36.00 @end", self::ROBBY_EVENTS), $entry, self::machine(2, 3))[0]['pool']);
		$this->assertArrayNotHasKey('pool', PluginJudge::judge(self::ROBBY_EVENTS, $entry, self::machine(2, 3))[0]);
	}
}
