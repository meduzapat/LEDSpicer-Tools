<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\CreditsDat;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\MameCredits\Index;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\MameCredits\Options;
use LEDSpicerTools\MameCredits\Results;
use LEDSpicerTools\MameCredits\Seeds;
use LEDSpicerTools\MameCredits\Status;

/**
 * The steps from a ROM folder to the results chosen on Home. What a step misses comes from the files alone, so after a
 * stop, a crash or a reboot Continue goes on from there.
 */
final class Steps {

	/// Results to choose from: label, use, and the steps each needs besides MAME.
	public const RESULTS = [
		'dat'      => ['credits.dat', 'for the MAME plugin', ['seeds', 'profile', 'verify', 'publish']],
		'gamedata' => ['gameData', 'for the LED emitter', ['cabinet', 'publish']],
		'playing'  => ['Game state', 'idle or playing, slow', ['playing']],
		'test'     => ['Plugin test', 'checks credits.dat', ['test']],
		'copy'     => ['Cabinet copy', 'files for another PC', ['cabinet', 'copy']],
	];

	/// Results made of credits.dat: chosen with it.
	private const OF_DAT = ['playing', 'test'];

	/// Steps in order, by name. A run's sections are "<folder>:<step>".
	public const NAMES = [
		'mame'    => 'MAME and ROMs',
		'seeds'   => 'Seeds',
		'profile' => 'Profile',
		'verify'  => 'Verify',
		'playing' => 'Game state',
		'cabinet' => 'Cabinet',
		'publish' => 'Publish',
		'test'    => 'Plugin test',
		'copy'    => 'Copy',
	];

	/// Steps Continue runs, the others wait for a person.
	private const AUTOMATIC = ['profile', 'verify', 'playing', 'publish', 'test', 'copy'];

	/// Results only a person can improve, by "status:reason": the seeding queues.
	public const QUEUES = [
		'found:needs_setup'     => 'Needs a first-boot setup',
		'success:fewer_players' => 'Fewer players than the game offers',
	];

	/// Button of a step that waits.
	private const ONLY = ['Run only this', null];

	private readonly string
		$folder,
		$results,
		$cache;

	/** @var array<string, array<string, string>> the version's results by set. */
	private readonly array $rows;

	/** @var list<string> sets of the ROM folders the profiler runs. */
	private readonly array $sets;

	private readonly Machines $machines;

	/**
	 * @param array<string, Machine> $index the MAME version's machines.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly MameDirectory $mame,
		private readonly Lists $lists,
		private readonly Seeds $seeds,
		array $index,
	) {
		$this->folder   = $mame->mame->folder;
		$this->results  = "$settings->work/results/$this->folder";
		$this->cache    = "$settings->work/cache/$this->folder";
		$this->rows     = is_file("$this->results/results.tsv") ? Results::read("$this->results/results.tsv") : [];
		$this->machines = Machines::load($settings, $mame);
		$status         = (new Options([]))->status;
		$this->sets     = array_values(array_filter(
			self::collection($settings, $mame, $index),
			fn(string $set): bool => $index[$set]->skipReason($status) === null
		));
	}

	/**
	 * The ROM set: what the rompath holds, ignored sets left out.
	 *
	 * @param array<string, Machine> $index
	 * @return list<string>
	 */
	public static function collection(Settings $settings, MameDirectory $mame, array $index): array {
		return SetFilter::romSet($index, $mame->mame->present(), new Rules(
			array_filter([dirname(__DIR__, 2) . '/mame-credits/config/ignore.txt', "$settings->work/config/ignore.txt"], 'is_file'),
			false,
			$mame->mame->version
		));
	}

	/**
	 * The chosen results after ticking or unticking one: Game state and Plugin test come and go with credits.dat.
	 *
	 * @param string[] $chosen
	 * @return list<string>
	 */
	public static function choose(array $chosen, string $result, bool $on): array {
		if ($on)
			array_push($chosen, $result, ...in_array($result, self::OF_DAT, true) ? ['dat'] : []);
		else
			$chosen = array_diff($chosen, [$result], $result === 'dat' ? self::OF_DAT : []);
		return array_values(array_intersect(array_keys(self::RESULTS), $chosen));
	}

