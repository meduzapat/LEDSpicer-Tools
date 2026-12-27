<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Coinage;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeDip;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\GameData\Nplayers;
use LEDSpicerTools\MameCredits\Index;
use LEDSpicerTools\MameCredits\Machine;
use LEDSpicerTools\MameCredits\Seeds;

/**
 * Machine profiles, the Deployment side: each set's shape (ps, cs, pm; layout and panels name cabinet DIP settings) and
 * price as the cabinet is set up. Its factory shape comes from -listxml, the default DIP settings, the gameData
 * overrides and nplayers.ini; the cabinet's caps and coinage (Settings) come over it; the deviations are in
 * <work>/config/machines.txt, in the overrides line format: a bare set name covers its clones, "=<set>" that set
 * alone. MAME's own nvram and cfg are the Deployment files: started from the Discovery seed, they take the shape and
 * pricing DIPs set here.
 */
final class Machines {

	/// Play modes and their names.
	public const MODES = ['sim' => 'Simultaneous', 'alt' => 'Alternating', 'shared' => 'Shared'];

	/// Shape values the DIPs set, in the order the page offers them.
	public const FIELDS = ['layout' => 'Layout', 'panels' => 'Control panels', 'ps' => 'Players', 'cs' => 'Coin slots'];

	/// Values a gameData override gives the shape.
	private const SHAPE = ['ps' => true, 'cs' => true, 'pm' => true];

	/** @var array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> every set with shape DIPs, pricing DIPs, players or slots to choose */
	public readonly array $sets;

	/** @var array<string, list<ShapeDip>> pricing DIPs (Coinage::KINDS) by set. */
	private readonly array $prices;

	/** @var array<string, Machine> -listxml machines by name. */
	private readonly array $machines;

	private readonly Rules $rules;

	/** @var array<string, array<string, int>> cfg port values by set, read once. */
	private array $cfgValues = [];

	/**
	 * @param string $cfg MAME's cfg directory.
	 * @param string $nvram MAME's nvram directory.
	 * @param string $version MAME release, e.g. "0.264".
	 * @param array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> $sets shape DIPs by set.
	 * @param array<string, array{cloneof: string, sourcefile: string, dips: list<ShapeDip>}> $prices pricing DIPs by set.
	 * @param array<string, array{dips: list<ShapeDip>, settings: array<string, int>}> $requires DIP settings the set's
	 *        profiler result needs, as Requires gives them.
	 * @param array<string, Machine> $machines -listxml machines by name.
	 * @param Rules $overrides gameData's overrides.
	 * @param ?Nplayers $nplayers play modes, none without nplayers.ini.
	 * @param string $session where the MAME opened for a set keeps its pid and set name.
	 * @param int $players the cabinet's most players, 0 = no cap.
	 * @param int $slots the cabinet's most coin slots, 0 = no cap.
	 * @param string $coinage the cabinet's price: "<coins>/<credits>", "free", "" = factory.
	 */
	public function __construct(
		public readonly string $file,
		private readonly string $cfg,
		private readonly string $nvram,
		string $version,
		public readonly ShapeMap $map,
		array $sets,
		array $prices,
		private readonly array $requires,
		array $machines,
		private readonly Rules $overrides,
		private readonly ?Nplayers $nplayers,
		private readonly string $session,
		private readonly int $players = 0,
		private readonly int $slots = 0,
		public readonly string $coinage = '',
	) {
		$this->rules    = new Rules(is_file($file) ? [$file] : [], true, $version);
		$this->machines = $machines;
		$this->prices   = array_map(fn(array $set): array => $set['dips'], $prices);
		// Sets without shape DIPs still choose their price, their players or slots when they have more than one.
		foreach ($machines as $name => $machine) {
			if ((isset($prices[$name]) || isset($requires[$name]) || $machine->players > 1 || $machine->coins > 1) && $machine->isRunnable && !$machine->isBios && !$machine->isDevice)
				$sets[$name] ??= ['cloneof' => $machine->cloneof, 'sourcefile' => $machine->sourcefile, 'dips' => []];
		}
		ksort($sets, SORT_STRING);
		$this->sets = $sets;
	}

