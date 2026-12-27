<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\CreditsDat;
use LEDSpicerTools\Common\GameDataFile;
use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Tsv;

/**
 * Copies what the Deploy list's sets need into the deploy directory, one directory per part. A file is copied only
 * when its size or time differ; whatever a part's directory holds besides is removed, so it mirrors the list.
 */
final class Deployer {

	/// Parts by name: the Deploy page's checkboxes.
	public const PARTS = [
		'roms'      => 'ROMs',
		'chd'       => 'CHDs',
		'nvram'     => 'NVRAM',
		'cfg'       => 'CFG',
		'resources' => 'Resources',
		'data'      => 'gameData and credits.dat',
	];

	/// The sets of the last copy of every part, in the deploy directory.
	public const COPIED = 'sets.txt';

	private const MISSING = ['type', 'set', 'file'];

	/** @var array{copied: int, unchanged: int, removed: int} */
	private array $counts;

	/**
	 * @param string[] $sets
	 */
	public function __construct(private readonly string $target, private readonly array $sets) {}

	/**
	 * Machines the sets take files from: each set, its romof chain (parent, BIOS) and its devices, those with ROMs
	 * or disks only. -listxml of named machines brings their devices along, not their romof chain: one more call
	 * per step up the chain.
	 *
	 * @param string[] $sets
	 * @return string[]
	 */
	public static function machines(Mame $mame, array $sets): array {
		$machines = [];
		$listXml  = tempnam(sys_get_temp_dir(), 'deploy-');
		for ($names = $sets; $names; $names = array_diff(array_filter(array_column($machines, 'romof')), array_keys($machines))) {
			$mame->writeListXml($listXml, array_values($names));
			$machines += self::read($listXml);
		}
		unlink($listXml);
		$needed = [];
		$queue  = $sets;
		while ($queue) {
			$name = (string) array_pop($queue);
			if (isset($needed[$name]))
				continue;
			$machine       = $machines[$name] ?? throw new \UnexpectedValueException("MAME has no machine $name");
			$needed[$name] = $machine['files'];
			array_push($queue, ...array_filter([$machine['romof'], ...$machine['devices']]));
		}
		$names = array_map('strval', array_keys(array_filter($needed)));
		sort($names);
		return $names;
	}