	/**
	 * The steps the chosen results need, in order; none without a result.
	 *
	 * @return list<string>
	 */
	public function needed(): array {
		$steps = array_merge(...array_map(fn(string $result): array => self::RESULTS[$result][2], $this->settings->results));
		return $steps ? array_values(array_intersect(array_keys(self::NAMES), ['mame', ...$steps])) : [];
	}

	/**
	 * The steps Continue runs: those missing something and those after them that use what they write; none while
	 * MAME's directory is incomplete.
	 *
	 * @return list<string>
	 */
	public function pending(): array {
		$pending = [];
		if ($this->unready())
			return $pending;
		foreach (array_intersect($this->needed(), self::AUTOMATIC) as $step) {
			$waits = match ($step) {
				'profile' => $this->unprofiled() !== [],
				'verify'  => $pending || $this->unverified(),
				'playing' => $pending || $this->ungamed(),
				'publish' => $pending || $this->unpublished(),
				'test'    => $this->linked() && (array_intersect(['profile', 'verify'], $pending) || $this->untested()),
				'copy'    => $this->listed() && (in_array('publish', $pending, true) || $this->uncopied()),
			};
			if ($waits)
				$pending[] = $step;
		}
		return $pending;
	}

	/**
	 * What the MAME directory lacks for the chosen results, as "<label>: <detail>".
	 *
	 * @return list<string>
	 */
	public function unready(): array {
		$optional = ['credits.dat', 'nplayers.ini'];
		if (!in_array('test', $this->settings->results, true))
			$optional[] = 'coinop plugin';
		if (!in_array('gamedata', $this->settings->results, true))
			$optional[] = 'catver.ini';
		$failed = array_filter($this->mame->check(), fn(array $check): bool => !$check[1] && !in_array($check[0], $optional, true));
		return array_values(array_map(fn(array $check): string => "$check[0]: $check[2]", $failed));
	}

	/**
	 * Sets with no result, or one older than their seed or than the last "Profile everything again". Results from
	 * before results had a date count as current until then.
	 *
	 * @return list<string>
	 */
	public function unprofiled(): array {
		$covered = $this->seeds->covered();
		$dates   = [];
		return array_values(array_filter($this->sets, function (string $set) use ($covered, &$dates): bool {
			$date = $this->rows[$set]['date'] ?? null;
			if ($date === null || $date === '')
				return $date === null || $this->settings->again > 0;
			$source = $covered[$set] ?? null;
			if ($source !== null)
				$dates[$source] ??= max(array_map('filemtime', glob("{$this->settings->work}/seeds/{nvram/$source,cfg/$source.cfg}", GLOB_BRACE)));
			return strtotime($date) < max($this->settings->again, $dates[$source] ?? 0);
		}));
	}

	/**
	 * The unprofiled sets that have a seed, their own or their group's.
	 *
	 * @return list<string>
	 */
	public function reseeded(): array {
		$covered = $this->seeds->covered();
		return array_values(array_filter($this->unprofiled(), fn(string $set): bool => isset($covered[$set])));
	}

	/**
	 * Successes never verified; one that failed verify is not repeated.
	 *
	 * @return list<string>
	 */
	public function unverified(): array {
		return $this->successes('');
	}

	/**
	 * Verified sets with no game state result.
	 *
	 * @return list<string>
	 */
	public function ungamed(): array {
		$path = "$this->results/playing.tsv";
		$done = is_file($path) ? array_map('strval', array_keys(Results::read($path, Results::PLAYING))) : [];
		return array_values(array_diff($this->successes('yes'), $done));
	}

