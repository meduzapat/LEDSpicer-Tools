<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * The working directory's settings.ini; defaults until saved.
 */
final class Settings {

	public string
		$host     = '127.0.0.1',
		$jobs     = '',
		$user     = '',
		// password_hash() of the password, never the password itself.
		$password = '',
		// The MAME directory every page uses; empty until set.
		$mame     = '',
		// Where Publish copies credits.dat; empty = <work>/output/credits-<version>.dat.
		$dat      = '',
		$gameData,
		// Where Deploy copies the Deploy list's files, one directory per part.
		$deploy,
		// The cabinet's coinage: "<coins>/<credits>", "free" where a set offers it, empty = factory.
		$coinage  = '';

	public int
		$port     = 16164,
		$keepRuns = 10,
		// Rows on one page of a long list.
		$rows     = 500,
		// The cabinet's most players and coin slots, 0 = no cap.
		$players  = 0,
		$slots    = 0,
		// When "Profile everything again" was pressed: older results count as missing; 0 = never.
		$again    = 0;

	/** @var string[] the results Home makes, names of Steps::RESULTS. */
	public array $results = ['dat', 'gamedata', 'test'];

	private readonly string $path;

	public function __construct(public readonly string $work) {
		$this->path     = "$work/settings.ini";
		$this->gameData = "$work/output/gameData.xml";
		$this->deploy   = "$work/deploy";
		if (!is_file($this->path))
			return;
		$ini            = parse_ini_file($this->path, true, INI_SCANNER_RAW);
		$this->host     = $ini['host'];
		$this->port     = (int) $ini['port'];
		$this->keepRuns = (int) $ini['keep_runs'];
		$this->rows     = (int) ($ini['rows'] ?? $this->rows);
		$this->jobs     = $ini['jobs'] ?? '';
		$this->user     = $ini['user'] ?? '';
		$this->password = $ini['password'] ?? '';
		$this->gameData = $ini['gamedata'] ?? $this->gameData;
		$this->mame     = $ini['mame'] ?? '';
		$this->dat      = $ini['dat'] ?? '';
		$this->deploy   = $ini['deploy'] ?? $this->deploy;
		$this->players  = (int) ($ini['players'] ?? 0);
		$this->slots    = (int) ($ini['slots'] ?? 0);
		$this->coinage  = $ini['coinage'] ?? '';
		$this->again    = (int) ($ini['again'] ?? 0);
		if (isset($ini['results']))
			$this->results = preg_split('/,/', $ini['results'], -1, PREG_SPLIT_NO_EMPTY);
	}

	/**
	 * Loopback hosts serve only this computer, whose own programs need no login.
	 */
	public static function loopback(string $host): bool {
		return $host === 'localhost' || $host === '::1' || str_starts_with($host, '127.');
	}

	/**
	 * Whether a request from this client address must log in: from another computer, with user and password set.
	 */
	public function login(string $client): bool {
		return !self::loopback($client) && $this->user !== '' && $this->password !== '';
	}

	/**
	 * Where Publish copies the version's credits.dat: as set, else <work>/output/credits-<version>.dat.
	 */
	public function dat(string $folder): string {
		return $this->dat ?: "$this->work/output/credits-" . substr($folder, strlen('mame_')) . '.dat';
	}

	public function save(): void {
		$content = '';
		foreach (['host' => $this->host, 'port' => $this->port, 'keep_runs' => $this->keepRuns, 'rows' => $this->rows, 'jobs' => $this->jobs, 'user' => $this->user,
			'password' => $this->password, 'mame' => $this->mame, 'dat' => $this->dat, 'gamedata' => $this->gameData, 'deploy' => $this->deploy, 'players' => $this->players, 'slots' => $this->slots, 'coinage' => $this->coinage,
			'results' => implode(',', $this->results), 'again' => $this->again] as $key => $value)
			$content .= is_int($value) ? "$key = $value\n" : "$key = \"$value\"\n";
		file_put_contents("$this->path.tmp", $content);
		rename("$this->path.tmp", $this->path);
	}
}
