<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use PHPUnit\Framework\TestCase;

final class ProfilerCommandTest extends TestCase {

	private const FORM = ['sets' => '', 'jobs' => '', 'timeout' => '', 'seconds' => '', 'status' => '', 'extra' => ''];

	public function testFormBecomesOneCallPerVersion(): void {
		$command = new ProfilerCommand(
			['sets' => "ok, deaf\ncrash", 'force' => 'on', 'jobs' => '2', 'extra' => '-nodrc'] + self::FORM,
			['mame_0264' => '/m/0264', 'mame_0289' => "/m/it's"]
		);
		$this->assertSame(['ok', 'deaf', 'crash'], $command->sets);
		$this->assertSame(['--force', '--jobs', '2', '--', '-nodrc'], $command->arguments);
		$this->assertSame([ProfilerCommand::SETS => "ok\ndeaf\ncrash\n"], $command->files());
		$script = $command->script('/w');
		$this->assertStringContainsString("echo '== mame_0264' \"\$(date +%s)\"\ncd '/m/0264'\nPATH='/m/0264':\"\$PATH\" ", $script);
		$this->assertStringContainsString("cd '/m/it'\\''s'", $script);
		$this->assertStringContainsString(" --data '/w' --sets @\"\$run/sets.txt\" '--force' '--jobs' '2' '--' '-nodrc'\n", $script);
	}

	public function testToolRejectsWhatItWould(): void {
		$this->expectException(\InvalidArgumentException::class);
		new ProfilerCommand(['jobs' => '0'] + self::FORM, ['mame_0264' => '/m']);
	}

	public function testNeedsAVersion(): void {
		$this->expectException(\InvalidArgumentException::class);
		new ProfilerCommand(self::FORM, []);
	}
}
