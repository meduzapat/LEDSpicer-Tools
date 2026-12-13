<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * One method per page; a POST does its action and redirects (post/redirect/get).
 */
final class Pages {

	/// Most rows a results page shows; filters narrow the rest.
	private const MAX_ROWS = 500;

	private readonly Runs $runs;

	public function __construct(private readonly Settings $settings) {
		$this->runs = new Runs($settings->work, $settings->keepRuns);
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
			'counts'   => $counts,
		]);
	}

	public function settings(): void {
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$this->settings->host     = $_POST['host'];
			$this->settings->port     = (int) $_POST['port'];
			$this->settings->keepRuns = (int) $_POST['keep_runs'];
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
			$command = new ProfilerCommand($_POST, array_intersect_key($this->settings->versions, array_flip($_POST['versions'] ?? [])));
			$this->runs->start($command->title(), $command->script($this->settings->work), $command->files());
			View::redirect('/run?name=current');
			return;
		}
		View::render('profiler', 'Profiler', ['versions' => $this->settings->versions, 'current' => $this->runs->current()]);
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

	public function results(): void {
		$folders = ResultsTable::folders($this->settings->work);
		$folder  = $_GET['version'] ?? $folders[0] ?? null;
		$table   = $folder ? ResultsTable::open($this->settings->work, $folder) : null;
		$status  = $_GET['status'] ?? '';
		$search  = $_GET['search'] ?? '';
		$rows    = $table ? array_filter(
			$table->rows,
			fn(array $row): bool => ($status === '' || "$row[status]:$row[reason]" === $status)
				&& ($search === '' || str_contains("$row[set] $row[family]", $search))
		) : [];
		View::render('results', 'Results', [
			'folders' => $folders,
			'folder'  => $folder,
			'table'   => $table,
			'status'  => $status,
			'search'  => $search,
			'total'   => count($rows),
			'rows'    => array_slice($rows, 0, self::MAX_ROWS),
		]);
	}

	public function set(): void {
		$table = ResultsTable::open($this->settings->work, $_GET['version']);
		$set   = $_GET['set'];
		$log   = "{$this->settings->work}/results/$_GET[version]/logs/$set.log";
		View::render('set', $set, [
			'folder' => $_GET['version'],
			'row'    => $table->rows[$set] ?? throw new \InvalidArgumentException("No result for $set"),
			'log'    => is_file($log) ? file_get_contents($log) : null,
		]);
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
