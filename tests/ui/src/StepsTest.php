<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\CreditsDat;
use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\MameCredits\Index;
use LEDSpicerTools\MameCredits\Results;
use LEDSpicerTools\MameCredits\Seeds;
use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class StepsTest extends TestCase {

	use TempDirectory {
		setUp as private makeTemp;
	}

	private const LISTXML = <<<'XML'
		<?xml version="1.0"?>
		<mame build="0.999 (mock)">
			<machine name="ok" sourcefile="mock/ok.cpp"><description>Ok</description><input players="2" coins="2"><control type="joy" player="1" buttons="1" ways="8"/><control type="joy" player="2" buttons="1" ways="8"/></input><driver status="good"/></machine>
			<machine name="okclone" sourcefile="mock/ok.cpp" cloneof="ok" romof="ok"><description>Clone</description><input players="2" coins="2"><control type="joy" player="1" buttons="1" ways="8"/><control type="joy" player="2" buttons="1" ways="8"/></input><driver status="good"/></machine>
			<machine name="deaf" sourcefile="mock/other.cpp"><description>Deaf</description><input players="1" coins="1"><control type="joy" player="1" buttons="1" ways="8"/></input><driver status="good"/></machine>
			<machine name="broken" sourcefile="mock/other.cpp"><description>Broken</description><input players="1" coins="1"/><driver status="preliminary"/></machine>
			<machine name="absent" sourcefile="mock/other.cpp"><description>No ROM</description><input players="1" coins="1"/><driver status="good"/></machine>
		</mame>
		XML;

	/// The mock MAME with this directory's configuration; deaf takes long enough to be stopped at.
	private const MAME = <<<'SH'
		#!/bin/bash
		cd "$(dirname "$0")"
		export MOCK_ROMPATH=$PWD/roms MOCK_PLUGINSPATH=$PWD/plugins MOCK_CFG=$PWD/cfg MOCK_NVRAM=$PWD/nvram MOCK_INIPATH=$PWD
		[ "$1" = -showconfig ] && echo "homepath $PWD"
		[ "$1" = deaf ] && sleep 2
		. ./mock "$@"

		SH;

	private Settings $settings;

	protected function setUp(): void {
		$this->makeTemp();
		foreach (['work', 'mame/roms', 'mame/plugins/coinop', 'mame/folders', 'work/results/mame_0999', 'work/lists', 'work/seeds/cfg'] as $directory)
			mkdir("$this->temp/$directory", 0777, true);
		copy(__DIR__ . '/../../mocks/mame', "$this->temp/mame/mock");
		foreach (['mame' => self::MAME, 'mame.ini' => '', 'ui.ini' => "categorypath folders\n", 'listxml.xml' => self::LISTXML,
			'folders/catver.ini' => ";; catver.ini 0.999 ;;\n[Category]\nok=Maze / Collect\nokclone=Maze / Collect\ndeaf=Maze / Collect\n"] as $name => $content)
			file_put_contents("$this->temp/mame/$name", $content);
		chmod("$this->temp/mame/mame", 0755);
		foreach (['ok', 'okclone', 'deaf', 'broken'] as $set)
			touch("$this->temp/mame/roms/$set.zip");
		$this->settings       = new Settings("$this->temp/work");
		$this->settings->mame = "$this->temp/mame";
		$this->settings->jobs = '1';
		$this->settings->save();
		symlink($this->settings->dat('mame_0999'), "$this->temp/mame/plugins/coinop/credits.dat");
	}

	/**
	 * The steps as a new request finds them.
	 */
	private function steps(): Steps {
		clearstatcache();
		$work  = "$this->temp/work";
		$mame  = new MameDirectory("$this->temp/mame");
		$index = Index::load($mame->mame, "$work/cache/mame_0999");
		return new Steps($this->settings, $mame, new Lists($work), new Seeds("$work/seeds/nvram", "$work/seeds/cfg", $index), $index);
	}

	/**
	 * @param array<string, array<string, string>> $rows columns that matter, by set.
	 */
	private function results(array $rows): void {
		Tsv::write("$this->temp/work/results/mame_0999/results.tsv", Results::COLUMNS, array_map(
			fn(string $set, array $row): array => array_values(array_merge(array_fill_keys(Results::COLUMNS, ''), ['set' => $set, 'status' => 'success', 'verified' => 'yes', 'date' => '2026-01-02 10:00:30'], $row)),
			array_keys($rows),
			$rows
		));
	}

	private function finish(Run $run): Run {
		for ($wait = 0; $wait < 600 && $run->state() === RunState::Running; $wait++) {
			usleep(50000);
			clearstatcache();
		}
		return $run;
	}

	public function testEachResultBringsOnlyItsSteps(): void {
		$needed = function (array $results): array {
			$this->settings->results = $results;
			return $this->steps()->needed();
		};
		$this->assertSame([], $needed([]));
		$this->assertSame(['mame', 'cabinet', 'publish'], $needed(['gamedata']));
		$this->assertSame(['mame', 'seeds', 'profile', 'verify', 'publish'], $needed(['dat']));
		$this->assertSame(['mame', 'seeds', 'profile', 'verify', 'playing', 'cabinet', 'publish', 'test'], $needed(['dat', 'gamedata', 'playing', 'test']));
		$this->assertSame(['mame', 'cabinet', 'copy'], $needed(['copy']));
	}

	public function testGameStateAndPluginTestComeAndGoWithTheDat(): void {
		$this->assertSame(['dat', 'gamedata', 'test'], Steps::choose(['gamedata'], 'test', true));
		$this->assertSame(['gamedata'], Steps::choose(['dat', 'gamedata', 'playing', 'test'], 'dat', false));
		$this->assertSame(['dat', 'playing'], Steps::choose(['dat', 'playing', 'test'], 'test', false));
	}

	public function testAnIncompleteMameDirectoryStopsContinueForWhatNeedsIt(): void {
		unlink("$this->temp/mame/folders/catver.ini");
		$this->assertSame([], $this->steps()->pending());
		$this->assertSame('hand', $this->steps()->rows()['mame']['state']);
		$this->settings->results = ['dat'];
		$this->assertSame(['profile', 'verify', 'publish'], $this->steps()->pending(), 'only gameData needs catver.ini');
	}

	public function testUnprofiledByResultSeedAndProfileAgain(): void {
		$this->assertSame(['deaf', 'ok', 'okclone'], $this->sorted($this->steps()->unprofiled()), 'no broken driver, no set without ROM');
		$this->results(['ok' => [], 'okclone' => ['date' => ''], 'deaf' => ['status' => 'found', 'reason' => 'no_reaction', 'verified' => '']]);
		$this->assertSame([], $this->steps()->unprofiled());
		file_put_contents("$this->temp/work/seeds/cfg/deaf.cfg", '<mameconfig/>');
		$this->assertSame(['deaf'], $this->steps()->unprofiled(), 'its seed is newer');
		$this->settings->again = strtotime('2026-01-02 10:00:31');
		$this->assertSame(['deaf', 'ok', 'okclone'], $this->sorted($this->steps()->unprofiled()));
		$this->assertSame(['deaf'], $this->steps()->reseeded());
		$this->settings->again = strtotime('2026-01-02 10:00:30');
		$this->assertSame(['deaf', 'okclone'], $this->sorted($this->steps()->unprofiled()), 'done since');
	}

	public function testUnverifiedLeavesFailedOnesOut(): void {
		$this->results(['ok' => ['verified' => ''], 'okclone' => ['verified' => 'no'], 'deaf' => ['status' => 'found', 'verified' => '']]);
		$this->assertSame(['ok'], $this->steps()->unverified());
		$this->assertStringContainsString('1 set failed it', $this->steps()->rows()['verify']['text']);
	}

	public function testGameStateOnlyWhenChosen(): void {
		$this->results(['ok' => [], 'okclone' => ['verified' => 'no'], 'deaf' => ['status' => 'found']]);
		$this->assertSame(['ok'], $this->steps()->ungamed());
		$this->assertNotContains('playing', $this->steps()->pending());
		$this->settings->results[] = 'playing';
		$this->assertContains('playing', $this->steps()->pending());
	}

	public function testUntestedByTestAndDate(): void {
		$this->results(['ok' => [], 'okclone' => [], 'deaf' => []]);
		$test = fn(string $set, string $by, string $date, string $result): array => [$set, $by, $date, $result, '{}', ''];
		$write = fn(array ...$rows) => Tsv::write("$this->temp/work/results/mame_0999/plugin-tests.tsv", ['set', 'by', 'date', 'result', 'outcomes', 'notes'], $rows);
		$write($test('ok', 'auto', '2026-01-02 10:00', 'pass'), $test('okclone', 'auto', '2026-01-03 10:00', 'fail'), $test('deaf', 'hand', '2026-01-03 10:00', 'fail'));
		$this->assertSame(['okclone'], $this->steps()->untested(), 'a failed test by hand stands');
		$write($test('ok', 'auto', '2026-01-02 09:59', 'pass'), $test('okclone', 'hand', '2026-01-03 10:00', 'pass'));
		$this->assertSame(['deaf', 'ok'], $this->sorted($this->steps()->untested()));
	}

	public function testAPluginWithItsOwnDatWaitsForAPerson(): void {
		$dat = "$this->temp/mame/plugins/coinop/credits.dat";
		unlink($dat);
		file_put_contents($dat, '');
		$this->results(['ok' => [], 'okclone' => [], 'deaf' => []]);
		$this->assertSame(['publish'], $this->steps()->pending());
		$this->assertSame('hand', $this->steps()->rows()['test']['state']);
	}

	public function testCopyFollowsTheListAndItsFiles(): void {
		$this->settings->results = ['copy'];
		$this->assertSame([], $this->steps()->pending());
		$this->assertSame('hand', $this->steps()->rows()['copy']['state']);
		(new Lists("$this->temp/work"))->save(Lists::DEPLOY, ['ok']);
		$run = $this->steps()->run($this->steps()->pending());
		$run = $this->finish((new Runs("$this->temp/work", 5))->start($run['title'], $run['script'], '/', $run['files']));
		$this->assertSame([0, ['copy' => 'done']], [$run->exitCode(), $run->steps()], $run->log());
		$this->assertNull($this->steps()->uncopied());
		mkdir("$this->temp/mame/cfg");
		touch("$this->temp/mame/cfg/ok.cfg", time() + 5);
		$this->assertSame('is older than ok.cfg', $this->steps()->uncopied());
		(new Lists("$this->temp/work"))->save(Lists::DEPLOY, ['ok', 'deaf']);
		$this->assertSame(['copy'], $this->steps()->pending());
	}

	public function testGameDataAloneThenACabinetChange(): void {
		$this->settings->results = ['gamedata'];
		$run = $this->steps()->run($this->steps()->pending());
		$this->assertSame('Publish', $run['title']);
		$run = $this->finish((new Runs("$this->temp/work", 5))->start($run['title'], $run['script'], '/', $run['files']));
		$this->assertSame(0, $run->exitCode(), $run->log());
		$this->assertFileDoesNotExist($this->settings->dat('mame_0999'));
		$this->assertSame(['gameData is ready', []], [$this->steps()->headline()[0], $this->steps()->pending()]);
		$this->settings->port = 1;
		$this->settings->save();
		$this->assertSame([], $this->steps()->pending(), 'a setting gameData does not hold');
		$this->settings->slots = 1;
		$this->assertSame(['gamedata' => 'was made for other cabinet settings'], $this->steps()->unpublished());
	}

	public function testContinueFinishesAStoppedRun(): void {
		$runs  = new Runs("$this->temp/work", 5);
		$start = function () use ($runs): Run {
			$run = $this->steps()->run($this->steps()->pending());
			return $runs->start($run['title'], $run['script'], '/', $run['files']);
		};
		$run = $start();
		$this->assertSame('Profile, verify, publish, plugin test: 3 sets', $run->title());
		for ($wait = 0; $wait < 200 && !str_contains($run->log(), '[1/3]'); $wait++)
			usleep(50000);
		$this->assertSame(['profile' => 'running', 'verify' => 'next', 'publish' => 'next', 'test' => 'next'], $run->steps());
		$run->stop();
		$this->finish($run);
		$this->assertSame('stopped', $run->steps()['profile']);
		$this->assertFileDoesNotExist($this->settings->dat('mame_0999'));

		$this->assertNotContains('ok', $this->steps()->unprofiled(), 'its result was kept');
		$this->assertSame(['ok'], $this->steps()->unverified());
		$this->assertStringContainsString('not ready', $this->steps()->headline()[0]);

		$run = $this->finish($start());
		$this->assertSame(0, $run->exitCode(), $run->log());
		$this->assertSame(['profile' => 'done', 'verify' => 'done', 'publish' => 'done', 'test' => 'done'], $run->steps());
		$this->assertSame(['ok', 'okclone'], $this->sorted(CreditsDat::sets($this->settings->dat('mame_0999'))));
$this->assertSame([['test'], ['ok', 'okclone']], [$this->steps()->pending(), $this->sorted($this->steps()->untested())], 'the mock fails their tests');
		$this->assertSame('credits.dat and gameData are ready', $this->steps()->headline()[0]);
	}

	/**
	 * @param string[] $sets
	 * @return string[]
	 */
	private function sorted(array $sets): array {
		sort($sets);
		return $sets;
	}
}
