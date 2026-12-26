<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Coinage;
use LEDSpicerTools\Common\CreditsDat;
use LEDSpicerTools\Common\GameDataFile;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\Common\Tsv;
use LEDSpicerTools\GameData\Builder;
use LEDSpicerTools\GameData\Catver;
use LEDSpicerTools\GameData\Nplayers;
use LEDSpicerTools\MameCredits\Index;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\MameCredits\Results;
use LEDSpicerTools\MameCredits\Seeds;
use LEDSpicerTools\MameCredits\Status;

/**
 * One method per page; a POST does its action and redirects (post/redirect/get).
 */
final class Pages {

	/// Seeding queues from results, by "status:reason".
	/// Plugin test queues besides lists.
	public const PLUGIN_QUEUES = [
		'untested' => 'Not tested yet',
		'failed'   => 'Failed',
		'auto'     => 'Tested automatically',
	];

	private const QUEUES = [
		'found:needs_setup'     => 'Needs a first-boot setup',
		'success:fewer_players' => 'Fewer players than the game offers',
	];

	private readonly Runs $runs;

	private readonly Lists $lists;

	private ?MameDirectory $mame = null;

	private ?Seeds $discovery = null;

	public function __construct(private readonly Settings $settings) {
		$this->runs  = new Runs($settings->work, $settings->keepRuns);
		$this->lists = new Lists($settings->work, $this->outcomes(...));
	}

	/**
	 * The MAME binary changed since its cache was built: pages wait on the cache page until it is rebuilt.
	 */
	public function stale(): bool {
		$mame = $this->mame()?->mame;
		return $mame !== null && !Index::fresh($mame, "{$this->settings->work}/cache/$mame->folder");
	}