	/**
	 * The machine profiles of the settings' working directory and cabinet.
	 */
	public static function load(Settings $settings, MameDirectory $mame): self {
		$cache    = "$settings->work/cache/{$mame->mame->folder}";
		$tools    = dirname(__DIR__, 2);
		// Index::load refreshes the shape cache too.
		$machines = Index::load($mame->mame, $cache);
		return new self(
			"$settings->work/config/machines.txt",
			$mame->cfg(),
			$mame->nvram(),
			$mame->mame->version,
			new ShapeMap("$tools/gamedata/config/shapes.txt"),
			ShapeDip::read("$cache/shapes.tsv"),
			ShapeDip::read("$cache/prices.tsv"),
			Requires::load("$settings->work/results/{$mame->mame->folder}/results.tsv", Index::dump($mame->mame, $cache), $cache),
			$machines,
			new Rules(["$tools/gamedata/config/overrides.txt"], true, $mame->mame->version),
			is_file($mame->mame->nplayers) ? new Nplayers($mame->mame->nplayers) : null,
			"$settings->work/machines",
			$settings->players,
			$settings->slots,
			$settings->coinage
		);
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
	 * The set's family: its parent's name, its own for a parent.
	 */
	public function family(string $set): string {
		return $this->sets[$set]['cloneof'] ?: $set;
	}

	/**
	 * Whether machines.txt has a line of the set's own, rather than its family's.
	 */
	public function own(string $set): bool {
		return $this->rules->lookup($set, "=$set") !== [];
	}

	/**
	 * The shape gameData gets with nothing changed, built as gameData builds it: -listxml, the default DIP settings,
	 * the overrides, then the play mode of nplayers.ini.
	 *
	 * @return array<string, string>
	 */
	public function factory(string $set): array {
		$values = $this->shape($set, []);
		$mode   = $this->nplayers?->mode($set) ?? $this->nplayers?->mode($this->machines[$set]->cloneof);
		return $mode === null ? $values : $values + ['pm' => $mode];
	}

	/**
	 * The shape at the DIP settings, the rest at their default: -listxml, the DIPs, then the overrides.
	 *
	 * @param array<string, int> $settings setting value by DIP key.
	 * @return array<string, string>
	 */
	private function shape(string $set, array $settings): array {
		$machine = $this->machines[$set];
		return [
			'ps' => (string) $machine->players,
			'cs' => (string) $machine->coins,
			...$this->map->shape($this->sets[$set]['dips'], $settings),
			...array_intersect_key($this->overrides->lookup(...$this->keys($set)), self::SHAPE),
		];
	}

	/**
	 * Every shape the set's DIPs reach under the cabinet's caps, in FIELDS values (factory ones where the settings give
	 * none), with the settings giving it: the factory settings first. Shapes with more players than the cap go (all
	 * but the fewest when none is within); players and slots above a cap take the cap, the settings within it first.
	 * Uncapped, every shape.
	 *
	 * @return list<array{shape: array<string, string>, settings: array<string, int>}>
	 */
	public function choices(string $set, bool $capped = true): array {
		$factory = $this->factory($set);
		$limits  = $capped ? $this->limits() : ['ps' => PHP_INT_MAX, 'cs' => PHP_INT_MAX];
		$reached = array_map(
			fn(array $choice): array => ['shape' => self::ordered([...$factory, ...$this->shape($set, $choice['settings'])]), 'settings' => $choice['settings']],
			$this->map->choices($this->sets[$set]['dips'])
		);
		$fewest  = min(array_map(fn(array $choice): int => (int) $choice['shape']['ps'], $reached));
		$within  = array_filter($reached, fn(array $choice): bool => (int) $choice['shape']['ps'] <= max($limits['ps'], $fewest));
		// Stable: within the slots cap first, else in the order reached.
		usort($within, fn(array $a, array $b): int => ((int) $a['shape']['cs'] > $limits['cs']) <=> ((int) $b['shape']['cs'] > $limits['cs']));
		$choices = [];
		foreach ($within as ['shape' => $shape, 'settings' => $settings]) {
			foreach ($limits as $field => $limit)
				$shape[$field] = (string) min((int) $shape[$field], $limit);
			$choices[json_encode($shape)] ??= ['shape' => $shape, 'settings' => $settings];
		}
		return array_values($choices);
	}

	/**
	 * The FIELDS the set's DIPs change, with the values they reach; "" where a shape has none.
	 *
	 * @return array<string, list<string>>
	 */
	public function fields(string $set, bool $capped = true): array {
		$choices = array_column($this->choices($set, $capped), 'shape');
		$fields  = [];
		foreach (array_keys(self::FIELDS) as $field) {
			$values = array_values(array_unique(array_map(fn(array $shape): string => $shape[$field] ?? '', $choices)));
			if (count($values) > 1) {
				natsort($values);
				$fields[$field] = array_values($values);
			}
		}
		return $fields;
	}

	/**
	 * A shape's FIELDS values, in FIELDS order.
	 *
	 * @param array<string, string> $shape
	 * @return array<string, string>
	 */
	private static function ordered(array $shape): array {
		return array_intersect_key(array_replace(self::FIELDS, $shape), $shape, self::FIELDS);
	}

	/**
	 * The values chosen without a shape DIP in the set's profile: its play mode, its price, and its players when no DIP
	 * sets them.
	 *
	 * @return array<string, string>
	 */
	public function chosen(string $set): array {
		return array_intersect_key($this->current($set), $this->playersDip($set) ? ['pm' => true, 'price' => true] : ['pm' => true, 'price' => true, 'ps' => true]);
	}

	/**
	 * Whether a DIP sets the set's players: else they are set in the game's own menu, if at all.
	 */
	public function playersDip(string $set): bool {
		foreach ($this->sets[$set]['dips'] as $dip) {
			foreach (array_keys($dip->settings) as $value) {
				if (isset($this->map->values($dip, $value)['ps']))
					return true;
			}
		}
		return false;
	}

	/**
	 * Most players the set may have: its own, up to the cabinet's cap.
	 */
	public function players(string $set): int {
		return min($this->machines[$set]->players, $this->limits()['ps']);
	}

	/**
	 * The shape a set takes without its own line: the factory one, or under the cabinet's caps the choice with the
	 * most players then slots.
	 *
	 * @return array<string, string>
	 */
	public function preferred(string $set): array {
		$factory = $this->factory($set);
		if (!$this->players && !$this->slots)
			return $factory;
		$rank = fn(array $shape): array => [(int) $shape['ps'], (int) $shape['cs']];
		return [...$factory, ...array_reduce(array_column($this->choices($set), 'shape'), fn(?array $best, array $shape): array => $best === null || $rank($shape) > $rank($best) ? $shape : $best)];
	}

	/**
	 * The cabinet's caps by field.
	 *
	 * @return array{ps: int, cs: int}
	 */
	private function limits(): array {
		return ['ps' => $this->players ?: PHP_INT_MAX, 'cs' => $this->slots ?: PHP_INT_MAX];
	}

	/**
	 * The set's price: its line's, else the cabinet's; "<coins>/<credits>", "free" or "" for factory.
	 */
	public function price(string $set): string {
		return $this->rules->lookup(...$this->keys($set))['price'] ?? $this->coinage;
	}

	/**
	 * The price the set gets and its pricing DIP settings: free play where it offers it, coins/credits where a switch
	 * has that price, else factory ("").
	 *
	 * @return array{string, array<string, int>}
	 */
	public function pricing(string $set, ?string $price = null): array {
		$price  ??= $this->price($set);
		$dips     = $this->prices[$set] ?? [];
		$defaults = array_combine(array_map(fn(ShapeDip $dip): string => $dip->key(), $dips), array_map(fn(ShapeDip $dip): int => $dip->default, $dips));
		if ($price === Coinage::FREE && $free = Coinage::free($dips))
			return [$price, [...$defaults, ...$free]];
		if (preg_match('#^(\d+)/(\d+)$#', $price, $pair) && ($priced = Coinage::settings($dips, (int) $pair[1], (int) $pair[2]))['slots'])
			return [$price, $priced['settings']];
		return ['', $defaults];
	}

	/**
	 * Whether the set has pricing DIPs: else its price is set in the game's own menu, if at all.
	 */
	public function priced(string $set): bool {
		return isset($this->prices[$set]);
	}

	/**
	 * Prices the set's switches offer, as "<coins>/<credits>".
	 *
	 * @return list<string>
	 */
	public function offered(string $set): array {
		return array_map(fn(array $pair): string => implode('/', $pair), Coinage::offered($this->prices[$set] ?? []));
	}

	/**
	 * Whether the set offers free play.
	 */
	public function free(string $set): bool {
		return (bool) Coinage::free($this->prices[$set] ?? []);
	}

	/**
	 * The shape gameData gets: the preferred one with the deviations over it, and a price when a line sets one.
	 *
	 * @return array<string, string>
	 */
	public function current(string $set): array {
		$values = [...$this->preferred($set), ...$this->rules->lookup(...$this->keys($set))];
		// One player neither takes turns nor plays with others, as in gameData.
		if ($values['ps'] === '1')
			unset($values['pm']);
		return $values;
	}

	/**
	 * The shape MAME runs: the profile with the DIPs of MAME's cfg; DIPs the cfg leaves out are at their default. Its slots
	 * stop at the cabinet's.
	 *
	 * @return array<string, string>
	 */
	public function inCfg(string $set): array {
		$shape       = [...$this->current($set), ...$this->map->shape($this->sets[$set]['dips'], $this->cfgValues($set))];
		// Slots past the cabinet's are not there, as in choices().
		$shape['cs'] = (string) min((int) $shape['cs'], $this->limits()['cs']);
		return $shape;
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
	 * The DIP settings giving the shape, its current one by default: those of the choice that agrees on every field
	 * the DIPs change, under the cabinet's caps, else past them (a line may go past).
	 *
	 * @param ?array<string, string> $shape
	 * @return array<string, int> setting value by DIP key.
	 */
	public function settings(string $set, ?array $shape = null): array {
		$shape   ??= $this->current($set);
		$changed   = $this->fields($set, false);
		foreach ([true, false] as $capped) {
			foreach ($this->choices($set, $capped) as $choice) {
				if (array_intersect_key($choice['shape'], $changed) == array_intersect_key($shape, $changed))
					return $choice['settings'];
			}
		}
		throw new \LogicException("No DIP settings of $set give " . View::shape($shape));
	}

	/**
	 * Keeps the shape of the DIP settings and the chosen values for the set, under its bare name or, with $only, for it
	 * alone: the line holds what differs from the factory and the less specific lines; none when nothing does. Under
	 * the bare name the set's own "=<set>" line goes: it would win. MAME's cfg of the set takes the DIP settings.
	 *
	 * @param array<string, int> $settings setting value by DIP key.
	 * @param array<string, string> $values ps and pm when chosen without a DIP; price, "" for the cabinet's.
	 */
	public function save(string $set, array $settings, array $values, bool $only): void {
		$keys  = $this->keys($set);
		$key   = $only ? "=$set" : $set;
		$base  = [...$this->preferred($set), ...$this->rules->lookup(...array_slice($keys, 0, array_search($key, $keys, true)))];
		$price = array_key_exists('price', $values) ? ($values['price'] ?: $this->coinage) : $this->price($set);
		if (($values['price'] ?? null) === '')
			unset($values['price']);
		if (!$only)
			$this->write("=$set", []);
		$this->write($key, array_diff_assoc([...$this->map->shape($this->sets[$set]['dips'], $settings), ...$values], $base));
		$this->writeCfg($set, [...$settings, ...$this->pricing($set, $price)[1]]);
	}

	/**
	 * Every set's shape as gameData takes it, one "=<set> ps= cs= pm=" line each: the profile resolved, caps
	 * included, for the generator's --machines.
	 */
	public function resolved(): string {
		$lines = [];
		foreach (array_map('strval', array_keys($this->sets)) as $set) {
			$values  = array_intersect_key($this->current($set), self::SHAPE);
			$lines[] = "=$set " . implode(' ', array_map(fn(string $name, string $value): string => "$name=$value", array_keys($values), $values));
		}
		return implode("\n", $lines) . "\n";
	}

	/**
	 * Sets the profile's shape and pricing DIPs in the set's MAME cfg.
	 */
	public function apply(string $set): void {
		$this->writeCfg($set, [...$this->settings($set), ...$this->pricing($set)[1]]);
	}

	/**
	 * Starts the set's Deployment files from its Discovery seed, its own or its group's: MAME's own nvram and cfg take
	 * the seed's, then the profile's DIP settings. Files MAME has already are replaced only when asked.
	 */
	public function fromDiscovery(string $set, Seeds $seeds, bool $replace): void {
		$this->idle();
		if (!$replace && $this->deployed($set))
			throw new \LogicException("MAME has its own files for $set already: tick Replace to start over");
		exec('rm -rf ' . implode(' ', array_map('escapeshellarg', $this->files($set))));
		$seeds->place($this->machines[$set], $this->nvram, $this->cfg);
		unset($this->cfgValues[$set]);
		// A seeded set may have no shape or pricing to set.
		if (isset($this->sets[$set]))
			$this->apply($set);
	}

	/**
	 * Starts from Discovery every seeded set MAME has no own files for.
	 */
	public function fromDiscoveryAll(Seeds $seeds): void {
		foreach (self::undeployed($seeds, $this->nvram, $this->cfg) as $set)
			$this->fromDiscovery($set, $seeds, false);
	}

	/**
	 * Sets with a Discovery seed, their own or their group's, that MAME has no own nvram or cfg for.
	 *
	 * @return string[]
	 */
	public static function undeployed(Seeds $seeds, string $nvram, string $cfg): array {
		return array_values(array_filter(array_map('strval', array_keys($seeds->covered())), fn(string $set): bool => !file_exists("$nvram/$set") && !file_exists("$cfg/$set.cfg")));
	}

	/**
	 * Whether MAME has its own nvram or cfg for the set.
	 */
	public function deployed(string $set): bool {
		return (bool) array_filter($this->files($set), 'file_exists');
	}

	/**
	 * Moves MAME's own nvram and per-set cfg files to <nvram>_old and <cfg>_old, replacing the last ones there; MAME's
	 * default.cfg (its global settings) stays.
	 */
	public function clean(): void {
		$this->idle();
		exec('rm -rf ' . escapeshellarg("{$this->nvram}_old") . ' ' . escapeshellarg("{$this->cfg}_old"));
		if (is_dir($this->nvram))
			rename($this->nvram, "{$this->nvram}_old");
		mkdir($this->nvram, 0777, true);
		mkdir("{$this->cfg}_old", 0777, true);
		foreach (glob("$this->cfg/*.cfg") as $path) {
			if (basename($path) !== 'default.cfg')
				rename($path, "{$this->cfg}_old/" . basename($path));
		}
		$this->cfgValues = [];
	}

	/**
	 * When the last clean moved MAME's files to _old; null without one.
	 */
	public function cleaned(): ?int {
		return is_dir("{$this->cfg}_old") ? filemtime("{$this->cfg}_old") : null;
	}

	/**
	 * Sets with files in _old.
	 *
	 * @return string[]
	 */
	public function old(): array {
		return array_values(array_unique([
			...array_map('basename', glob("{$this->nvram}_old/*", GLOB_ONLYDIR)),
			...array_map(fn(string $path): string => basename($path, '.cfg'), array_diff(glob("{$this->cfg}_old/*.cfg"), ["{$this->cfg}_old/default.cfg"])),
		]));
	}

	/**
	 * Copies the set's files from _old over what MAME has: its nvram and cfg as they were before the clean.
	 */
	public function restore(string $set): void {
		$this->idle();
		exec('rm -rf ' . implode(' ', array_map('escapeshellarg', $this->files($set))));
		if (is_dir("{$this->nvram}_old/$set"))
			exec('cp -a ' . escapeshellarg("{$this->nvram}_old/$set") . ' ' . escapeshellarg("$this->nvram/"));
		if (is_file("{$this->cfg}_old/$set.cfg"))
			copy("{$this->cfg}_old/$set.cfg", "$this->cfg/$set.cfg");
		unset($this->cfgValues[$set]);
	}

	/**
	 * MAME's own nvram and cfg of the set.
	 *
	 * @return string[]
	 */
	private function files(string $set): array {
		return ["$this->nvram/$set", "$this->cfg/$set.cfg"];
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
		return array_values(array_filter(array_map('strval', array_keys($this->sets)), fn(string $set): bool => $this->differs($set)));
	}

	/**
	 * Whether MAME's cfg has other shape or pricing DIP settings than the profile, or not those its result requires.
	 */
	public function differs(string $set): bool {
		$pricing = $this->pricing($set)[1];
		$cfg     = $this->cfgValues($set);
		foreach ($this->requires[$set]['dips'] ?? [] as $dip) {
			// MAME's cfg leaves out a DIP at its default.
			if (($cfg[$dip->key()] ?? $dip->default) !== $this->requires[$set]['settings'][$dip->key()])
				return true;
		}
		return $this->inCfg($set) != $this->current($set) || array_intersect_key($cfg, $pricing) + $pricing != $pricing;
	}
	/**
	 * Sets the shape, pricing and required DIPs in the set's MAME cfg: a port per setting away from its default, as MAME
	 * writes them; the rest of the cfg stays. A set without DIPs keeps its cfg as it is.
	 *
	 * @param array<string, int> $settings setting value by DIP key.
	 */
	private function writeCfg(string $set, array $settings): void {
		$dips     = [...$this->sets[$set]['dips'], ...$this->prices[$set] ?? [], ...$this->requires[$set]['dips'] ?? []];
		// What the result requires wins over the profile: the plugin's data holds only with it.
		$settings = [...$settings, ...$this->requires[$set]['settings'] ?? []];
		if (!$dips)
			return;
		$path     = "$this->cfg/$set.cfg";
		$document = new \DOMDocument();
		$document->preserveWhiteSpace = false;
		$document->formatOutput       = true;
		if (is_file($path))
			$document->load($path);
		else
			$document->loadXML('<?xml version="1.0"?><mameconfig version="10"><system name="' . htmlspecialchars($set) . '"/></mameconfig>');
		$xpath  = new \DOMXPath($document);
		$system = $xpath->query('/mameconfig/system')->item(0);
		$input  = $xpath->query('input', $system)->item(0) ?? $system->appendChild($document->createElement('input'));
		foreach ($dips as $dip) {
			foreach ($xpath->query('port', $input) as $port) {
				if ($port->getAttribute('tag') . '/' . $port->getAttribute('mask') === $dip->key())
					$input->removeChild($port);
			}
			// Settings left out are at their default, as in MAME's cfg.
			$value = $settings[$dip->key()] ?? $dip->default;
			if ($value === $dip->default)
				continue;
			$port = $input->appendChild($document->createElement('port'));
			foreach (['tag' => ":$dip->tag", 'type' => $dip->type, 'mask' => $dip->mask, 'defvalue' => $dip->default, 'value' => $value] as $name => $value)
				$port->setAttribute($name, (string) $value);
		}
		if (!is_dir($this->cfg))
			mkdir($this->cfg, 0777, true);
		$document->save($path);
		unset($this->cfgValues[$set]);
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
	 * Launches the set in MAME with its Deployment files, MAME's own nvram and cfg, which keep what changes: DIPs set
	 * in MAME's menu, settings of the game's own menu. One at a time.
	 */
	public function open(string $set, string $mame): void {
		$this->begin($set);
		Detached::start($this->session, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window) > /dev/null 2>&1');
	}

	/**
	 * Plays the set from a throwaway copy of its Deployment files, deleted when MAME quits.
	 */
	public function test(string $set, string $mame): void {
		$this->begin($set);
		$copy = "$this->session/test";
		exec('rm -rf ' . escapeshellarg($copy));
		mkdir("$copy/nvram", 0777, true);
		mkdir("$copy/cfg");
		if (is_dir("$this->nvram/$set"))
			exec('cp -a ' . escapeshellarg("$this->nvram/$set") . ' ' . escapeshellarg("$copy/nvram/"));
		if (is_file("$this->cfg/$set.cfg"))
			copy("$this->cfg/$set.cfg", "$copy/cfg/$set.cfg");
		Detached::start($this->session, '(cd ' . escapeshellarg($mame) . ' && ./mame ' . escapeshellarg($set) . ' -window'
			. ' -nvram_directory ' . escapeshellarg("$copy/nvram") . ' -cfg_directory ' . escapeshellarg("$copy/cfg") . ') > /dev/null 2>&1; rm -rf ' . escapeshellarg($copy));
	}

	/**
	 * Records the set MAME opens; one at a time.
	 */
	private function begin(string $set): void {
		$this->idle();
		if (!is_dir($this->session))
			mkdir($this->session, 0777, true);
		file_put_contents("$this->session/set", $set);
	}

	private function idle(): void {
		if ($this->opened()['open'] ?? false)
			throw new \LogicException('MAME is open: quit it first');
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
