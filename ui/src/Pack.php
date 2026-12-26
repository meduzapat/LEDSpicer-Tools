<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * A cabinet setup as one .tar.xz: what one cabinet's person made, to apply to the next cabinets. Paths, login, deploy
 * resources, results and MAME's own files belong to one machine and stay out; Bring up to date rebuilds the rest.
 */
final class Pack {

	/// The work directory's files and directories in a pack.
	public const FILES = [
		'config/ignore.txt',
		'config/machines.txt',
		'config/overrides.txt',
		'config/seeding.txt',
		'config/shapes.txt',
		'config/tuning.txt',
		'lists',
		'seeds/cfg',
		'seeds/nvram',
		'seeds/review.tsv',
	];

	/// The cabinet settings, at the pack's top.
	public const CABINET = 'cabinet.ini';

	/// The setup as it was before the last import, in the work directory: importing it restores that setup.
	public const BACKUP = 'pack_old.tar.xz';

	public function __construct(private readonly Settings $settings) {}

	/**
	 * Writes the pack to this file, '-' for standard output.
	 */
	public function export(string $file): void {
		$work = $this->settings->work;
		$temp = sys_get_temp_dir() . '/ledspicer-pack-' . bin2hex(random_bytes(4));
		mkdir($temp);
		file_put_contents("$temp/" . self::CABINET, "players = {$this->settings->players}\nslots = {$this->settings->slots}\ncoinage = \"{$this->settings->coinage}\"\n");
		$files = array_filter(self::FILES, fn(string $file): bool => file_exists("$work/$file"));
		passthru('tar cJf ' . escapeshellarg($file) . ' -C ' . escapeshellarg($work) . ' ' . implode(' ', array_map('escapeshellarg', $files))
			. ' -C ' . escapeshellarg($temp) . ' ' . self::CABINET, $status);
		exec('rm -rf ' . escapeshellarg($temp));
		if ($status !== 0)
			throw new \RuntimeException("tar failed writing $file");
	}

	/**
	 * Replaces the setup with the pack's, after saving the current one as the backup. A pack holding anything else, or
	 * a seeding session in progress, refuses it before anything changes.
	 */
	public function import(string $file): void {
		$work = $this->settings->work;
		if ((new Seeder($work))->active() !== null)
			throw new \LogicException('Seeding ' . (new Seeder($work))->active() . ': give it an outcome first');
		exec('tar tJf ' . escapeshellarg($file), $entries, $status);
		if ($status !== 0 || !preg_grep('#^(\./)?' . preg_quote(self::CABINET) . '$#', $entries))
			throw new \InvalidArgumentException("Not a setup pack: $file");
		// Packs made by hand may name directories, with or without "./".
		foreach ($entries as $entry) {
			$path = preg_replace('#^\./#', '', rtrim($entry, '/'));
			if (str_contains($path, '..') || !in_array($path, ['', '.', self::CABINET], true) && !array_filter(self::FILES,
				fn(string $file): bool => $path === $file || str_starts_with($path, "$file/") || str_starts_with($file, "$path/")))
				throw new \InvalidArgumentException("Not a setup pack, it holds $entry: $file");
		}
		// The pack may be the backup itself: read it before the backup is replaced.
		$temp = tempnam(sys_get_temp_dir(), 'ledspicer-pack-');
		copy($file, $temp);
		$this->export("$work/" . self::BACKUP);
		exec('rm -rf ' . implode(' ', array_map(fn(string $path): string => escapeshellarg("$work/$path"), self::FILES)));
		passthru('tar xJf ' . escapeshellarg($temp) . ' -C ' . escapeshellarg($work), $status);
		unlink($temp);
		if ($status !== 0)
			throw new \RuntimeException("tar failed reading $file");
		$cabinet                 = parse_ini_file("$work/" . self::CABINET, false, INI_SCANNER_RAW);
		$this->settings->players = (int) $cabinet['players'];
		$this->settings->slots   = (int) $cabinet['slots'];
		$this->settings->coinage = $cabinet['coinage'];
		$this->settings->save();
		unlink("$work/" . self::CABINET);
	}
}