	/**
	 * Shown in place of a page while a builder rebuilds the cache; the page reloads itself until it opens. A failed
	 * build keeps its log until Retry.
	 */
	public function cache(): void {
		$mame  = $this->mame()->mame;
		$cache = "{$this->settings->work}/cache/$mame->folder";
		$build = "$cache/build";
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			exec('rm -r ' . escapeshellarg($build));
			View::redirect($_POST['back']);
			return;
		}
		if (!is_dir($build)) {
			mkdir($build, 0777, true);
			Detached::start($build, escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/cache.php')
				. ' --mame ' . escapeshellarg($mame->binary) . ' --cache ' . escapeshellarg($cache) . ' 2> log && rm -r ' . escapeshellarg($build));
		}
		[$read, $total] = is_file("$build/progress") ? array_map('intval', explode(' ', file_get_contents("$build/progress"))) : [0, 0];
		View::render('cache', 'MAME cache', [
			'read'   => $read,
			'total'  => $total,
			'failed' => Detached::alive($build) ? null : file_get_contents("$build/log"),
		]);
	}

	/**
	 * The run in progress, or the one that ended since the last visit, the MAME version's results and the run history.
	 */
	public function dashboard(): void {
		$folder = $this->folder();
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'profile' => $this->profileNow(implode(',', $this->outdated()), $folder, '/'),
				'update'  => $this->update(),
				'playing' => $this->profile(new ProfilerCommand(
					['sets' => implode("\n", $this->ungamed($folder)), 'playing' => '1', 'extra' => '', 'jobs' => $this->settings->jobs] + array_fill_keys(ProfilerCommand::VALUES, ''),
					$folder,
					$this->settings->mame
				), '/'),
			};
			View::redirect('/run?name=current');
			return;
		}
		View::render('dashboard', 'Dashboard', [
			'archived'  => $this->runs->archive(),
			'current'   => $this->runs->current(),
			'seeding'   => (new Seeder($this->settings->work))->active(),
			'folder'    => $folder,
			'counts'    => $this->table($folder)?->counts(),
			'history'   => $this->runs->history(),
			'todo'      => $folder === null ? [] : $this->todo($folder),
			'setup'     => $this->setup($folder),
			'busy'      => $this->runs->current()?->state() === RunState::Running,
		]);
	}

	/**
	 * The script that publishes gameData and credits.dat to these paths, which become the saved ones. gameData takes
	 * each set's profile as Machines resolves it now, the cabinet's caps included.
	 */
	private function publishing(string $gameData, string $dat): string {
		$folder   = $this->folder();
		$machines = "{$this->settings->work}/cache/$folder/machines.txt";
		$this->profiles()->export($machines);
		$this->settings->gameData = $gameData;
		if ($dat !== $this->settings->dat($folder))
			$this->settings->dat = $dat;
		$this->settings->save();
		$directory = escapeshellarg($this->settings->mame);
		$tools     = dirname(__DIR__, 2);
		$mame      = $this->mame()->mame;
		// The generator reads the cached -listxml dump instead of asking MAME again.
		return "cd $directory\n"
			. Run::section('gamedata')
			. 'mkdir -p ' . escapeshellarg(dirname($gameData)) . "\n"
			. escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tools/gamedata/generate.php")
			. ' --listxml ' . escapeshellarg(Index::dump($mame, "{$this->settings->work}/cache/$folder")) . ' --catver ' . escapeshellarg($mame->catver)
			. (is_file($mame->nplayers) ? ' --nplayers ' . escapeshellarg($mame->nplayers) : '')
			. ' --machines ' . escapeshellarg($machines) . ' --out ' . escapeshellarg($gameData) . "\n"
			. Run::section($folder)
			. "PATH=$directory:\"\$PATH\" " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tools/mame-credits/discover.php")
			. ' --data ' . escapeshellarg($this->settings->work) . ' --dat --gamedata ' . escapeshellarg($gameData) . "\n"
			. 'mkdir -p ' . escapeshellarg(dirname($dat)) . "\n"
			. 'cp -v ' . escapeshellarg("{$this->settings->work}/results/$folder/credits.dat") . ' ' . escapeshellarg($dat) . "\n";
	}

	/**
	 * One run of the steps behind: profile and verify the outdated sets, search their game state again, publish, then plugin
	 * test those sets with the new data.
	 */
	private function update(): void {
		$folder  = $this->folder();
		$sets    = $this->outdated();
		$command = fn(array $flags): ProfilerCommand => new ProfilerCommand(
			['sets' => implode("\n", $sets), 'force' => '1', 'extra' => '', 'jobs' => $this->settings->jobs] + $flags + array_fill_keys(ProfilerCommand::VALUES, ''),
			$folder,
			$this->settings->mame
		);
		$script  = $this->publishing($this->settings->gameData, $this->settings->dat($folder));
		if ($sets)
			// Each profiler step reads the sets file from the run's directory, where it starts.
			$script = $command(['verify' => '1'])->script($this->settings->work) . "cd \"\$run\"\n" . $command(['playing' => '1'])->script($this->settings->work)
				. $script . "cd \"\$run\"\n" . $command(['plugin-test' => '1'])->script($this->settings->work);
		$this->runs->start("Bring up to date $folder (" . count($sets) . ' sets)', $script, '/', $command([])->files());
	}

	/**
	 * The fresh setup's steps in order, each done when what it makes exists: label, done, the page that does it.
	 *
	 * @return list<array{string, bool, string}>
	 */
	private function setup(?string $folder): array {
		$work = $this->settings->work;
		$mame = $this->mame();
		return [
			['Back up and clean the old Discovery and Deployment files', (new Seeder($work))->cleaned() !== null || ($folder !== null && $this->profiles()->cleaned() !== null), '/machines#deployment'],
			['Set the MAME directory', $folder !== null && !in_array(false, array_column($mame->check(), 1), true), '/settings'],
			['Set the cabinet: players, coin slots, coinage', $this->settings->players > 0 || $this->settings->slots > 0 || $this->settings->coinage !== '', '/settings'],
			['Make a list of your sets, or use them all', array_diff(array_keys($this->lists->all()), [Lists::DEPLOY]) !== [], '/lists'],
			['Seed the sets that need hands', (new Seeder($work))->reviewed() !== [], '/seeds'],
			['Profile', $folder !== null && $this->table($folder) !== null, '/profiler'],
			['Shape the machines', is_file("$work/config/machines.txt"), '/machines'],
			['Publish gameData and credits.dat', $mame !== null && is_file($this->settings->gameData) && is_file($mame->plugin() . '/credits.dat'), '/publish'],
			['Plugin test', $folder !== null && (new PluginTest($work))->results($folder) !== [], '/plugin'],
			['Deploy', array_key_exists(Lists::DEPLOY, $this->lists->all()) && is_dir($this->settings->deploy), '/deploy'],
		];
	}

	/**
	 * What needs a hand, by kind: how many sets, where to see them and the one action that clears them, if there is
	 * one. Kinds with none are left out.
	 *
	 * @return list<array{label: string, count: int, link: string, action: ?array{string, string, string}}>
	 */
	private function todo(string $folder): array {
		$counts   = $this->table($folder)?->counts() ?? [];
		$machines = $this->profiles();
		$behind   = $this->behind();
		$todo     = [];
		foreach (self::QUEUES as $result => $label)
			$todo[] = ['label' => $label, 'count' => $counts[$result] ?? 0, 'link' => '/seeds?tab=queue&source=' . urlencode($result), 'action' => null];
		return array_values(array_filter([
			...$todo,
			['label' => 'Seed newer than the result, or no result', 'count' => count($this->outdated()), 'link' => '/results', 'action' => ['/', 'profile', 'Profile them']],
			['label' => 'Seeded, without Deployment files', 'count' => count(Machines::undeployed($this->discovery(), $this->mame()->nvram(), $this->mame()->cfg())), 'link' => '/machines#undeployed', 'action' => ['/machines', 'starts', 'Start from Discovery']],
			['label' => 'Verified, game state not searched', 'count' => count($this->ungamed($folder)), 'link' => '/results?game=none&status=success%3A', 'action' => ['/', 'playing', 'Find game state']],
			['label' => "MAME's cfg differs from Machines", 'count' => count($machines->mismatches()), 'link' => '/machines?filter=cfg', 'action' => null],
			['label' => 'Plugin test failed', 'count' => count(array_filter((new PluginTest($this->settings->work))->results($folder), fn(array $test): bool => $test['result'] === 'fail')), 'link' => '/plugin', 'action' => null],
			['label' => 'Published files behind: ' . implode('; ', $behind), 'count' => count($behind), 'link' => '/publish', 'action' => ['/publish', 'publish', 'Publish now']],
		], fn(array $item): bool => $item['count'] > 0));
	}

	public function settings(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->settings->host     = $_POST['host'];
			$this->settings->port     = (int) $_POST['port'];
			$this->settings->keepRuns = (int) $_POST['keep_runs'];
			$this->settings->rows     = (int) $_POST['rows'];
			$this->settings->jobs     = $_POST['jobs'];
			$this->settings->players  = (int) $_POST['players'];
			$this->settings->slots    = (int) $_POST['slots'];
			$this->settings->coinage  = $_POST['coinage'];
			$this->settings->mame     = $_POST['mame'] === '' ? '' : (realpath(rtrim($_POST['mame'], '/')) ?: throw new \InvalidArgumentException("No such directory: $_POST[mame]"));
			// Login fields are disabled, so not sent, on a loopback address; an empty password keeps the saved one.
			if (isset($_POST['user'])) {
				$this->settings->user = $_POST['user'];
				if ($_POST['user'] === '')
					$this->settings->password = '';
				elseif ($_POST['password'] !== '')
					$this->settings->password = password_hash($_POST['password'], PASSWORD_DEFAULT);
			}
			$this->settings->save();
			$this->mame = null;
			// A new MAME directory gets its missing folders, as MAME would need them.
			$this->mame()?->prepare();
			View::redirect('/settings');
			return;
		}
		View::render('settings', 'Settings', [
			'settings'  => $this->settings,
			'mame'      => $this->mame(),
			'folder'    => $this->folder(),
			'resources' => (new Resources($this->settings->work))->rows(),
			'busy'      => $this->runs->current()?->state() === RunState::Running,
		]);
	}

	/**
	 * Setup pack: downloads this cabinet's setup, or starts a run importing one, which replaces it.
	 */
	public function setupPack(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->runs->start('Import setup pack', escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/pack.php') . ' --work '
				. escapeshellarg($this->settings->work) . ' --import ' . escapeshellarg($_POST['pack']) . "\n", '/settings');
			View::redirect('/run?name=current');
			return;
		}
		header('Content-Type: application/x-xz');
		header('Content-Disposition: attachment; filename="setup-' . date('Ymd-His') . '.tar.xz"');
		(new Pack($this->settings))->export('-');
	}

	/**
	 * Deploy's settings: its directory and the resource sources. Add and Delete save the rows as they stand.
	 */
	public function deploySettings(): void {
		$deploy = rtrim($_POST['deploy'], '/');
		if (!str_starts_with($deploy, '/'))
			throw new \InvalidArgumentException("The deploy directory must be an absolute path: $deploy");
		$this->settings->deploy = $deploy;
		$this->settings->save();
		$rows = array_map(fn(string $type, string $source): array => [$type, $source], $_POST['type'], $_POST['source']);
		if (str_starts_with($_POST['action'], 'delete:'))
			unset($rows[(int) substr($_POST['action'], strlen('delete:'))]);
		(new Resources($this->settings->work))->save(array_values($rows));
		View::redirect('/settings#deploy');
	}

	/**
	 * The Deploy list and what to copy of it; a POST starts the copy as a run.
	 */
	public function deploy(): void {
		$sets = array_key_exists(Lists::DEPLOY, $this->lists->all()) ? $this->lists->get(Lists::DEPLOY) : [];
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$parts = array_intersect(array_keys(Deployer::PARTS), array_keys($_POST['parts']));
			$this->runs->start('Deploy ' . count($sets) . ' sets', 'cd ' . escapeshellarg($this->settings->mame) . "\n"
				. escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/deploy.php') . ' --work ' . escapeshellarg($this->settings->work)
				. ' --parts ' . implode(',', $parts) . (isset($_POST['only']) ? ' --only' : '') . "\n", '/deploy');
			View::redirect('/run?name=current');
			return;
		}
		$missing = "{$this->settings->deploy}/missing-resources.tsv";
		View::render('deploy', 'Deploy', [
			'sets'     => $sets,
			'settings' => $this->settings,
			'missing'  => is_file($missing) ? ['path' => $missing, 'count' => count(file($missing)) - 1] : null,
			'busy'     => $this->runs->current()?->state() === RunState::Running,
			'behind'   => $this->behind(),
		]);
	}

	/**
	 * The MAME directory's own actions: creating its missing folders, fetching a support file.
	 */
	public function mameAction(): void {
		match ($_POST['action']) {
			'prepare' => $this->mame()->prepare(),
			'fetch'   => $this->mame()->fetch($_POST['file'], $_POST['source']),
		};
		View::redirect('/settings');
	}

	public function profiler(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$form = $_POST;
			if ($form['list'] !== '')
				$form['sets'] .= "\n" . implode("\n", $this->lists->get($form['list']));
			$this->profile(new ProfilerCommand($form, $this->folder(), $this->settings->mame), '/profiler');
			View::redirect('/run?name=current');
			return;
		}
		$folder = $this->folder();
		View::render('profiler', 'Profiler', [
			'folder'   => $folder,
			// Another version's results, offered as hints; the version run never hints itself.
			'hints'    => array_values(array_diff(ResultsTable::folders($this->settings->work), [$folder])),
			'work'     => $this->settings->work,
			'current'  => $this->runs->current(),
			'lists'    => $this->lists->picker(),
			'list'     => $_GET['list'] ?? '',
			'jobs'     => $this->settings->jobs,
		]);
	}

	public function run(): void {
		$run = $this->runs->get($_GET['name'] ?? $_POST['name']);
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'stop'   => $run->stop(),
				'rerun'  => $this->runs->start($run->title(), $run->script(), $run->from(), $run->files()),
				'delete' => $this->runs->delete($run->name()),
			};
			View::redirect($_POST['action'] === 'delete' ? '/' : '/run?name=current');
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
		foreach ($run->sets() as $section => $sets) {
			// A second step on the same version: "<folder>:<step>".
			$results = 'results/' . explode(':', $section)[0];
			foreach (['results.tsv', 'credits.dat', ...array_map(fn(string $set): string => "logs/$set.log", $sets)] as $name)
				if (is_file("$work/$results/$name"))
					$files[] = "$results/$name";
		}
		$this->download('run-' . date('Ymd-His', $run->started()), array_unique($files));
	}

	/**
	 * Downloads a page's result files of the current MAME version as .tar.xz: results (results.tsv, credits.dat),
	 * plugin (plugin-tests.tsv) or seeds (review.tsv and the ignore list it adds to).
	 */
	public function packResults(): void {
		$folder = $this->folder();
		$what   = $_GET['what'];
		$files  = match ($what) {
			'results' => ["results/$folder/results.tsv", "results/$folder/credits.dat"],
			'plugin'  => ["results/$folder/plugin-tests.tsv"],
			'seeds'   => ['seeds/review.tsv', 'config/ignore.txt'],
		};
		$this->download("$what-$folder-" . date('Ymd-His'), array_values(array_filter($files, fn(string $file): bool => is_file("{$this->settings->work}/$file"))));
	}

	/**
	 * Sends these files, relative to the work directory, as <name>.tar.xz.
	 *
	 * @param string[] $files
	 */
	private function download(string $name, array $files): void {
		$list = tempnam(sys_get_temp_dir(), 'ledspicer-pack-');
		file_put_contents($list, implode("\n", $files) . "\n");
		header('Content-Type: application/x-xz');
		header("Content-Disposition: attachment; filename=\"$name.tar.xz\"");
		passthru('tar cJf - -C ' . escapeshellarg($this->settings->work) . ' -T ' . escapeshellarg($list));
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
		$folder = $this->folder();
		if ($folder === null) {
			View::render('results', 'Results', ['folder' => null]);
			return;
		}
		$mame     = $this->mame()->mame;
		$cache    = "{$this->settings->work}/cache/$folder";
		$table    = $this->table($folder);
		$lists    = $this->lists->all();
		$source   = $_REQUEST['source'] ?? ($table ? 'results' : 'romset');
		$status   = $_REQUEST['status'] ?? '';
		$search   = $_REQUEST['search'] ?? '';
		$filter   = new SetFilter($_REQUEST);
		$machines = Index::load($mame, $cache);
		$known    = Index::titles($mame, $cache);
		$catver   = is_file($mame->catver) ? new Catver($mame->catver) : null;
		$listed   = $filter->values['list'] === '' ? [] : array_fill_keys($this->lists->get($filter->values['list']), true);
		$sets     = match ($source) {
			'results' => array_map('strval', array_keys($table?->rows ?? [])),
			'romset'  => $this->collection($machines),
			default   => $this->lists->get($source),
		};
		$playing = $this->playing($folder);
		$game    = $_REQUEST['game'] ?? '';
		$columns = [...$table?->columns ?? ['set', 'status', 'reason'], 'game', 'game_at', 'year', 'manufacturer', 'category'];
		$blank   = array_fill_keys($columns, '');
		$rows    = [];
		foreach ($sets as $set) {
			$state = $playing[$set] ?? null;
			$extra = [
				'game'         => $state === null ? '' : rtrim("$state[status]:$state[reason]", ':'),
				'game_at'      => $state === null || $state['status'] !== Status::Success->value ? '' : "$state[cpu] $state[space] $state[address] idle=$state[idle] playing=$state[playing]",
				'year'         => $known[$set]['year'] ?? '',
				'manufacturer' => $known[$set]['manufacturer'] ?? '',
				'category'     => $catver?->category($set) ?? '',
			];
			$row = [...$blank, ...$table?->rows[$set] ?? ['set' => $set], ...$extra];
			if (
				($status === '' || "$row[status]:$row[reason]" === $status)
				&& ($game === '' || $row['game'] === ($game === 'none' ? '' : $game))
				&& ($search === '' || stripos("$set " . ($row['family'] ?? '') . " " . ($known[$set]['title'] ?? ''), $search) !== false)
				&& $filter->passes($machines[$set] ?? null, $extra, $listed, $set)
			)
				$rows[$set] = $row;
		}
		if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'forget') {
			$this->forget($folder, array_map('strval', array_keys(array_intersect_key($rows, $table->rows))));
			View::redirect(View::here());
			return;
		}
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$name = $_POST['action'] === 'deploy' ? Lists::DEPLOY : $_POST['name'];
			$sets = array_map('strval', array_keys($rows));
			match ($_POST['action']) {
				'replace'       => $this->lists->save($name, $sets),
				'add', 'deploy' => $this->lists->mark($name, $sets, true),
				'remove'        => $this->lists->mark($name, $sets, false),
			};
			View::redirect('/list?name=' . urlencode($name));
			return;
		}
		View::render('results', 'Results', [
			'folder'     => $folder,
			'table'      => $table,
			'lists'      => $lists,
			'pickers'    => $this->lists->picker(),
			'source'     => $source,
			'status'     => $status,
			'game'       => $game,
			'games'      => $this->gameCounts($playing),
			'search'     => $search,
			'filter'     => $filter,
			'categories' => $catver?->categories() ?? [],
			'columns'    => $columns,
			'total'      => count($rows),
			'profiled'   => $table === null ? 0 : count(array_intersect_key($rows, $table->rows)),
			'busy'       => $this->runs->current()?->state() === RunState::Running,
			'rows'       => View::page(View::sort($rows)),
			'titles'     => array_map(fn(array $t): string => $t['title'], $known),
		]);
	}

	/**
	 * One set at a glance: its result, plugin test, seed and machine profile, with the ways to act on each, and back to
	 * the page it was opened from. A POST profiles it again.
	 */
	public function set(): void {
		$folder = $this->folder();
		$set    = $_REQUEST['set'];
		$from   = View::from();
		$here   = '/set?' . http_build_query(['set' => $set] + ($from === null ? [] : ['from' => $from]));
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'profile'  => $this->profileNow($set, $folder, $here),
				'deploy'   => $this->lists->mark(Lists::DEPLOY, [$set], true),
				'undeploy' => $this->lists->mark(Lists::DEPLOY, [$set], false),
				'forget'   => $this->forget($folder, [$set]),
			};
			View::redirect(match ($_POST['action']) {
				'profile' => '/run?name=current',
				// The set has no result left to show: back to the page it came from.
				'forget'  => $from ?? '/results',
				default   => $here,
			});
			return;
		}
		$log      = "{$this->settings->work}/results/$folder/logs/$set.log";
		$title    = $this->titles($folder)[$set] ?? null;
		$seeder   = new Seeder($this->settings->work);
		$machines = $this->profiles();
		View::render('set', $title === null ? $set : "$set: $title", [
			'set'      => $set,
			'folder'   => $folder,
			'from'     => $from,
			'row'      => $this->table($folder)?->rows[$set] ?? null,
			'game'     => $this->playing($folder)[$set] ?? null,
			'log'      => is_file($log) ? file_get_contents($log) : null,
			'test'     => (new PluginTest($this->settings->work))->results($folder)[$set] ?? null,
			'seed'     => $seeder->seeds()[$set] ?? null,
			'review'   => $seeder->reviewed()[$set] ?? null,
			'machines' => isset($machines->sets[$set]) ? $machines : null,
			'deploy'   => array_key_exists(Lists::DEPLOY, $this->lists->all()) && in_array($set, $this->lists->get(Lists::DEPLOY), true),
			'busy'     => $this->runs->current()?->state() === RunState::Running,
		]);
	}

	/**
	 * Drops the sets' profiler and playing rows of the MAME version, so the next run searches them afresh instead of
	 * trying their old counter first.
	 *
	 * @param string[] $sets
	 */
	private function forget(string $folder, array $sets): void {
		if ($this->runs->current()?->state() === RunState::Running)
			throw new \LogicException('A run is writing the results');
		foreach (['results.tsv' => Results::COLUMNS, 'playing.tsv' => Results::PLAYING] as $name => $columns) {
			$path = "{$this->settings->work}/results/$folder/$name";
			if (!is_file($path))
				continue;
			$results = new Results($path, $columns);
			foreach ($sets as $set)
				$results->remove($set);
			$results->save();
		}
	}

	/**
	 * gameData and credits.dat from the same settings, published together; the last gameData's report.
	 * A POST writes both and copies the dat into place.
	 */
	public function publish(): void {
		$folder   = $this->folder();
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			// "Publish now" elsewhere sends no paths: the saved ones.
			$gameData = $_POST['gamedata'] ?? $this->settings->gameData;
			$dat      = $_POST['dat'] ?? $this->settings->dat($folder);
			$this->runs->start("Publish $folder", $this->publishing($gameData, $dat), '/publish');
			View::redirect('/run?name=current');
			return;
		}
		$written   = "{$this->settings->work}/results/$folder/credits.dat";
		$published = $this->settings->dat($folder ?? '');
		$info      = pathinfo($this->settings->gameData);
		$report    = "$info[dirname]/$info[filename]-report.tsv";
		$rows      = is_file($report) ? Tsv::read($report, Builder::REPORT) : [];
		$reason    = $_GET['reason'] ?? '';
		$counts    = array_count_values(array_column($rows, 1));
		arsort($counts);
		View::render('publish', 'Publish', [
			'folder'    => $folder,
			'settings'  => $this->settings,
			'dat'       => [
				'path'      => $published,
				'written'   => is_file($written) ? filemtime($written) : null,
				'published' => is_file($published) ? filemtime($published) : null,
				'changes'   => is_file($written) && is_file($published) ? self::changes($written, $published) : null,
			],
			'report'    => $report,
			'generated' => is_file($this->settings->gameData) ? filemtime($this->settings->gameData) : null,
			'cfgDiffer' => $folder === null ? 0 : count($this->profiles()->mismatches()),
			// The dat leaves out players gameData lacks; players results lack need a profile.
			'short'     => is_file($this->settings->gameData) ? $this->table($folder)?->short(GameDataFile::players($this->settings->gameData)) ?? [] : [],
			'counts'    => $counts,
			'reason'    => $reason,
			'rows'      => $reason === '' ? [] : array_filter($rows, fn(array $row): bool => $row[1] === $reason),
		]);
	}

	public function lists(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$sets = match ($_POST['source']) {
				'family' => Lists::family("{$this->settings->work}/cache/{$this->folder()}/index.tsv", trim($_POST['key'])),
				'file'   => Lists::parse(file_get_contents($_FILES['file']['tmp_name'])),
				'sets'   => Lists::parse($_POST['sets']),
			};
			if (!$sets)
				throw new \InvalidArgumentException('The list would be empty');
			// An imported list is named after its file unless a name is given: "My Favorites (old)" -> "My-Favorites-old".
			$name = $_POST['name'] !== '' ? $_POST['name'] : trim(preg_replace('/[^\w.\-]+/', '-', pathinfo($_FILES['file']['name'], PATHINFO_FILENAME)), '-');
			$this->lists->save($name, $sets);
			View::redirect('/list?name=' . urlencode($name));
			return;
		}
		View::render('lists', 'Set lists', [
			'lists'  => $this->lists->all(),
			'family' => is_file("{$this->settings->work}/cache/{$this->folder()}/index.tsv"),
		]);
	}

	public function list(): void {
		$name = $_REQUEST['name'];
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			match ($_POST['action']) {
				'delete' => $this->lists->delete($name),
				'save'   => $this->lists->save($name, Lists::parse($_POST['sets'])),
				// Each unknown name picked is removed or replaced by a candidate or a set typed in; the rest stay.
				'review' => $this->lists->save($name, array_merge(...array_map(fn(string $set): array => match ($choice = $_POST['choice'][$set] ?? null) {
					null     => [$set],
					'remove' => [],
					'other'  => Lists::parse($_POST['other'][$set]) ?: [$set],
					default  => [$choice],
				}, $this->lists->get($name)))),
			};
			View::redirect($_POST['action'] === 'delete' ? '/lists' : '/list?name=' . urlencode($name));
			return;
		}
		$sets    = $this->lists->get($name);
		$folder  = $this->folder();
		$titles  = $this->titles($folder);
		// Lists outlive MAME versions: names this one lacks stay until reviewed.
		$unknown = $folder === null ? [] : array_values(array_diff($sets, array_map('strval', array_keys($titles))));
		$index   = $unknown ? Index::load($this->mame()->mame, "{$this->settings->work}/cache/$folder") : [];
		View::render('list', $name, [
			'name'       => $name,
			'sets'       => $sets,
			'folder'     => $folder,
			'titles'     => $titles,
			'candidates' => array_combine($unknown, array_map(fn(string $set): array => Lists::candidates($set, $index), $unknown)),
		]);
	}

	/**
	 * Prunes a list's families: the members of each, kept or dropped by hand after a look in MAME, or by another
	 * list of picks. A family is a parent and its clones present in the list.
	 */
	public function prune(): void {
		$name     = $_REQUEST['name'];
		$folder   = $this->folder();
		$mame     = $this->mame()->mame;
		$machines = Index::load($mame, "{$this->settings->work}/cache/$folder");
		$sets     = $this->lists->get($name);
		$back     = '/list/prune?' . http_build_query(array_intersect_key($_GET, array_flip(['name', 'picks', 'page'])));
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			// Test buttons name their set: "test:<set>".
			[$action, $set] = explode(':', $_POST['action'], 2) + [1 => ''];
			match ($action) {
				// Unticked members of the families on this page leave the list.
				'save'  => $this->lists->save($name, array_diff($sets, array_diff($_POST['shown'], $_POST['keep'] ?? []))),
				'picks' => $this->lists->save($name, Pruner::keepPicks($sets, $this->lists->get($_POST['picks']), $machines)),
				'test'  => $this->profiles()->test($set, $this->settings->mame),
			};
			View::redirect($back);
			return;
		}
		$picks    = $_GET['picks'] ?? '';
		$families = Pruner::families($sets, $machines);
		$shown    = View::page($families);
		$sources  = (new Resources($this->settings->work))->sources();
		$table    = $this->table($folder);
		View::render('prune', "Prune $name", [
			'name'     => $name,
			'lists'    => array_diff(array_keys($this->lists->all()), [$name]),
			'picks'    => $picks,
			'leaving'  => $picks === '' ? null : count($sets) - count(Pruner::keepPicks($sets, $this->lists->get($picks), $machines)),
			'total'    => count($families),
			'families' => $shown,
			'machines' => $machines,
			'known'    => Index::titles($mame, "{$this->settings->work}/cache/$folder"),
			'results'  => $table?->rows ?? [],
			'previews' => array_filter(array_map(fn(string $set): ?string => Pruner::preview($set, $sources), array_combine($members = array_merge(...array_values($shown)), $members))),
			'opened'   => $this->profiles()->opened(),
		]);
	}

	/**
	 * A set's preview image, found as the Prune page found it.
	 */
	public function preview(): void {
		$path = Pruner::preview($_GET['set'], (new Resources($this->settings->work))->sources());
		header('Content-Type: ' . mime_content_type($path));
		readfile($path);
	}

	/**
	 * Seeding at the MAME window, in two tabs: a queue (one version's needs_setup sets or a list) and a single set picked
	 * by name; each shows the current set's session and its outcome. The seed list goes under both. A POST acts on a
	 * set and returns to its tab.
	 */
	public function seeds(): void {
		$seeder  = new Seeder($this->settings->work);
		$version = $this->folder();
		// A session takes the page over until it gets an outcome; opened elsewhere, it shows as a single set.
		$active  = $seeder->active();
		// A queue runs once its source is chosen ("" is needs_setup); all: sets with an outcome stay in it.
		$running = isset($_REQUEST['source']);
		$tab     = $_REQUEST['tab'] ?? ($running || $active === null && !isset($_GET['set']) ? 'queue' : 'set');
		$source  = $_REQUEST['source'] ?? '';
		$all     = ($_REQUEST['all'] ?? '') !== '';
		$back    = '/seeds?' . http_build_query(['tab' => $tab] + ($tab === 'queue' && $running ? ['source' => $source] + ($all ? ['all' => 1] : []) : []));
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$set    = $_POST['set'] ?? '';
			// A session opened from another page (a set's) goes back there once it has an outcome.
			$return = $set === '' ? '' : $seeder->back($set);
			match ($_POST['action']) {
				'open'       => $seeder->open($set, $version, $this->settings->mame, null, View::from($_POST['back'] ?? null) ?? ''),
				'open_seed'  => $seeder->open($set, $version, $this->settings->mame, $this->seedOf($set), View::from($_POST['back'] ?? null) ?? ''),
				'guide'      => SeedingGuide::add("{$this->settings->work}/config/seeding.txt", trim($_POST['key']), $_POST['kind'], $_POST['text']),
				'good'       => $this->good($seeder, $set, $version),
				'clean'      => $seeder->clean(),
				'not_needed' => $seeder->notNeeded($set, $version, $_POST['note']),
				'ignore'     => $seeder->ignore($set, $version, $_POST['cause'], $_POST['note']),
				'skip'       => $seeder->discard($set),
				'abort'      => $active !== null ? $seeder->abort($active) : null,
				'test'       => $seeder->test($set, $this->settings->mame),
				'delete'     => $seeder->delete($set),
				'delete_cfg' => $seeder->deleteCfg($set),
				'profile'    => $this->profileNow($set, $version, $back),
			};
			View::redirect(match (true) {
				$_POST['action'] === 'abort'   => '/seeds?tab=queue',
				$_POST['action'] === 'profile' => '/run?name=current',
				$return !== '' && in_array($_POST['action'], ['skip', 'good', 'not_needed', 'ignore'], true) => $return,
				// The queue moves on after an outcome; a single set stays shown.
				$tab === 'queue' && in_array($_POST['action'], ['skip', 'good', 'not_needed', 'ignore'], true) => "$back&after=$set",
				$set !== ''                    => "$back&set=" . urlencode($set),
				default                        => $back,
			});
			return;
		}
		$sets    = !$running ? [] : (isset(self::QUEUES[$source]) ? $this->resultSets($version, $source) : $this->lists->get($source));
		// A list's set with its group's seed needs nothing here; one a result brings back may need its own after all.
		$covered = $all || isset(self::QUEUES[$source]) ? [] : $this->discovery()->covered();
		$queue   = $all ? $sets : array_values(array_filter($seeder->queue($sets), fn(string $set): bool => !isset($covered[$set])));
		$after   = array_search($_GET['after'] ?? null, $queue, true);
		$set     = $active ?? $_GET['set'] ?? ($tab === 'queue' ? $queue[$after === false ? 0 : $after + 1] ?? null : null);
		// The set's kind: NVRAM, DIP settings alone, or MAME's output when it fails on the set.
		$nvram   = null;
		$passed  = [];
		if ($version !== null && $set !== null) {
			$probe   = new NvramProbe("{$this->settings->work}/cache/$version/nvram.tsv", $this->settings->mame);
			$seeder->teach($set, $probe);
			$nvram   = $probe->has($set);
			// A list's set without NVRAM needs nothing here: the profiler sets its DIPs at boot. Its own result
			// brings it back through a queue above when it needs a hand after all.
			$results = $this->table($version)?->rows ?? [];
			while ($tab === 'queue' && $running && !$all && !isset(self::QUEUES[$source]) && $active === null && $nvram === false
				&& !isset(self::QUEUES[isset($results[$set]) ? "{$results[$set]['status']}:{$results[$set]['reason']}" : ''])) {
				$seeder->notNeeded($set, $version, 'no NVRAM: the profiler sets its DIPs');
				$passed[] = $set;
				$set      = $queue[array_search($set, $queue, true) + 1] ?? null;
				$nvram    = $set === null ? null : $probe->has($set);
			}
		}
		View::render('seeds', 'Prepare for Discovery', [
			'version'  => $version,
			'tab'      => $tab,
			'running'  => $running,
			'source'   => $source,
			'all'      => $all,
			'back'     => $back,
			'lists'    => array_keys($this->lists->picker()),
			'queue'    => $queue,
			'set'      => $set,
			'nvram'    => $nvram,
			'passed'   => $passed,
			'active'   => $active,
			'seeder'   => $seeder,
			'busy'     => $this->runs->current()?->state() === RunState::Running,
			'titles'   => $this->titles($version),
			'queues'   => self::QUEUES,
			'outdated' => $version === null || $active !== null ? [] : $this->outdated(),
			// The set whose seed it takes: its own or its group's; the sets sharing it.
			'source'   => $set === null ? null : $this->seedOf((string) $set),
			'group'    => $set === null ? [] : $this->discovery()->group($this->index()[$set]),
			'guide'    => fn(string $set): array => [...$this->preparation($version, $set), ...$this->guide()->notes($this->ruleKeys($version, $set))],
		]);
	}

	/**
	 * The seeding guide: the repository's notes, then the user's.
	 */
	private function guide(): SeedingGuide {
		return new SeedingGuide([dirname(__DIR__, 2) . '/mame-credits/config/seeding.txt', "{$this->settings->work}/config/seeding.txt"]);
	}

	/**
	 * A set's keys in config files, least specific first, from the version's index; the set's own alone without one.
	 *
	 * @return string[]
	 */
	private function ruleKeys(string $version, string $set): array {
		$index = "{$this->settings->work}/cache/$version/index.tsv";
		foreach (is_file($index) ? Tsv::read($index, Machine::FIELDS) : [] as $row) {
			$machine = array_combine(Machine::FIELDS, $row);
			if ($machine['name'] === $set)
				return [$machine['sourcefile'], $machine['cloneof'], $set, "=$set"];
		}
		return [$set, "=$set"];
	}

	/**
	 * Plugin test: a set in a MAME window with the coinop plugin, checked against what the plugin reports.
	 * A session takes the page over until it is saved or skipped.
	 */
	public function pluginTest(): void {
		$test    = new PluginTest($this->settings->work);
		$version = $this->folder();
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$active = $test->active();
			// Where the test goes once saved or skipped: a set's page, or the next set of a queue.
			$back   = $active['back'] ?? '';
			$queue  = self::pluginQueueOf($back);
			match ($_POST['action']) {
				// The search offers "<set>: <title>"; Launch again keeps the session's way back.
				'launch' => $this->launch($test, explode(':', $_POST['set'])[0], View::from($_POST['back'] ?? null) ?? $back),
				'queue'  => $this->launchNext($test, $version, $_POST['queue'], ''),
				'auto'   => $this->profile(new ProfilerCommand([
					'sets'        => $_POST['source'] === '' ? '' : implode("\n", $this->lists->get($_POST['source'])),
					'plugin-test' => '1',
					'extra'       => '',
					'jobs'        => $_POST['jobs'],
				] + (isset($_POST['force']) ? ['force' => '1'] : []) + array_fill_keys(array_diff(ProfilerCommand::VALUES, ['jobs']), ''), $version, $this->settings->mame), '/plugin'),
				'stop'   => $test->stop(),
				'save'   => $test->save($_POST['outcomes'] ?? [], $_POST['others'] ?? [], $_POST['notes']),
				'skip'   => $test->skip(),
				'end'    => $test->skip(),
			};
			if ($_POST['action'] === 'auto') {
				View::redirect('/run?name=current');
				return;
			}
			$done = in_array($_POST['action'], ['save', 'skip'], true);
			if ($done && $queue !== null)
				$this->launchNext($test, $version, $queue['queue'], $queue['after']);
			View::redirect($done && $queue === null && $back !== '' ? $back : '/plugin');
			return;
		}
		$active = $test->active();
		$idle   = $active === null && $version !== null;
		$dat    = $idle && is_file($this->mame()->plugin() . '/credits.dat') ? CreditsDat::sets($this->mame()->plugin() . '/credits.dat') : [];
		$lists  = array_keys($this->lists->picker());
		View::render('plugin', 'Plugin test', [
			'version'  => $version,
			'set'      => $active['set'] ?? $_GET['set'] ?? '',
			'active'   => $active,
			'test'     => $test,
			'problems' => $idle ? $this->pluginProblems($version) : [],
			'behind'   => $idle ? $this->behind() : [],
			'titles'   => $this->titles($version),
			// Sets in each queue: the fixed ones, then the lists.
			'queues'   => $idle && $dat ? array_combine($names = [...array_keys(self::PLUGIN_QUEUES), ...$lists], array_map(fn(string $queue): int => count($this->pluginQueue($test, $version, $queue)), $names)) : [],
			'lists'    => $lists,
			'dat'      => count($dat),
			'busy'     => $this->runs->current()?->state() === RunState::Running,
			'jobs'     => $this->settings->jobs,
			'queue'    => $active === null ? null : self::pluginQueueOf($active['back'])['queue'] ?? null,
		]);
	}

	/**
	 * The queue and the set last launched from it, when a test's way back is a queue.
	 *
	 * @return ?array{queue: string, after: string}
	 */
	private static function pluginQueueOf(string $back): ?array {
		if (!str_starts_with($back, '/plugin?'))
			return null;
		parse_str(substr($back, strlen('/plugin?')), $query);
		return $query;
	}

	/**
	 * A hand test queue's sets, in credits.dat order (a list's own order for a list), the plugin's dat sets only.
	 *
	 * @return list<string>
	 */
	private function pluginQueue(PluginTest $test, string $version, string $queue): array {
		$dat     = CreditsDat::sets($this->mame()->plugin() . '/credits.dat');
		$results = $test->results($version);
		return array_values(match ($queue) {
			'untested' => array_filter($dat, fn(string $set): bool => !isset($results[$set])),
			'failed'   => array_filter($dat, fn(string $set): bool => ($results[$set]['result'] ?? '') === 'fail'),
			'auto'     => array_filter($dat, fn(string $set): bool => ($results[$set]['by'] ?? '') === 'auto'),
			default    => array_intersect($this->lists->get($queue), $dat),
		});
	}

	/**
	 * Launches the queue's set after the one just tested (the first without one), its way back the queue itself.
	 */
	private function launchNext(PluginTest $test, string $version, string $queue, string $after): void {
		$order = $queue === 'untested' || $queue === 'failed' || $queue === 'auto'
			? CreditsDat::sets($this->mame()->plugin() . '/credits.dat') : $this->lists->get($queue);
		$from  = $after === '' ? 0 : array_search($after, $order, true) + 1;
		$next  = current(array_intersect(array_slice($order, $from), $this->pluginQueue($test, $version, $queue)));
		if ($next !== false)
			$this->launch($test, $next, '/plugin?' . http_build_query(['queue' => $queue, 'after' => $next]));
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
	 * What keeps the version from plugin tests, each with where to fix it.
	 *
	 * @return list<array{string, string, bool}> message, link, blocking.
	 */
	private function pluginProblems(string $version): array {
		$mame = $this->mame();
		if (!is_dir($mame->plugin()))
			return [["No coinop plugin in {$mame->plugin()}", '/settings', true]];
		if (!is_file($mame->plugin() . '/credits.dat'))
			return [["No credits.dat in the plugin folder", '/publish', true]];
		// Plugin test plays MAME's own files: a seeded set without them boots blank.
		$undeployed = count(Machines::undeployed($this->discovery(), $mame->nvram(), $mame->cfg()));
		return $undeployed ? [["Seeded sets without Deployment files, which boot blank: $undeployed", '/machines#undeployed', false]] : [];
	}

	/**
	 * Published files older than what they are made of: Publish was not run since. By file dates, so a change that
	 * alters nothing published still counts until the next Publish.
	 *
	 * @return list<string> each file behind and the newer file it is made of.
	 */
	private function behind(): array {
		$mame = $this->mame();
		if ($mame === null)
			return [];
		$tools   = dirname(__DIR__, 2);
		$sources = [
			// The plugin reads its own folder's copy; a link there follows to the published file.
			"the plugin's credits.dat" => [$mame->plugin() . '/credits.dat', [
				"{$this->settings->work}/results/{$mame->mame->folder}/results.tsv", "{$this->settings->work}/results/{$mame->mame->folder}/playing.tsv", $this->settings->gameData,
			]],
			'gameData'                 => [$this->settings->gameData, [
				"{$this->settings->work}/config/machines.txt", "{$this->settings->work}/settings.ini", $mame->mame->binary, $mame->mame->catver, $mame->mame->nplayers,
				...glob("$tools/gamedata/config/*.txt"),
			]],
		];
		$behind = [];
		foreach ($sources as $label => [$published, $inputs])
			if (is_file($published))
				foreach ($inputs as $input)
					if (is_file($input) && filemtime($input) > filemtime($published)) {
						$behind[] = "$label is older than " . basename($input);
						break;
					}
		return $behind;
	}

	/**
	 * The ROM set: what the rompath holds, ignored sets left out.
	 *
	 * @param array<string, Machine> $machines
	 * @return list<string>
	 */
	private function collection(array $machines): array {
		$mame = $this->mame()->mame;
		return SetFilter::romSet($machines, $mame->present(), new Rules(
			array_filter([dirname(__DIR__, 2) . '/mame-credits/config/ignore.txt', "{$this->settings->work}/config/ignore.txt"], 'is_file'),
			false,
			$mame->version
		));
	}

	/**
	 * Sets of the collection whose Discovery seed, their own or their group's, is newer than their result, or that
	 * have none. Results from before results had a date count as current.
	 *
	 * @return list<string>
	 */
	private function outdated(): array {
		$mame       = $this->mame()->mame;
		$work       = $this->settings->work;
		$path       = "$work/results/$mame->folder/results.tsv";
		$results    = is_file($path) ? Results::read($path) : [];
		$collection = array_flip($this->collection(Index::load($mame, "$work/cache/$mame->folder")));
		$dates      = [];
		$outdated   = [];
		foreach ($this->discovery()->covered() as $set => $source) {
			$dates[$source] ??= max(array_map('filemtime', glob("$work/seeds/{nvram/$source,cfg/$source.cfg}", GLOB_BRACE)));
			$date = $results[$set]['date'] ?? null;
			if (isset($collection[$set]) && ($date === null || $date !== '' && strtotime($date) < $dates[$source]))
				$outdated[] = (string) $set;
		}
		return $outdated;
	}

	/**
	 * The sets the version's plugin can test, those in its credits.dat, as "<set>: <title>"; none without one.
	 *
	 * @return string[]
	 */
	/**
	 * Set fields' suggestions: up to 50 "<set>: <title>" holding the text, of the version's machines or (scope dat) of
	 * the plugin's credits.dat; sets starting with it first.
	 */
	public function setSearch(): void {
		$version = $this->folder();
		$text    = strtolower($_GET['q']);
		$titles  = $this->titles($version);
		$options = match ($_GET['scope']) {
			'all' => array_map(fn(int|string $set, string $title): string => "$set: $title", array_keys($titles), $titles),
			'dat' => $this->pluginSets($version),
		};
		$found = array_filter($options, fn(string $option): bool => str_contains(strtolower($option), $text));
		$first = array_filter($found, fn(string $option): bool => str_starts_with(strtolower($option), $text));
		header('Content-Type: application/json');
		echo json_encode(array_slice([...$first, ...array_diff_key($found, $first)], 0, 50));
	}

	private function pluginSets(string $version): array {
		$dat  = $this->mame()->plugin() . '/credits.dat';
		if (!is_file($dat))
			return [];
		$titles = $this->titles($version);
		return array_map(fn(string $set): string => "$set: $titles[$set]", CreditsDat::sets($dat));
	}

	private function launch(PluginTest $test, string $set, string $back): void {
		$mame = $this->mame();
		$test->launch(
			$set,
			$this->folder(),
			(CreditsDat::entry($mame->plugin() . '/credits.dat', $set) ?? throw new \InvalidArgumentException("$set is not in the plugin's credits.dat"))['profile'],
			$mame->path,
			PluginTest::port($mame->homepath()),
			$mame->nvram(),
			$mame->cfg(),
			$back
		);
	}

	/**
	 * The Discovery seeds, each serving its family's sets on the same hardware too.
	 */
	private function discovery(): Seeds {
		return $this->discovery ??= new Seeds("{$this->settings->work}/seeds/nvram", "{$this->settings->work}/seeds/cfg", $this->index());
	}

	/**
	 * The set whose Discovery seed the set starts from, its own or its group's; null for none.
	 */
	private function seedOf(string $set): ?string {
		return $this->discovery()->source($this->index()[$set] ?? throw new \InvalidArgumentException("No set $set in MAME {$this->folder()}"));
	}

	/**
	 * The MAME version's machines by name.
	 *
	 * @return array<string, Machine>
	 */
	private function index(): array {
		return Index::load($this->mame()->mame, "{$this->settings->work}/cache/{$this->folder()}");
	}

	/**
	 * Records the seed as good; the sets it serves, itself and its group's without a seed, get their Deployment files
	 * started from it when MAME has none of theirs.
	 */
	private function good(Seeder $seeder, string $set, string $version): void {
		$seeder->good($set, $version);
		$machines = $this->profiles();
		foreach (array_keys($this->discovery()->covered(), $set, true) as $served) {
			if (!$machines->deployed((string) $served))
				$machines->fromDiscovery((string) $served, $this->discovery(), false);
		}
	}

	/**
	 * Machine profiles: the sets whose DIPs set the cabinet's shape, filtered, and one set's DIPs to edit, by hand or
	 * in MAME. A POST changes machines.txt or opens MAME, and comes back.
	 */
	public function machines(): void {
		if ($this->folder() === null) {
			View::render('machines', 'Machines', ['machines' => null]);
			return;
		}
		$machines = $this->profiles();
		$filter   = $_REQUEST['filter'] ?? '';
		$search   = $_REQUEST['search'] ?? '';
		$page     = (int) ($_GET['page'] ?? 1);
		$back     = '/machines?' . http_build_query(['filter' => $filter, 'search' => $search, 'page' => $page]);
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$set = $_POST['set'] ?? '';
			match ($_POST['action']) {
				'save'     => $machines->save($set, $machines->settings($set, [...$machines->current($set), ...$_POST['shape'] ?? []]), $_POST['values'] ?? [], isset($_POST['only'])),
				'reset'    => $machines->reset($set),
				'start'    => $machines->fromDiscovery($set, $this->discovery(), isset($_POST['replace'])),
				'starts'   => $machines->fromDiscoveryAll($this->discovery()),
				'open'     => $machines->open($set, $this->settings->mame),
				'test'     => $machines->test($set, $this->settings->mame),
				'use'      => $machines->save($set, $machines->cfgValues($set), $machines->chosen($set), false),
				'all'      => array_map(fn(string $set) => $machines->save($set, $machines->cfgValues($set), $machines->chosen($set), false), $machines->mismatches()),
				'write'    => array_map($machines->apply(...), $machines->mismatches()),
				'clean'    => $machines->clean(),
				'restore'  => $machines->restore($set),
				// From _old, every set there or a list's.
				'restores' => array_map($machines->restore(...), $_POST['list'] === '' ? $machines->old() : array_intersect($machines->old(), $this->lists->get($_POST['list']))),
			};
			View::redirect($back . ($set === '' ? '' : '&set=' . urlencode($set)));
			return;
		}
		$titles = $this->titles($this->folder());
		$sets   = array_filter(array_map('strval', array_keys($machines->sets)), fn(string $set): bool => match ($filter) {
			'factory'  => $machines->current($set) != $machines->factory($set),
			'cfg'      => $machines->differs($set),
			'unmapped' => $machines->unmapped($set) !== [],
			default    => true,
		} && ($search === '' || stripos($set, $search) !== false || stripos($titles[$set] ?? '', $search) !== false));
		// One row per family: the sets listed, its parent first.
		$families = [];
		foreach ($sets as $set)
			$families[$machines->family($set)][] = $set;
		foreach ($families as $family => &$members)
			usort($members, fn(string $a, string $b): int => ($b === (string) $family) <=> ($a === (string) $family));
		unset($members);
		View::render('machines', 'Machines', [
			'machines'   => $machines,
			'lists'      => array_keys($this->lists->picker()),
			'undeployed' => count(Machines::undeployed($this->discovery(), $this->mame()->nvram(), $this->mame()->cfg())),
			'filter'     => $filter,
			'search'     => $search,
			'back'       => $back,
			'total'      => count($sets),
			'groups'     => count($families),
			'families'   => View::page(View::sort($families)),
			'set'        => $_GET['set'] ?? null,
			'opened'     => $machines->opened(),
			'titles'     => $titles,
		]);
	}

	private function profiles(): Machines {
		$mame     = $this->mame();
		$cache    = "{$this->settings->work}/cache/{$this->folder()}";
		$tools    = dirname(__DIR__, 2);
		// Index::load refreshes the shape cache too.
		$machines = Index::load($mame->mame, $cache);
		return new Machines(
			"{$this->settings->work}/config/machines.txt",
			$mame->cfg(),
			$mame->nvram(),
			$mame->mame->version,
			new ShapeMap("$tools/gamedata/config/shapes.txt"),
			ShapeDip::read("$cache/shapes.tsv"),
			ShapeDip::read("$cache/prices.tsv"),
			Requires::load("{$this->settings->work}/results/{$this->folder()}/results.tsv", Index::dump($mame->mame, $cache), $cache),
			$machines,
			new Rules(["$tools/gamedata/config/overrides.txt"], true, $mame->mame->version),
			is_file($mame->mame->nplayers) ? new Nplayers($mame->mame->nplayers) : null,
			"{$this->settings->work}/machines",
			$this->settings->players,
			$this->settings->slots,
			$this->settings->coinage
		);
	}

	/**
	 * The MAME directory, null until Settings names one.
	 */
	private function mame(): ?MameDirectory {
		return $this->settings->mame === '' ? null : $this->mame ??= new MameDirectory($this->settings->mame);
	}

	/**
	 * The MAME directory's version folder, e.g. "mame_0289"; null until Settings names one.
	 */
	private function folder(): ?string {
		return $this->mame()?->mame->folder;
	}

	/**
	 * The version's results, null before its first.
	 */
	/**
	 * The outcome lists of the MAME version: its sets by profiler result, game state, plugin test and seed review.
	 *
	 * @return array<string, string[]>
	 */
	private function outcomes(): array {
		$folder = $this->folder();
		if ($folder === null)
			return [];
		$lists = [];
		foreach ($this->table($folder)?->rows ?? [] as $set => $row)
			$lists['Result ' . rtrim("$row[status]:$row[reason]", ':')][] = (string) $set;
		foreach ($this->playing($folder) as $set => $row)
			$lists['Game state ' . rtrim("$row[status]:$row[reason]", ':')][] = (string) $set;
		foreach ((new PluginTest($this->settings->work))->results($folder) as $set => $test)
			$lists["Plugin test $test[result]"][] = (string) $set;
		foreach ((new Seeder($this->settings->work))->reviewed() as $set => $outcome)
			$lists["Seed review $outcome"][] = (string) $set;
		ksort($lists);
		return $lists;
	}

	/**
	 * Verified successes with no playing row: the game state search runs them without --force.
	 *
	 * @return string[]
	 */
	private function ungamed(string $folder): array {
		$verified = array_filter($this->table($folder)?->rows ?? [], fn(array $row): bool => $row['status'] === Status::Success->value && $row['verified'] === 'yes');
		return array_map('strval', array_keys(array_diff_key($verified, $this->playing($folder))));
	}

	/**
	 * The version's playing.tsv rows by set; none before its first playing pass.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function playing(string $folder): array {
		$path = "{$this->settings->work}/results/$folder/playing.tsv";
		return is_file($path) ? Results::read($path, Results::PLAYING) : [];
	}

	/**
	 * @param array<string, array<string, string>> $playing
	 * @return array<string, int> playing rows by "status:reason" as the game column shows it, most first.
	 */
	private function gameCounts(array $playing): array {
		$counts = array_count_values(array_map(fn(array $row): string => rtrim("$row[status]:$row[reason]", ':'), $playing));
		arsort($counts);
		return $counts;
	}

	private function table(?string $folder): ?ResultsTable {
		return in_array($folder, ResultsTable::folders($this->settings->work), true) ? ResultsTable::open($this->settings->work, $folder) : null;
	}

	/**
	 * Title by set of the MAME version; none without one.
	 *
	 * @return array<string, string>
	 */
	private function titles(?string $version): array {
		return $version === null ? [] : array_map(fn(array $machine): string => $machine['title'], Index::titles($this->mame()->mame, "{$this->settings->work}/cache/$version"));
	}

	/**
	 * The version's sets with a result; none before its first results.
	 *
	 * @param string $result "status:reason"
	 * @return string[]
	 */
	private function resultSets(?string $version, string $result): array {
		if (!in_array($version, ResultsTable::folders($this->settings->work), true))
			return [];
		$rows = ResultsTable::open($this->settings->work, $version)->rows;
		return array_map('strval', array_keys(array_filter($rows, fn(array $row): bool => "$row[status]:$row[reason]" === $result)));
	}

	/**
	 * What a set needs before discovery, as seeding guide notes: the most players when the profiler proved fewer, and
	 * 1 coin 1 credit when the profiler cannot set it.
	 *
	 * @return list<array{string, string}> kind and text.
	 */
	private function preparation(string $version, string $set): array {
		$row      = $this->table($version)?->rows[$set] ?? null;
		Index::refresh($this->mame()->mame, "{$this->settings->work}/cache/$version");
		$coinage  = Coinage::read("{$this->settings->work}/cache/$version/coinage.tsv")[$set] ?? Coinage::NONE;
		$notes    = [];
		if ($row !== null && "$row[status]:$row[reason]" === 'success:fewer_players')
			$notes[] = ['must', 'Set the most players the game offers in its own menu: the profiler proved fewer than MAME lists'];
		if ($coinage !== Coinage::AUTOMATIC)
			$notes[] = ['hint', 'Set 1 coin / 1 credit in the game\'s own menu, if it has one: the profiler cannot set it by DIP switch'];
		return $notes;
	}

	/**
	 * @param string $from the page the run goes back to.
	 */
	private function profile(ProfilerCommand $command, string $from): void {
		$this->runs->start($command->title(), $command->script($this->settings->work), $from, $command->files());
	}

	/**
	 * Profiles sets again, e.g. after seeding them.
	 *
	 * @param string $sets comma-separated.
	 */
	private function profileNow(string $sets, string $version, string $from): void {
		$this->profile(
			new ProfilerCommand(['sets' => $sets, 'force' => '1', 'extra' => '', 'jobs' => $this->settings->jobs] + array_fill_keys(ProfilerCommand::VALUES, ''), $version, $this->settings->mame),
			$from
		);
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
}
