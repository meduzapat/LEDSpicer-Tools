<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class RunsTest extends TestCase {

	use TempDirectory;

	/// discover.php's output shape: sections and one line per finished set.
	private const OUTPUT = <<<'SH'
		echo '== mame_0264 1000'
		echo 'Queue: 3 of 4 sets, left out: verified 1'
		echo '[1/3] a success: 1.0s'
		echo '[2/3] b found:no_spend 2.0s'
		echo '[3/3] c success: 1.0s'
		echo '== mame_0289 1030'
		echo '[1/2] a error:timeout 600.0s'
		echo '== mame_0289:verify 1040'
		echo 'Queue: 0 of 1 sets, left out: verified 1'
		cat sets.txt

		SH;

	public function testRunEndsWithItsExitCodeAndProgress(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $this->finish($runs->start('Title', self::OUTPUT . "exit 3\n", '/profiler', ['sets.txt' => "x\n"]));
		$this->assertSame([RunState::Finished, 3, 'Title', '/profiler', ['sets.txt' => "x\n"]], [$run->state(), $run->exitCode(), $run->title(), $run->from(), $run->files()]);
		$progress = $run->progress();
		$this->assertGreaterThan(0, $progress['mame_0289:verify']['elapsed']);
		$progress['mame_0289:verify']['elapsed'] = 0;
		$this->assertSame(
			[
				'mame_0264' => ['queue' => 'Queue: 3 of 4 sets, left out: verified 1', 'done' => 3, 'total' => 3, 'counts' => ['success:' => 2, 'found:no_spend' => 1], 'last' => '[3/3] c success: 1.0s', 'elapsed' => 30, 'left' => null],
				'mame_0289' => ['queue' => '', 'done' => 1, 'total' => 2, 'counts' => ['error:timeout' => 1], 'last' => '[1/2] a error:timeout 600.0s', 'elapsed' => 10, 'left' => null],
				'mame_0289:verify' => ['queue' => 'Queue: 0 of 1 sets, left out: verified 1', 'done' => 0, 'total' => 0, 'counts' => [], 'last' => '', 'elapsed' => 0, 'left' => null],
			],
			$progress
		);
		$this->assertStringEndsWith("x\n", $run->log());
		$this->assertSame("x\n", $run->log(strlen($run->log()) - 2));
	}

	public function testStopEndsTheWholeSession(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $runs->start('Long', 'echo "== v $(($(date +%s) - 10))"' . "\necho '[1/3] a success: 1.0s'\nsleep 30\n", '/');
		usleep(200000);
		$this->assertSame(RunState::Running, $run->state());
		// 10 s for the first of 3 sets: 20 s left.
		$this->assertEqualsWithDelta(20, $run->progress()['v']['left'], 2);
		$run->stop();
		$this->assertSame(RunState::Stopped, $this->finish($run)->state());
	}

	public function testRunLeavesTheServerPortFree(): void {
		$address = 'tcp://127.0.0.1:' . random_int(20000, 60000);
		$server  = stream_socket_server($address);
		$run     = (new Runs($this->temp, 20))->start('Long', "sleep 30\n", '/');
		usleep(200000);
		fclose($server);
		try {
			fclose(stream_socket_server($address));
		}
		finally {
			$run->stop();
		}
		$this->assertSame(RunState::Stopped, $this->finish($run)->state());
	}

	public function testOneRunAtATime(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $runs->start('Long', "sleep 30\n", '/');
		try {
			$this->expectException(\LogicException::class);
			$runs->start('Second', "true\n", '/');
		}
		finally {
			$run->stop();
		}
	}

	public function testStartArchivesTheEndedRunAndPrunes(): void {
		$runs = new Runs($this->temp, 2);
		foreach (['one', 'two', 'three'] as $title) {
			$this->finish($runs->start($title, "true\n", '/', ['sets.txt' => "$title\n"]));
			sleep(1);
		}
		$this->assertNotNull($runs->archive());
		$history = $runs->history();
		$this->assertSame(['three', 'two'], array_map(fn(Run $run): string => $run->title(), $history));
		$this->assertSame(['sets.txt' => "three\n"], $history[0]->files());
		$this->assertSame("true\n", $history[0]->script());
		$this->assertNull($runs->current());
	}

	public function testHistoryByStartNotName(): void {
		$runs = new Runs($this->temp, 1);
		$this->finish($runs->start('old', "true\n", '/'));
		$runs->archive();
		// Named in another time zone: later than the next run's name.
		rename($runs->history()[0]->path, "$this->temp/runs/20991231-000000");
		sleep(1);
		$this->finish($runs->start('new', "true\n", '/'));
		$this->assertSame('new', $runs->archive()->title());
		$this->assertSame(['new'], array_map(fn(Run $run): string => $run->title(), $runs->history()));
	}

	public function testCommandDoesTheSameInATerminal(): void {
		$run = $this->finish((new Runs($this->temp, 2))->start('Title', "run=\$PWD\ncd /\ncat \"\$run/sets.txt\"\nfalse\necho not reached\n", '/', ['sets.txt' => "a\nb\n"]));
		file_put_contents("$this->temp/paste", $run->command() . "echo \"exit \$?, in \$PWD\"\n");
		$this->assertSame("a\nb\nexit 1, in $this->temp\n", shell_exec('cd ' . escapeshellarg($this->temp) . ' && sh paste'));
		$this->assertSame([], $run->steps());
	}

	public function testUnknownRunFails(): void {
		$this->expectException(\InvalidArgumentException::class);
		(new Runs($this->temp, 2))->get('../x');
	}

	private function finish(Run $run): Run {
		for ($wait = 0; $wait < 100 && $run->state() === RunState::Running; $wait++)
			usleep(50000);
		return $run;
	}
}
