<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;

/**
 * Machine profiles: each set's shape (layout, panels, ps, cs) as the cabinet is set up, its factory one from the default
 * DIP settings plus the deviations in <work>/config/machines.txt, in the overrides line format: a bare set name covers
 * its clones, "=<set>" that set alone. MAME's cfg holds what MAME runs; it is read, never written.
 */
final class Machines {

	/** @var array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> */
	public readonly array $sets;

	private readonly Rules $rules;

	/** @var array<string, array<string, int>> cfg port values by set, read once. */
	private array $cfgValues = [];

	/**
	 * @param string $cfg MAME's cfg directory.
	 * @param string $version MAME release, e.g. "0.264".
	 * @param array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> $sets shape DIPs by set.
	 * @param string $session where the MAME opened to set a set's DIPs keeps its pid and set name.
	 */
	public function __construct(
		public readonly string $file,
		private readonly string $cfg,
		string $version,
		public readonly ShapeMap $map,
		array $sets,
		private readonly string $session,
	) {
		$this->rules = new Rules(is_file($file) ? [$file] : [], true, $version);
		$this->sets  = $sets;
	}

	/**
	 * The set's keys in machines.txt, least specific first.
	 *
	 * @return string[]
	 */
	public function keys(string $set): array {
		return [$this->sets[$set]['sourcefile'], $this->sets[$set]['cloneof'], $set, "=$set"];
	}

	/**
	 * @return array<string, string>
	 */
	public function factory(string $set): array {
		return $this->map->shape($this->sets[$set]['dips']);
	}

	/**
	 * The shape gameData gets: factory with the deviations over it.
	 *
	 * @return array<string, string>
	 */
	public function current(string $set): array {
		return [...$this->factory($set), ...$this->rules->lookup(...$this->keys($set))];
	}

	/**
	 * The shape MAME runs, from its cfg; DIPs the cfg leaves out are at their default.
	 *
	 * @return array<string, string>
	 */
	public function inCfg(string $set): array {
		return $this->map->shape($this->sets[$set]['dips'], $this->cfgValues($set));
	}

	/**
	 * DIP port values in the set's MAME cfg by ":<tag>/<mask>": MAME writes only those changed from the default.
	 *
	 * @return array<string, int>
	 */
	public function cfgValues(string $set): array {
		if (isset($this->cfgValues[$set]))
			return $this->cfgValues[$set];
		$values = [];
		$path   = "$this->cfg/$set.cfg";
		if (is_file($path)) {
			$document = new \DOMDocument();
			$document->load($path);
			foreach ((new \DOMXPath($document))->query('/mameconfig/system/input/port') as $port)
				$values[$port->getAttribute('tag') . '/' . $port->getAttribute('mask')] = (int) $port->getAttribute('value');
		}
		return $this->cfgValues[$set] = $values;
	}

	/**
	 * Settings of the set's DIPs that neither give a value nor are marked as changing nothing, as "<DIP>: <setting>".
	 *
	 * @return string[]
	 */
	public function unmapped(string $set): array {
		$unmapped = [];
		foreach ($this->sets[$set]['dips'] as $dip)
			foreach ($dip->settings as $value => $setting)
				if (!$this->map->knows($dip, $value))
					$unmapped[] = "$dip->name: $setting";
		return $unmapped;
	}

	/**
	 * The set's DIP settings for its current shape, see ShapeMap::settings().
	 *
	 * @return array<string, int> setting value by DIP key.
	 */
	public function settings(string $set): array {
		return $this->map->settings($this->sets[$set]['dips'], $this->current($set));
	}

	/**
	 * Keeps the shape of the DIP settings for the set, under its bare name or, with $only, for it alone: the line
	 * holds what differs from the factory and the less specific lines; none when nothing does. Under the bare name the
	 * set's own "=<set>" line goes: it would win.
	 *
	 * @param array<string, int> $settings setting value by DIP key.
	 */
	public function save(string $set, array $settings, bool $only): void {
		$keys = $this->keys($set);
		$key  = $only ? "=$set" : $set;
		$base = [...$this->factory($set), ...$this->rules->lookup(...array_slice($keys, 0, array_search($key, $keys, true)))];
		if (!$only)
			$this->write("=$set", []);
		$this->write($key, array_diff_assoc($this->map->shape($this->sets[$set]['dips'], $settings), $base));
	}

	/**
	 * Removes the set's own lines: it takes the factory shape, or its parent's line.
	 */
	public function reset(string $set): void {
		$this->write($set, []);
		$this->write("=$set", []);
	}

	/**
	 * Sets whose shape MAME's cfg disagrees with.
	 *
	 * @return string[]
	 */
	public function mismatches(): array {
		return array_values(array_filter(array_keys($this->sets), fn(string|int $set): bool => $this->inCfg((string) $set) != $this->current((string) $set)));
	}

	/**
	 * Replaces the key's line, or removes it with no values; other lines and comments stay as they are.
	 *
	 * @param array<string, string> $values
	 */
	private function write(string $key, array $values): void {
		$lines = is_file($this->file) ? file($this->file, FILE_IGNORE_NEW_LINES) : [];
		$lines = array_filter($lines, fn(string $line): bool => preg_split('/\s+/', trim($line))[0] !== $key);
		if ($values)
			$lines[] = $key . ' ' . implode(' ', array_map(fn(string $name, string $value): string => "$name=$value", array_keys($values), $values));
		if (!is_dir(dirname($this->file)))
			mkdir(dirname($this->file), 0777, true);
		file_put_contents("$this->file.tmp", $lines ? implode("\n", $lines) . "\n" : '');
		rename("$this->file.tmp", $this->file);
	}

	/**
	 * Opens the set in MAME, from its own directory with its own cfg, to set the DIPs by hand; MAME writes them to its
	 * cfg on quit. One at a time.
	 */
	public function open(string $set, string $mame): void {
		if ($this->opened()['open'] ?? false)
			throw new \LogicException('MAME is open: quit it first');
		if (!is_dir($this->session))
			mkdir($this->session, 0777, true);
		file_put_contents("$this->session/set", $set);
		Detached::start($this->session, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window) > /dev/null 2>&1');
	}

	/**
	 * The set last opened in MAME and whether MAME is still open; null before the first.
	 *
	 * @return ?array{set: string, open: bool}
	 */
	public function opened(): ?array {
		return is_file("$this->session/set")
			? ['set' => file_get_contents("$this->session/set"), 'open' => Detached::alive($this->session)]
			: null;
	}
}