	/**
	 * Chosen files Publish has to write, and why.
	 *
	 * @return array<string, string> by "gamedata" and "dat".
	 */
	public function unpublished(): array {
		return array_filter(
			['gamedata' => $this->gameDataBehind(), 'dat' => $this->datBehind($this->settings->dat($this->folder))],
			fn(?string $why, string $file): bool => $why !== null && in_array($file, $this->settings->results, true),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Published files older than what they are made of, chosen or not, for the pages that use them.
	 *
	 * @return list<string>
	 */
	public function behind(): array {
		$plugin = $this->mame->plugin() . '/credits.dat';
		$behind = [
			// The plugin reads its own folder's copy; a link there follows to the published file.
			"the plugin's credits.dat" => is_file($plugin) ? $this->datBehind($plugin) : null,
			'gameData'                 => is_file($this->settings->gameData) ? $this->gameDataBehind() : null,
		];
		return array_values(array_map(fn(string $file, string $why): string => "$file $why", array_keys($behind = array_filter($behind)), $behind));
	}

	/**
	 * Sets of credits.dat with no plugin test, a failed automatic one, or one older than their result. Until
	 * credits.dat is published, the sets it will take.
	 *
	 * @return list<string>
	 */
	public function untested(): array {
		$dat   = $this->settings->dat($this->folder);
		$tests = (new PluginTest($this->settings->work))->results($this->folder);
		return array_values(array_filter(
			array_intersect(isset($this->unpublished()['dat']) ? $this->successes('yes') : CreditsDat::sets($dat), $this->sets),
			function (string $set) use ($tests): bool {
				$test = $tests[$set] ?? null;
				return $test === null
					|| $test['by'] === 'auto' && $test['result'] === 'fail'
					// Tests are dated to the minute.
					|| substr($this->rows[$set]['date'] ?? '', 0, strlen($test['date'])) > $test['date'];
			}
		));
	}

	/**
	 * Why the Deploy list has to be copied again; null when the last whole copy still holds.
	 */
	public function uncopied(): ?string {
		$sets   = $this->listed();
		$copied = "{$this->settings->deploy}/" . Deployer::COPIED;
		if (is_file($copied) && Lists::parse(file_get_contents($copied)) !== $sets)
			return 'has other sets than the Deploy list';
		$files = [];
		foreach ($sets as $set)
			array_push($files, "{$this->mame->cfg()}/$set.cfg", ...glob("{$this->mame->nvram()}/$set/*"));
		return self::older($copied, [...$files, $this->settings->gameData, $this->settings->dat($this->folder)]);
	}

	/**
	 * Every step the chosen results need, as Home shows it: its state ("done", "wait", "hand"), what it misses in
	 * words, and its button: label and the page it opens, null to run the step.
	 *
	 * @return array<string, array{state: string, text: string, button: ?array{string, ?string}}> by step.
	 */
	public function rows(): array {
		$pending = $this->pending();
		$unready = $this->unready();
		$rows    = [];
		foreach ($this->needed() as $step) {
			[$state, $text, $button] = match ($step) {
				'mame'    => $this->mameRow(),
				'seeds'   => $this->seedsRow(),
				'profile' => $this->profileRow(),
				'verify'  => $this->verifyRow(),
				'playing' => $this->playingRow(),
				'cabinet' => $this->cabinetRow(),
				'publish' => $this->publishRow(),
				'test'    => $this->testRow(),
				'copy'    => $this->copyRow(),
			};
			if ($state === 'done' && in_array($step, $pending, true))
				[$state, $text, $button] = ['wait', 'Runs after the steps above.', null];
			// Nothing runs without a complete MAME directory.
			if ($button !== null && $button[1] === null && $unready)
				$button = null;
			$rows[$step] = ['state' => $state, 'text' => $text, 'button' => $button];
		}
		return $rows;
	}

	/**
	 * How the chosen files stand, in a line, and why.
	 *
	 * @return array{string, string}
	 */
	public function headline(): array {
		if (!$this->needed())
			return ['Nothing chosen', 'Tick at least one result and its steps appear here.'];
		$rows    = $this->rows();
		$pending = $this->pending();
		$files   = array_values(array_intersect(['dat', 'gamedata', 'copy'], $this->settings->results));
		$ready   = fn(string $file): bool => !$this->unready() && match ($file) {
			'dat'      => !array_intersect(['profile', 'verify', 'playing'], $pending) && !isset($this->unpublished()['dat']),
			'gamedata' => !isset($this->unpublished()['gamedata']),
			'copy'     => $rows['copy']['state'] === 'done',
		};
		$late  = array_filter($files, fn(string $file): bool => !$ready($file));
		$shown = array_map(fn(string $file): string => self::RESULTS[$file][0], $late ?: $files);
		$last  = array_pop($shown);
		$names = ($shown ? implode(', ', $shown) . ' and ' : '') . $last;
		$first = array_key_first(array_filter($rows, fn(array $row): bool => $row['state'] !== 'done' && ($pending === [] || $row['state'] === 'wait')));
		return [
			$names . ($shown ? ' are ' : ' is ') . ($late ? 'not ready' : 'ready'),
			$first === null ? 'Nothing they are made of changed since.' : self::NAMES[$first] . ': ' . $rows[$first]['text'],
		];
	}

	/**
	 * One run of these steps, in order.
	 *
	 * @param string[] $steps
	 * @param ?string[] $sets the sets to profile, null for all that miss it.
	 * @return array{title: string, script: string, files: array<string, string>} as Runs::start() takes them.
	 */
	public function run(array $steps, ?array $sets = null): array {
		$sets    = in_array('profile', $steps, true) ? $sets ?? $this->unprofiled() : [];
		// Every step also takes what the ones before it add.
		$fresh   = in_array('verify', $steps, true) ? array_values(array_unique([...$this->unverified(), ...$sets])) : $sets;
		$count   = 0;
		$scripts = [];
		$files   = [Run::STEPS => implode("\n", $steps) . "\n"];
		foreach ($steps as $step) {
			$command = match ($step) {
				'profile' => $this->profiler($step, $sets, ['force' => '1']),
				'verify'  => $this->profiler($step, $fresh, ['verify' => '1']),
				'playing' => $this->profiler($step, array_unique([...$this->ungamed(), ...$fresh]), ['playing' => '1']),
				'test'    => $this->profiler($step, array_unique([...$this->untested(), ...$fresh]), ['plugin-test' => '1', 'force' => '1']),
				'publish' => $this->publishing(array_intersect(['gamedata', 'dat'], $this->settings->results)),
				'copy'    => self::copying($this->settings, array_keys(Deployer::PARTS), false),
			};
			if ($command instanceof ProfilerCommand) {
				$count   = max($count, count($command->sets));
				$files  += $command->files();
				$command = $command->script($this->settings->work, $step);
			}
			else
				$command = Run::section("$this->folder:$step") . $command;
			$scripts[] = $command;
		}
		return [
			'title'  => ucfirst(strtolower(implode(', ', array_map(fn(string $step): string => self::NAMES[$step], $steps)))) . ($count ? ": $count set" . ($count === 1 ? '' : 's') : ''),
			// Each step starts in the run's directory, where its sets file is.
			'script' => "run=\$PWD\n" . implode("cd \"\$run\"\n", $scripts),
			'files'  => $files,
		];
	}

	/**
	 * The script that publishes these files to their saved paths. gameData takes each set's profile as Machines
	 * resolves it when it runs, the cabinet's caps included.
	 *
	 * @param string[] $files "gamedata", "dat".
	 */
	public function publishing(array $files): string {
		$php       = escapeshellarg(PHP_BINARY);
		$directory = escapeshellarg($this->settings->mame);
		$tools     = dirname(__DIR__, 2);
		$mame      = $this->mame->mame;
		$gameData  = $this->settings->gameData;
		$script    = "cd $directory\n";
		if (in_array('gamedata', $files, true))
			// The generator reads the cached -listxml dump instead of asking MAME again.
			$script .= "$php " . escapeshellarg("$tools/ui/machines.php") . ' --work ' . escapeshellarg($this->settings->work) . ' --out ' . escapeshellarg("$this->cache/machines.txt") . "\n"
				. 'mkdir -p ' . escapeshellarg(dirname($gameData)) . "\n"
				. "$php " . escapeshellarg("$tools/gamedata/generate.php")
				. ' --listxml ' . escapeshellarg(Index::dump($mame, $this->cache)) . ' --catver ' . escapeshellarg($mame->catver)
				. (is_file($mame->nplayers) ? ' --nplayers ' . escapeshellarg($mame->nplayers) : '')
				. ' --machines ' . escapeshellarg("$this->cache/machines.txt") . ' --out ' . escapeshellarg($gameData) . "\n";
		if (in_array('dat', $files, true)) {
			$dat     = $this->settings->dat($this->folder);
			$script .= "PATH=$directory:\"\$PATH\" $php " . escapeshellarg("$tools/mame-credits/discover.php") . ' --data ' . escapeshellarg($this->settings->work) . ' --dat'
				. (in_array('gamedata', $files, true) || is_file($gameData) ? ' --gamedata ' . escapeshellarg($gameData) : '') . "\n"
				. 'mkdir -p ' . escapeshellarg(dirname($dat)) . "\n"
				. 'cp -v ' . escapeshellarg("$this->results/credits.dat") . ' ' . escapeshellarg($dat) . "\n";
		}
		return $script;
	}

	/**
	 * The script that copies the Deploy list's parts.
	 *
	 * @param string[] $parts of Deployer::PARTS.
	 * @param bool $only gameData and credits.dat with the list's sets only.
	 */
	public static function copying(Settings $settings, array $parts, bool $only): string {
		return 'cd ' . escapeshellarg($settings->mame) . "\n"
			. escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/deploy.php') . ' --work ' . escapeshellarg($settings->work)
			. ' --parts ' . implode(',', $parts) . ($only ? ' --only' : '') . "\n";
	}

	/**
	 * @return array{string, string, ?array{string, ?string}} state, text and button, as every step's row.
	 */
	private function mameRow(): array {
		$missing = $this->unready();
		return $missing
			? ['hand', implode('. ', $missing), ['Fix it', '/settings']]
			: ['done', "MAME {$this->mame->mame->version}, " . self::sets(count($this->sets)) . ' to work with.', ['Change', '/settings']];
	}

	private function seedsRow(): array {
		$text = [];
		foreach (array_keys(self::QUEUES) as $result) {
			$waiting = (new Seeder($this->settings->work))->queue(array_values(array_filter(
				$this->sets,
				fn(string $set): bool => isset($this->rows[$set]) && "{$this->rows[$set]['status']}:{$this->rows[$set]['reason']}" === $result
			)));
			if ($waiting)
				$text[$result] = self::sets(count($waiting)) . match ($result) {
					'found:needs_setup'     => ' to set up by hand, as on a first boot',
					'success:fewer_players' => ' found with fewer players than the game offers',
				};
		}
		return $text
			? ['hand', implode('; ', $text) . '. The rest go on without them.', ['Set them up', '/seeds?tab=queue&source=' . urlencode(array_key_first($text))]]
			: ['done', 'No set waits for a setup by hand.', null];
	}

	private function profileRow(): array {
		$left = count($this->unprofiled());
		$all  = count($this->sets);
		return $left === 0
			? ['done', self::sets($all) . ' profiled.', null]
			: ['wait', ($left === $all ? self::sets($all) . ' to profile' : $all - $left . " of $all sets done, $left left")
				. ($this->settings->again > 0 ? ', again since ' . date('Y-m-d H:i', $this->settings->again) : '') . '.', self::ONLY];
	}

	private function verifyRow(): array {
		$left   = count($this->unverified());
		$failed = count($this->successes('no'));
		$apart  = $failed ? ' ' . self::sets($failed) . ' failed it and stay out.' : '';
		return $left === 0
			? ['done', self::sets(count($this->successes('yes'))) . " verified.$apart", null]
			: ['wait', self::sets($left) . " found but not verified: credits.dat takes verified ones only.$apart", self::ONLY];
	}

	private function playingRow(): array {
		$left = count($this->ungamed());
		return $left === 0
			? ['done', 'Every verified set was searched.', null]
			: ['wait', self::sets($left) . ' not searched yet. Up to an hour a set, best overnight.', self::ONLY];
	}

	private function cabinetRow(): array {
		$cabinet = implode(', ', array_filter([
			$this->settings->players ? "{$this->settings->players} players" : null,
			$this->settings->slots ? "{$this->settings->slots} coin slots" : null,
			View::price($this->settings->coinage),
		]));
		$differ  = count($this->machines->mismatches());
		return $differ === 0
			? ['done', ucfirst($cabinet) . '.', ['Change', '/settings']]
			: ['hand', "Set to $cabinet, but MAME runs " . self::sets($differ) . ' with other settings.', ['Choose', '/machines?filter=cfg']];
	}

	private function publishRow(): array {
		$why = $this->unpublished();
		return $why
			? ['wait', implode('. ', array_map(fn(string $file, string $why): string => self::RESULTS[$file][0] . " $why", array_keys($why), $why)) . '.', self::ONLY]
			: ['done', 'Up to date.', ['Publish again', null]];
	}

	private function testRow(): array {
		if (!$this->linked())
			return ['hand', "The plugin does not read the published credits.dat. Link it: ln -sf {$this->settings->dat($this->folder)} {$this->mame->plugin()}/credits.dat", null];
		$left   = count($this->untested());
		$failed = count(array_filter((new PluginTest($this->settings->work))->results($this->folder), fn(array $test): bool => $test['result'] === 'fail'));
		return $left === 0
			? ['done', 'Every set of credits.dat was tested' . ($failed ? ', ' . self::sets($failed) . ' failed.' : '.'), $failed ? ['See them', '/plugin'] : null]
			: ['wait', self::sets($left) . ' to test' . ($failed ? ', ' . self::sets($failed) . ' failed last time' : '') . '.', self::ONLY];
	}

	private function copyRow(): array {
		$sets = count($this->listed());
		if ($sets === 0)
			return ['hand', 'No sets chosen for the cabinet yet: Add to Deploy on Results or on a set.', ['Choose sets', '/results']];
		$why = $this->uncopied();
		return $why === null
			? ['done', self::sets($sets) . " in {$this->settings->deploy}.", ['Change', '/deploy']]
			: ['wait', "The copy of " . self::sets($sets) . " $why.", self::ONLY];
	}

	/**
	 * @param string[] $sets
	 * @param array<string, string> $flags of the profiler's form.
	 */
	private function profiler(string $step, array $sets, array $flags): ProfilerCommand {
		return new ProfilerCommand(
			['sets' => implode("\n", $sets), 'extra' => '', 'jobs' => $this->settings->jobs] + $flags + array_fill_keys(ProfilerCommand::VALUES, ''),
			$this->folder,
			$this->settings->mame,
			"$step.txt"
		);
	}

	/**
	 * @param string $verified the verified column: "yes", "no" or "" for not yet.
	 * @return list<string>
	 */
	private function successes(string $verified): array {
		return array_values(array_filter(
			$this->sets,
			fn(string $set): bool => ($this->rows[$set]['status'] ?? null) === Status::Success->value && $this->rows[$set]['verified'] === $verified
		));
	}

	/**
	 * Whether the plugin reads the published credits.dat: the same file, or a link that Publish will fill.
	 */
	private function linked(): bool {
		$plugin = $this->mame->plugin() . '/credits.dat';
		$dat    = $this->settings->dat($this->folder);
		return $plugin === $dat || is_link($plugin) || is_file($plugin) && is_file($dat) && fileinode($plugin) === fileinode($dat);
	}

	/**
	 * @return string[] the Deploy list's sets.
	 */
	private function listed(): array {
		return array_key_exists(Lists::DEPLOY, $this->lists->all()) ? $this->lists->get(Lists::DEPLOY) : [];
	}

	private function gameDataBehind(): ?string {
		$machines = "$this->cache/machines.txt";
		return self::older($this->settings->gameData, [
			$machines, $this->mame->mame->binary, $this->mame->mame->catver, $this->mame->mame->nplayers,
			...glob(dirname(__DIR__, 2) . '/gamedata/config/*.txt'),
		]) ?? (is_file($machines) && file_get_contents($machines) === $this->machines->resolved() ? null : 'was made for other cabinet settings');
	}

	/**
	 * @param string $dat the published file or the plugin's.
	 */
	private function datBehind(string $dat): ?string {
		return self::older($dat, [
			"$this->results/results.tsv", "$this->results/playing.tsv", $this->settings->gameData,
			"{$this->settings->work}/config/overrides.txt", dirname(__DIR__, 2) . '/mame-credits/config/overrides.txt',
		]);
	}

	/**
	 * Why a file has to be written again, by dates; null when it is newer than all it is made of.
	 *
	 * @param string[] $inputs
	 */
	private static function older(string $file, array $inputs): ?string {
		if (!is_file($file))
			return 'is not made yet';
		foreach (array_filter($inputs, 'is_file') as $input)
			if (filemtime($input) > filemtime($file))
				return 'is older than ' . basename($input);
		return null;
	}

	private static function sets(int $count): string {
		return number_format($count) . ' set' . ($count === 1 ? '' : 's');
	}
}
