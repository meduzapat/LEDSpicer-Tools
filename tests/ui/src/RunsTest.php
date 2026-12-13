<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class RunsTest extends TestCase {

	use TempDirectory;

	/// discover.php's output shape: sections and one line per finished set.
	private const OUTPUT = <<<'SH'
		echo '== mame_0264'
		echo '[1/3] a success: 1.0s'
		echo '[2/3] b found:no_spend 2.0s'
		echo '[3/3] c success: 1.0s'
		echo '== mame_0289'
		echo '[1/2] a error:timeout 600.0s'
		cat sets.txt

		SH;

	public function testRunEndsWithItsExitCodeAndProgress(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $this->finish($runs->start('Title', self::OUTPUT . "exit 3\n", ['sets.txt' => "x\n"]));
		$this->assertSame([RunState::Finished, 3, 'Title'], [$run->state(), $run->exitCode(), $run->title()]);
		$this->assertSame(
			[
				'mame_0264' => ['done' => 3, 'total' => 3, 'counts' => ['success:' => 2, 'found:no_spend' => 1], 'last' => '[3/3] c success: 1.0s'],
				'mame_0289' => ['done' => 1, 'total' => 2, 'counts' => ['error:timeout' => 1], 'last' => '[1/2] a error:timeout 600.0s'],
			],
			$run->progress()
		);
		$this->assertStringEndsWith("x\n", $run->log());
		$this->assertSame("x\n", $run->log(strlen($run->log()) - 2));
	}

	public function testStopEndsTheWholeSession(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $runs->start('Long', "sleep 30\n");
		usleep(200000);
		$this->assertSame(RunState::Running, $run->state());
		$run->stop();
		$this->assertSame(RunState::Stopped, $this->finish($run)->state());
	}

	public function testOneRunAtATime(): void {
		$runs = new Runs($this->temp, 20);
		$run  = $runs->start('Long', "sleep 30\n");
		try {
			$this->expectException(\LogicException::class);
			$runs->start('Second', "true\n");
		}
		finally {
			$run->stop();
		}
	}

	public function testStartArchivesTheEndedRunAndPrunes(): void {
		$runs = new Runs($this->temp, 2);
		foreach (['one', 'two', 'three'] as $title) {
			$this->finish($runs->start($title, "true\n", ['sets.txt' => "$title\n"]));
			sleep(1);
		}
		$this->assertNotNull($runs->archive());
		$history = $runs->history();
		$this->assertSame(['three', 'two'], array_map(fn(Run $run): string => $run->title(), $history));
		$this->assertSame(['sets.txt' => "three\n"], $history[0]->files());
		$this->assertSame("true\n", $history[0]->script());
		$this->assertNull($runs->current());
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