	/**
	 * @return array<string, array{romof: string, devices: string[], files: bool}> by machine.
	 */
	private static function read(string $listXml): array {
		$machines = [];
		$reader   = new \XMLReader();
		$reader->open($listXml);
		while ($reader->read()) {
			if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->name !== 'machine')
				continue;
			$machine = new \SimpleXMLElement($reader->readOuterXml());
			$machines[(string) $machine['name']] = [
				'romof'   => (string) $machine['romof'],
				'devices' => array_map('strval', $machine->xpath('device_ref/@name')),
				'files'   => isset($machine->rom) || isset($machine->disk),
			];
			$reader->next();
		}
		$reader->close();
		return $machines;
	}

	/**
	 * ROMs into roms/ (<machine>.zip, .7z or the <machine>/ directory), CHDs into chd/<machine>/, from the first
	 * rompath directory holding them. Machines found nowhere are listed: -verifyroms tells whether they matter.
	 *
	 * @param string[] $machines
	 * @param string[] $rompath
	 */
	public function roms(array $machines, array $rompath, bool $chd): void {
		$part = $chd ? 'chd' : 'roms';
		$this->begin();
		$kept    = [];
		$missing = [];
		foreach ($machines as $machine) {
			$found = false;
			foreach ($rompath as $directory) {
				$entries = $chd
					? glob("$directory/$machine/*.chd")
					: [...glob("$directory/$machine.{zip,7z}", GLOB_BRACE), ...array_filter(glob("$directory/$machine/*"), fn(string $file): bool => !str_ends_with($file, '.chd'))];
				foreach ($entries as $entry) {
					$name   = substr($entry, strlen("$directory/"));
					$kept[] = $name;
					$this->copy($entry, "$this->target/$part/$name");
				}
				if ($entries) {
					$found = true;
					break;
				}
			}
			if (!$found && !$chd)
				$missing[] = $machine;
		}
		$this->prune($part, $kept);
		$this->report($part);
		if ($missing)
			echo 'No ROM file in the rompath for ' . count($missing) . ' machines, fine where a set holds them (non-merged): ' . implode(' ', $missing) . "\n";
	}

	/**
	 * The sets' NVRAM directories or CFG files, from MAME's own.
	 */
	public function own(string $part, string $source): void {
		$this->begin();
		$kept = [];
		foreach ($this->sets as $set) {
			$name = $part === 'nvram' ? $set : "$set.cfg";
			if (!file_exists("$source/$name"))
				continue;
			$kept[] = $name;
			$this->copy("$source/$name", "$this->target/$part/$name");
		}
		$this->prune($part, $kept);
		$this->report($part);
	}

	/**
	 * Every type's <set>.* files and <set>/ directory from its first source holding any; sets with none in any
	 * source go into missing-resources.tsv.
	 *
	 * @param array<string, string[]> $sources by type, in order.
	 */
	public function resources(array $sources): void {
		$missing = [];
		foreach ($sources as $type => $directories) {
			$this->begin();
			$kept = [];
			foreach ($this->sets as $set) {
				$entries = [];
				foreach ($directories as $directory) {
					$entries = array_filter([...glob("$directory/$set.*"), "$directory/$set"], 'file_exists');
					if ($entries)
						break;
				}
				if (!$entries)
					$missing[] = [$type, $set, "$set.*"];
				foreach ($entries as $entry) {
					$kept[] = basename($entry);
					$this->copy($entry, "$this->target/$type/" . basename($entry));
				}
			}
			$this->prune($type, $kept);
			$this->report($type);
		}
		Tsv::write("$this->target/missing-resources.tsv", self::MISSING, $missing);
		echo count($missing) . " resources missing: missing-resources.tsv\n";
	}

	/**
	 * gameData and credits.dat as published, or with only the list's sets; one that is not made is left out.
	 */
	public function data(string $gameData, string $dat, bool $only): void {
		foreach (array_filter(['gameData.xml' => $gameData, 'credits.dat' => $dat], 'is_file') as $name => $source) {
			$content = !$only ? file_get_contents($source) : ($name === 'credits.dat' ? CreditsDat::only($source, $this->sets) : GameDataFile::only($source, $this->sets));
			file_put_contents("$this->target/$name", $content);
			echo "$name from $source" . ($only ? ', the list\'s sets only' : '') . "\n";
		}
	}

	private function begin(): void {
		$this->counts = ['copied' => 0, 'unchanged' => 0, 'removed' => 0];
	}

	private function report(string $part): void {
		echo "$part: {$this->counts['copied']} copied, {$this->counts['unchanged']} unchanged, {$this->counts['removed']} removed\n";
	}

	/**
	 * A file, or a directory's files, when missing or differing in size or time; a directory's other files go.
	 */
	private function copy(string $source, string $target): void {
		if (is_dir($source)) {
			$kept = [];
			foreach (new \FilesystemIterator($source) as $entry) {
				$kept[] = $entry->getFilename();
				$this->copy($entry->getPathname(), "$target/" . $entry->getFilename());
			}
			$this->remove($target, $kept);
			return;
		}
		if (is_file($target) && filesize($target) === filesize($source) && filemtime($target) === filemtime($source)) {
			$this->counts['unchanged']++;
			return;
		}
		if (!is_dir(dirname($target)))
			mkdir(dirname($target), 0777, true);
		copy($source, $target);
		touch($target, filemtime($source));
		$this->counts['copied']++;
	}

	/**
	 * @param string[] $kept the part's entries, paths under it.
	 */
	private function prune(string $part, array $kept): void {
		$tops = array_unique(array_map(fn(string $name): string => explode('/', $name)[0], $kept));
		$this->remove("$this->target/$part", $tops);
	}

	/**
	 * Removes a directory's entries but these.
	 *
	 * @param string[] $kept
	 */
	private function remove(string $directory, array $kept): void {
		if (!is_dir($directory))
			return;
		foreach (array_diff(scandir($directory), ['.', '..'], $kept) as $entry) {
			exec('rm -rf ' . escapeshellarg("$directory/$entry"));
			$this->counts['removed']++;
		}
	}
}
