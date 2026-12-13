<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * The working directory's settings.ini; defaults until saved.
 */
final class Settings {

	public string $host = '127.0.0.1';

	public int
		$port     = 16164,
		$keepRuns = 10;

	/** @var array<string, string> MAME directory by version folder ("mame_0264"). */
	public array $versions = [];

	private readonly string $path;

	public function __construct(public readonly string $work) {
		$this->path = "$work/settings.ini";
		if (!is_file($this->path))
			return;
		$ini            = parse_ini_file($this->path, true, INI_SCANNER_RAW);
		$this->host     = $ini['host'];
		$this->port     = (int) $ini['port'];
		$this->keepRuns = (int) $ini['keep_runs'];
		$this->versions = $ini['versions'] ?? [];
	}

	public function save(): void {
		$content = "host = \"$this->host\"\nport = $this->port\nkeep_runs = $this->keepRuns\n\n[versions]\n";
		foreach ($this->versions as $folder => $directory)
			$content .= "$folder = \"$directory\"\n";
		file_put_contents("$this->path.tmp", $content);
		rename("$this->path.tmp", $this->path);
	}
}
