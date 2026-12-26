<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use PHPUnit\Framework\TestCase;

final class ProfilerCommandTest extends TestCase {

	private const FORM = ['sets' => '', 'jobs' => '', 'timeout' => '', 'seconds' => '', 'status' => '', 'hints' => '', 'extra' => ''];

	public function testFormBecomesOneCall(): void {
		$command = new ProfilerCommand(
			['sets' => "ok, deaf\ncrash", 'force' => 'on', 'jobs' => '2', 'hints' => '/w/results/mame_0264/results.tsv', 'extra' => '-nodrc'] + self::FORM,
			'mame_0289',
			"/m/it's"
		);
		$this->assertSame(['ok', 'deaf', 'crash'], $command->sets);
		$this->assertSame(['--force', '--jobs', '2', '--hints', '/w/results/mame_0264/results.tsv', '--', '-nodrc'], $command->arguments);
		$this->assertSame([ProfilerCommand::SETS => "ok\ndeaf\ncrash\n"], $command->files());
		$script = $command->script('/w');
		$this->assertStringContainsString("echo '== mame_0289' \"\$(date +%s)\"\ncd '/m/it'\\''s'\nPATH='/m/it'\\''s':\"\$PATH\" ", $script);
		$this->assertStringContainsString(" --data '/w' --sets @\"\$run/sets.txt\" '--force' '--jobs' '2' '--hints'", $script);
	}

	public function testDisabledFieldsAreNotSent(): void {
		$form = ['verify' => 'on'] + self::FORM;
		unset($form['hints']);
		$this->assertSame(['--verify'], (new ProfilerCommand($form, 'mame_0264', '/m'))->arguments);
	}

	public function testVerifyAfterARunOnTheSameSetsAndSettings(): void {
		$command = new ProfilerCommand(['sets' => 'a,b', 'present' => 'on', 'force' => 'on', 'verify' => 'on', 'jobs' => '2', 'hints' => '/w/h.tsv'] + self::FORM, 'mame_0289', '/m');
		$this->assertSame(['--present', '--force', '--jobs', '2', '--hints', '/w/h.tsv'], $command->arguments);
		$this->assertSame(['--present', '--verify', '--jobs', '2'], $command->then);
		$this->assertSame('Profiler mame_0289 --present --force --jobs 2 --hints /w/h.tsv + verify (2 sets)', $command->title());
		$script = $command->script('/w');
		$this->assertStringContainsString("'/w/h.tsv'\necho '== mame_0289:verify' \"\$(date +%s)\"\nPATH=", $script);
		$this->assertStringEndsWith(" --data '/w' --sets @\"\$run/sets.txt\" '--present' '--verify' '--jobs' '2'\n", $script);
	}

	public function testVerifyAloneIsOneStep(): void {
		$command = new ProfilerCommand(['verify' => 'on'] + self::FORM, 'mame_0289', '/m');
		$this->assertSame([['--verify'], []], [$command->arguments, $command->then]);
		$this->assertStringNotContainsString(':verify', $command->script('/w'));
	}

	public function testGameStateSearchIsOneStepAndNotWithVerify(): void {
		$this->assertSame(['--force', '--playing'], (new ProfilerCommand(['force' => 'on', 'playing' => 'on'] + self::FORM, 'mame_0264', '/m'))->arguments);
		$this->expectException(\InvalidArgumentException::class);
		new ProfilerCommand(['verify' => 'on', 'playing' => 'on'] + self::FORM, 'mame_0264', '/m');
	}

	public function testToolRejectsWhatItWould(): void {
		$this->expectException(\InvalidArgumentException::class);
		new ProfilerCommand(['jobs' => '0'] + self::FORM, 'mame_0264', '/m');
	}
}
