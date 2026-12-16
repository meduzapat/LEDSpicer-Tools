<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\GameData\Builder;

/**
 * One method per page; a POST does its action and redirects (post/redirect/get).
 */
final class Pages {

	/// Most rows a results page shows; filters narrow the rest.
	private const MAX_ROWS = 500;

	private readonly Runs $runs;

	private readonly Lists $lists;

	public function __construct(private readonly Settings $settings) {
		$this->runs  = new Runs($settings->work, $settings->keepRuns);
		$this->lists = new Lists($settings->work);
	}

	/**
	 * The run in progress, or the one that ended since the last visit, and the results per version.
	 */
	public function dashboard(): void {
		$counts = [];
		foreach (ResultsTable::folders($this->settings->work) as $folder)
			$counts[$folder] = ResultsTable::open($this->settings->work, $folder)->counts();
		View::render('dashboard', 'Dashboard', [
			'archived' => $this->runs->archive(),
			'current'  => $this->runs->current(),
			'seeding'  => (new Seeder($this->settings->work))->active(),
			'counts'   => $counts,
		]);
	}

	public function settings(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->settings->host     = $_POST['host'];
			$this->settings->port     = (int) $_POST['port'];
			$this->settings->keepRuns = (int) $_POST['keep_runs'];
			$this->settings->jobs     = $_POST['jobs'];
			// Login fields are disabled, so not sent, on a loopback address; an empty password keeps the saved one.
			if (isset($_POST['user'])) {
				$this->settings->user = $_POST['user'];
				if ($_POST['user'] === '')
					$this->settings->password = '';
				elseif ($_POST['password'] !== '')
					$this->settings->password = password_hash($_POST['password'], PASSWORD_DEFAULT);
			}
			$this->settings->save();
			View::redirect('/settings');
			return;
		}
		View::render('settings', 'Settings', ['settings' => $this->settings]);
	}

	public function versions(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'add'     => $this->addVersion(rtrim($_POST['path'], '/')),
				'remove'  => $this->removeVersion($_POST['folder']),
				'prepare' => (new MameDirectory($this->settings->versions[$_POST['folder']]))->prepare(),
				'fetch'   => (new MameDirectory($this->settings->versions[$_POST['folder']]))->fetch($_POST['file'], $_POST['source']),
			};
			View::redirect('/versions');
			return;
		}
		$checks = [];
		foreach ($this->settings->versions as $folder => $path)
			$checks[$folder] = (new MameDirectory($path))->check();
		View::render('versions', 'MAME versions', ['versions' => $this->settings->versions, 'checks' => $checks]);
	}

	public function profiler(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$form = $_POST;
			if ($form['list'] !== '')
				$form['sets'] .= "\n" . implode("\n", $this->lists->get($form['list']));
			$this->profile(new ProfilerCommand($form, array_intersect_key($this->settings->versions, array_flip($form['versions'] ?? []))));
			View::redirect('/run?name=current');
			return;
		}
		View::render('profiler', 'Profiler', [
			'versions' => $this->settings->versions,
			'current'  => $this->runs->current(),
			'lists'    => $this->lists->all(),
			'list'     => $_GET['list'] ?? '',
			'jobs'     => $this->settings->jobs,
		]);
	}

	public function runs(): void {
		View::render('runs', 'Runs', ['current' => $this->runs->current(), 'history' => $this->runs->history()]);
	}

	public function run(): void {
		$run = $this->runs->get($_GET['name'] ?? $_POST['name']);
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'stop'   => $run->stop(),
				'rerun'  => $this->runs->start($run->title(), $run->script(), $run->files()),
				'delete' => $this->runs->delete($run->name()),
			};
			View::redirect($_POST['action'] === 'delete' ? '/runs' : '/run?name=current');
			return;
		}
		View::render('run', $run->title(), ['run' => $run, 'busy' => (bool) $this->runs->current()]);
	}

	/**
	 * The whole log, as plain text.
	 */
	public function fullLog(): void {
		header('Content-Type: text/plain; charset=utf-8');
		echo $this->runs->get($_GET['name'])->log();
	}

	/**
	 * JSON for the run page's polling: the log after the offset, the state, the progress as HTML.
	 */
	public function runLog(): void {
		$run = $this->runs->get($_GET['name']);
		$log = $run->log((int) $_GET['offset']);
		ob_start();
		require dirname(__DIR__) . '/views/progress.php';
		header('Content-Type: application/json');
		echo json_encode([
			'log'      => $log,
			'offset'   => (int) $_GET['offset'] + strlen($log),
			'state'    => $run->state()->value,
			'progress' => ob_get_clean(),
		]);
	}

	/**
	 * Downloads a run as .tar.xz: its directory, and per version it ran the results, the dat and its sets' logs.
	 */
	public function pack(): void {
		$run   = $this->runs->get($_GET['name']);
		$work  = $this->settings->work;
		$files = [substr($run->path, strlen($work) + 1)];
		foreach ($run->sets() as $folder => $sets) {
			$results = "results/$folder";
			foreach (['results.tsv', 'credits.dat', ...array_map(fn(string $set): string => "logs/$set.log", $sets)] as $name)
				if (is_file("$work/$results/$name"))
					$files[] = "$results/$name";
		}
		$list = tempnam(sys_get_temp_dir(), 'ledspicer-pack-');
		file_put_contents($list, implode("\n", $files) . "\n");
		header('Content-Type: application/x-xz');
		header('Content-Disposition: attachment; filename="run-' . date('Ymd-His', $run->started()) . '.tar.xz"');
		passthru('tar cJf - -C ' . escapeshellarg($work) . ' -T ' . escapeshellarg($list));
		unlink($list);
	}

	/**
	 * JSON for the path picker: the directories, and with files=1 the files, of a directory.
	 */
	public function browse(): void {
		$path    = ($_GET['path'] ?? '') !== '' && file_exists($_GET['path']) ? realpath($_GET['path']) : getenv('HOME');
		$path    = is_dir($path) ? $path : dirname($path);
		$entries = array_diff(scandir($path), ['.', '..']);
		header('Content-Type: application/json');
		echo json_encode([
			'path'   => $path,
			'parent' => dirname($path),
			'dirs'   => array_values(array_filter($entries, fn(string $name): bool => is_dir("$path/$name"))),
			'files'  => isset($_GET['files']) ? array_values(array_filter($entries, fn(string $name): bool => is_file("$path/$name"))) : [],
		]);
	}

	/**
	 * A POST saves the filtered sets as a list.
	 */
	public function results(): void {
		$folders = ResultsTable::folders($this->settings->work);
		$folder  = $_REQUEST['version'] ?? $folders[0] ?? null;
		$table   = $folder ? ResultsTable::open($this->settings->work, $folder) : null;
		$status  = $_REQUEST['status'] ?? '';
		$search  = $_REQUEST['search'] ?? '';
		$titles  = $this->titles($folder);
		$rows    = $table ? array_filter(
			$table->rows,
			fn(array $row): bool => ($status === '' || "$row[status]:$row[reason]" === $status)
				&& ($search === '' || stripos("$row[set] $row[family] " . ($titles[$row['set']] ?? ''), $search) !== false)
		) : [];
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->lists->save($_POST['name'], array_map('strval', array_keys($rows)));
			View::redirect('/list?name=' . urlencode($_POST['name']));
			return;
		}
		View::render('results', 'Results', [
			'folders' => $folders,
			'folder'  => $folder,
			'table'   => $table,
			'status'  => $status,
			'search'  => $search,
			'total'   => count($rows),
			'rows'    => array_slice($rows, 0, self::MAX_ROWS, true),
			'titles'  => $titles,
		]);
	}

	public function set(): void {
		$table = ResultsTable::open($this->settings->work, $_GET['version']);
		$set   = $_GET['set'];
		$log   = "{$this->settings->work}/results/$_GET[version]/logs/$set.log";
		$title = $this->titles($_GET['version'])[$set] ?? null;
		View::render('set', $title === null ? $set : "$set: $title", [
			'folder' => $_GET['version'],
			'row'    => $table->rows[$set] ?? throw new \InvalidArgumentException("No result for $set"),
			'log'    => is_file($log) ? file_get_contents($log) : null,
		]);
	}

	/**
	 * Two versions' results side by side per set; a POST saves the filtered sets as a list.
	 */
	public function compare(): void {
		$folders = ResultsTable::folders($this->settings->work);
		$a       = $_REQUEST['a'] ?? $folders[1] ?? null;
		$b       = $_REQUEST['b'] ?? $folders[0] ?? null;
		$filter  = $_REQUEST['filter'] ?? 'differ';
		$rows    = [];
		if ($a && $b) {
			$left  = ResultsTable::open($this->settings->work, $a)->rows;
			$right = ResultsTable::open($this->settings->work, $b)->rows;
			foreach ($left + $right as $set => $ignored) {
				$row = [self::summary($left[$set] ?? null), self::summary($right[$set] ?? null)];
				if (match ($filter) {
					'all'    => true,
					'differ' => $row[0] !== $row[1],
					'a'      => self::success($row[0]) && !self::success($row[1]),
					'b'      => self::success($row[1]) && !self::success($row[0]),
				})
					$rows[(string) $set] = $row;
			}
		}
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->lists->save($_POST['name'], array_map('strval', array_keys($rows)));
			View::redirect('/list?name=' . urlencode($_POST['name']));
			return;
		}
		View::render('compare', 'Compare versions', [
			'folders' => $folders,
			'a'       => $a,
			'b'       => $b,
			'filter'  => $filter,
			'total'   => count($rows),
			'rows'    => array_slice($rows, 0, self::MAX_ROWS, true),
			'titles'  => $this->titles($b) + $this->titles($a),
		]);
	}

	/**
	 * Runs generate.php with a version's MAME; shows the report of the last file written.
	 */
	public function gameData(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->settings->gameData = $_POST['out'];
			$this->settings->save();
			$generate = escapeshellarg(dirname(__DIR__, 2) . '/gamedata/generate.php');
			$script   = Run::section('gamedata')
				. 'mkdir -p ' . escapeshellarg(dirname($_POST['out'])) . "\n"
				. 'cd ' . escapeshellarg($this->settings->versions[$_POST['version']]) . "\n"
				. escapeshellarg(PHP_BINARY) . " $generate --mame ./mame --out " . escapeshellarg($_POST['out']) . "\n";
			$this->runs->start("gameData from $_POST[version]", $script);
			View::redirect('/run?name=current');
			return;
		}
		$info   = pathinfo($this->settings->gameData);
		$report = "$info[dirname]/$info[filename]-report.tsv";
		$rows   = is_file($report) ? Tsv::read($report, Builder::REPORT) : [];
		$reason = $_GET['reason'] ?? '';
		$counts = array_count_values(array_column($rows, 1));
		arsort($counts);
		View::render('gamedata', 'gameData', [
			'settings' => $this->settings,
			'report'   => $report,
			'written'  => is_file($this->settings->gameData) ? filemtime($this->settings->gameData) : null,
			'counts'   => $counts,
			'reason'   => $reason,
			'rows'     => $reason === '' ? [] : array_filter($rows, fn(array $row): bool => $row[1] === $reason),
		]);
	}

	/**
	 * Per version: the results' credits.dat against the published copy; a POST writes the dat and publishes it.
	 */
	public function publish(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$folder = $_POST['folder'];
			if ($_POST['path'] !== $this->settings->dat($folder)) {
				$this->settings->dats[$folder] = $_POST['path'];
				$this->settings->save();
			}
			$directory = escapeshellarg($this->settings->versions[$folder]);
			$this->runs->start("Publish $folder", Run::section($folder) . "cd $directory\n"
				. "PATH=$directory:\"\$PATH\" " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/mame-credits/discover.php')
				. ' --data ' . escapeshellarg($this->settings->work) . " --dat\n"
				. 'mkdir -p ' . escapeshellarg(dirname($_POST['path'])) . "\n"
				. 'cp -v ' . escapeshellarg("{$this->settings->work}/results/$folder/credits.dat") . ' ' . escapeshellarg($_POST['path']) . "\n");
			View::redirect('/run?name=current');
			return;
		}
		$dats = [];
		foreach (array_keys($this->settings->versions) as $folder) {
			$written   = "{$this->settings->work}/results/$folder/credits.dat";
			$published = $this->settings->dat($folder);
			$dats[$folder] = [
				'path'      => $published,
				'written'   => is_file($written) ? filemtime($written) : null,
				'published' => is_file($published) ? filemtime($published) : null,
				'changes'   => is_file($written) && is_file($published) ? self::changes($written, $published) : null,
			];
		}
		View::render('publish', 'Publish', ['dats' => $dats]);
	}

	public function lists(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$sets = $_POST['source'] === 'family'
				? Lists::family("{$this->settings->work}/cache/$_POST[version]/index.tsv", trim($_POST['key']))
				: preg_split('/[\s,]+/', $_POST['sets'], -1, PREG_SPLIT_NO_EMPTY);
			if (!$sets)
				throw new \InvalidArgumentException('The list would be empty');
			$this->lists->save($_POST['name'], $sets);
			View::redirect('/list?name=' . urlencode($_POST['name']));
			return;
		}
		$indexes = array_map('basename', array_map('dirname', glob("{$this->settings->work}/cache/mame_*/index.tsv")));
		View::render('lists', 'Set lists', ['lists' => $this->lists->all(), 'indexes' => $indexes]);
	}

	public function list(): void {
		$name = $_REQUEST['name'];
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			if ($_POST['action'] === 'delete')
				$this->lists->delete($name);
			else
				$this->lists->save($name, preg_split('/[\s,]+/', $_POST['sets'], -1, PREG_SPLIT_NO_EMPTY));
			View::redirect($_POST['action'] === 'delete' ? '/lists' : '/list?name=' . urlencode($name));
			return;
		}
		View::render('list', $name, ['name' => $name, 'sets' => $this->lists->get($name)]);
	}

	/**
	 * Seeding at the MAME window: a queue of one version's needs_setup sets or of a list, the current set's session
	 * and its outcome; the seed list. A POST acts on a set and returns to the queue.
	 */
	public function seeds(): void {
		$seeder  = new Seeder($this->settings->work);
		$version = $_REQUEST['version'] ?? array_key_first($this->settings->versions);
		$source  = $_REQUEST['source'] ?? '';
		$back    = '/seeds?' . http_build_query(['version' => $version, 'source' => $source]);
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$set = $_POST['set'];
			match ($_POST['action']) {
				'open'       => $seeder->open($set, $version, $this->settings->versions[$version]),
				'good'       => $seeder->good($set, $version, isset($_POST['cfg'])),
				'not_needed' => $seeder->notNeeded($set, $version, $_POST['note']),
				'ignore'     => $seeder->ignore($set, $version, $_POST['cause'], $_POST['note']),
				'skip'       => $seeder->discard($set),
				'test'       => $seeder->test($set, $this->settings->versions[$version]),
				'delete'     => $seeder->delete($set),
				'profile'    => $this->profile(
					new ProfilerCommand(['sets' => $set, 'force' => '1', 'extra' => '', 'jobs' => $this->settings->jobs] + array_fill_keys(ProfilerCommand::VALUES, ''), $this->settings->versions)
				),
			};
			View::redirect(match ($_POST['action']) {
				'open'    => "$back&set=$set",
				'skip'    => "$back&after=$set",
				'profile' => '/run?name=current',
				default   => $back,
			});
			return;
		}
		// A session takes the page over, in its own version, until it gets an outcome.
		$active  = $seeder->active();
		$version = $active === null ? $version : $seeder->session($active)['version'];
		$queue   = $seeder->queue($source === '' ? $this->needsSetup($version) : $this->lists->get($source));
		$after = array_search($_GET['after'] ?? null, $queue, true);
		View::render('seeds', 'Seeds', [
			'versions' => array_keys($this->settings->versions),
			'version'  => $version,
			'source'   => $source,
			'lists'    => array_keys($this->lists->all()),
			'queue'    => $queue,
			'set'      => $active ?? $_GET['set'] ?? $queue[$after === false ? 0 : $after + 1] ?? null,
			'active'   => $active,
			'seeder'   => $seeder,
			'busy'     => $this->runs->current()?->state() === RunState::Running,
			'titles'   => $this->titles($version),
		]);
	}

	/**
	 * Plugin test: a set in a MAME window with the coinop plugin, checked against what the plugin reports.
	 * A session takes the page over until it is saved or skipped.
	 */
	public function pluginTest(): void {
		$test = new PluginTest($this->settings->work);
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				// The search offers "<set>: <title>".
				'launch' => $this->launch($test, explode(':', $_POST['set'])[0], $_POST['version']),
				'stop'   => $test->stop(),
				'save'   => $test->save(array_filter($_POST['marks'] ?? [], fn(string $mark): bool => $mark !== ''), $_POST['notes']),
				'skip'   => $test->discard(),
			};
			View::redirect('/plugin?' . http_build_query(['version' => $_POST['version']]));
			return;
		}
		$active  = $test->active();
		$version = $active['version'] ?? $_GET['version'] ?? array_key_first($this->settings->versions);
		$idle    = $active === null && $version !== null;
		View::render('plugin', 'Plugin test', [
			'versions' => array_keys($this->settings->versions),
			'version'  => $version,
			'set'      => $active['set'] ?? $_GET['set'] ?? '',
			'active'   => $active,
			'test'     => $test,
			'problems' => $idle ? $this->pluginProblems($version) : [],
			'sets'     => $idle ? $this->pluginSets($version) : [],
			'titles'   => $this->titles($version),
		]);
	}

	/**
	 * The running session's live part, and the checklist rows seen so far.
	 */
	public function pluginLive(): void {
		$test  = new PluginTest($this->settings->work);
		$state = $test->state();
		$part  = function (string $view) use ($test, $state): string {
			ob_start();
			require dirname(__DIR__) . "/views/$view.php";
			return ob_get_clean();
		};
		header('Content-Type: application/json');
		echo json_encode([
			'live' => $part('plugin-live'),
			'rows' => $part('plugin-rows'),
			'keys' => array_keys($state['rows']),
			'seen' => array_keys(array_filter($state['rows'], fn(array $row): bool => $row[2])),
			'open' => $test->active()['open'],
		]);
	}

	/**
	 * What keeps the version from plugin tests, each with where to fix it; credits.dat behind the results is a warning.
	 *
	 * @return list<array{string, string, bool}> message, link, blocking.
	 */
	private function pluginProblems(string $version): array {
		$mame = new MameDirectory($this->settings->versions[$version]);
		$dat  = $mame->plugin() . '/credits.dat';
		if (!is_dir($mame->plugin()))
			return [["No coinop plugin in {$mame->plugin()}", '/versions', true]];
		if (!is_file($dat))
			return [["No credits.dat in the plugin folder", '/publish', true]];
		$written = "{$this->settings->work}/results/$version/credits.dat";
		return is_file($written) && md5_file($written) !== md5_file($dat)
			? [["The plugin's credits.dat differs from the last one written from the results", '/publish', false]]
			: [];
	}

	/**
	 * The sets the version's plugin can test, those in its credits.dat, as "<set>: <title>"; none without one.
	 *
	 * @return string[]
	 */
	private function pluginSets(string $version): array {
		$mame = new MameDirectory($this->settings->versions[$version]);
		$dat  = $mame->plugin() . '/credits.dat';
		if (!is_file($dat))
			return [];
		$titles = $this->titles($version);
		return array_map(fn(string $set): string => "$set: $titles[$set]", PluginTest::sets($dat));
	}

	private function launch(PluginTest $test, string $set, string $version): void {
		$mame = new MameDirectory($this->settings->versions[$version]);
		$test->launch(
			$set,
			$version,
			(PluginTest::entry($mame->plugin() . '/credits.dat', $set) ?? throw new \InvalidArgumentException("$set is not in the plugin's credits.dat"))['profile'],
			$mame->path,
			PluginTest::port($mame->homepath()),
			"{$this->settings->work}/seeds"
		);
	}

	/**
	 * Title by set of a configured MAME version; none for a version folder no longer configured.
	 *
	 * @return array<string, string>
	 */
	private function titles(?string $version): array {
		$path = $this->settings->versions[$version ?? ''] ?? null;
		return $path === null ? [] : MameDirectory::titles($path, "{$this->settings->work}/cache/$version/titles.tsv");
	}

	/**
	 * The version's sets whose result is found:needs_setup; none before its first results.
	 *
	 * @return string[]
	 */
	private function needsSetup(?string $version): array {
		if (!in_array($version, ResultsTable::folders($this->settings->work), true))
			return [];
		$rows = ResultsTable::open($this->settings->work, $version)->rows;
		return array_map('strval', array_keys(array_filter($rows, fn(array $row): bool => "$row[status]:$row[reason]" === 'found:needs_setup')));
	}

	private function profile(ProfilerCommand $command): void {
		$this->runs->start($command->title(), $command->script($this->settings->work), $command->files());
	}

	/**
	 * What compare shows of a results row: its result, counter location, profile and coinage; "-" when missing.
	 *
	 * @param ?array<string, string> $row
	 * @return array{result: string, location: string, profile: string, coinage: string}
	 */
	private static function summary(?array $row): array {
		return $row === null
			? ['result' => '-', 'location' => '', 'profile' => '', 'coinage' => '']
			: [
				'result'   => $row['status'] . ($row['reason'] !== '' ? ":$row[reason]" : ''),
				'location' => implode(' ', array_filter([$row['cpu'], $row['space'], $row['address'], $row['encoding']])),
				'profile'  => $row['profile'],
				'coinage'  => $row['coins_per_credit'],
			];
	}

	/**
	 * Lines only in the new dat and only in the old one, comments aside.
	 *
	 * @return array{int, int}
	 */
	private static function changes(string $new, string $old): array {
		$lines = fn(string $path): array => array_filter(
			file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
			fn(string $line): bool => !str_starts_with($line, ';')
		);
		return [count(array_diff($lines($new), $lines($old))), count(array_diff($lines($old), $lines($new)))];
	}

	/**
	 * @param array{result: string} $summary
	 */
	private static function success(array $summary): bool {
		return str_starts_with($summary['result'], 'success');
	}

	private function addVersion(string $path): void {
		$directory = new MameDirectory(realpath($path) ?: throw new \InvalidArgumentException("No such directory: $path"));
		$folder    = $directory->mame->folder;
		if (isset($this->settings->versions[$folder]))
			throw new \InvalidArgumentException("$folder is already configured: {$this->settings->versions[$folder]}");
		$directory->prepare();
		$this->settings->versions[$folder] = $directory->path;
		ksort($this->settings->versions);
		$this->settings->save();
	}

	private function removeVersion(string $folder): void {
		unset($this->settings->versions[$folder]);
		$this->settings->save();
	}
}
