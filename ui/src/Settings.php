<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * The working directory's settings.ini; defaults until saved.
 */
final class Settings {

	public string
		$host     = '127.0.0.1',
		$catver   = '',
		$gameData;

	public int
		$port     = 16164,
		$keepRuns = 10;

	/** @var array<string, string> MAME directory by version folder ("mame_0264"). */
	public array $versions = [];

	/** @var array<string, string> published credits.dat path by version folder, when not the default. */
	public array $dats = [];

	private readonly string $path;

	public function __construct(public readonly string $work) {
		$this->path     = "$work/settings.ini";
		$this->gameData = "$work/output/gameData.xml";
		if (!is_file($this->path))
			return;
		$ini            = parse_ini_file($this->path, true, INI_SCANNER_RAW);
		$this->host     = $ini['host'];
		$this->port     = (int) $ini['port'];
		$this->keepRuns = (int) $ini['keep_runs'];
		$this->catver   = $ini['catver'] ?? '';
		$this->gameData = $ini['gamedata'] ?? $this->gameData;
		$this->versions = $ini['versions'] ?? [];
		$this->dats     = $ini['dats'] ?? [];
	}

	/**
	 * Where Publish copies a version's credits.dat: as set, else <work>/output/credits-<version>.dat.
	 */
	public function dat(string $folder): string {
		return $this->dats[$folder] ?? "$this->work/output/credits-" . substr($folder, strlen('mame_')) . '.dat';
	}

	public function save(): void {
		$content = "host = \"$this->host\"\nport = $this->port\nkeep_runs = $this->keepRuns\n"
			. "catver = \"$this->catver\"\ngamedata = \"$this->gameData\"\n";
		foreach (['versions' => $this->versions, 'dats' => $this->dats] as $section => $paths) {
			$content .= "\n[$section]\n";
			foreach ($paths as $folder => $path)
				$content .= "$folder = \"$path\"\n";
		}
		file_put_contents("$this->path.tmp", $content);
		rename("$this->path.tmp", $this->path);
	}
}
