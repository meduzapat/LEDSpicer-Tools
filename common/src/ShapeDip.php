<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * A DIP switch or configuration setting of -listxml that can change a cabinet's shape: its layout, players or coin
 * slots. MAME's cfg names it by ":<tag>" and mask.
 */
final class ShapeDip {

	/// Names per kind, as in mame-credits/lua/patterns.lua.
	public const KINDS = [
		'cabinet'    => '/^cabinet( type)?$/i',
		'coin_slots' => '/^coin (slots?|chutes?|mechanism)$/i',
		'players'    => '/^((number of|maximum) )?players$|^play mode$/i',
	];

	/// Cache columns: one row per setting.
	public const COLUMNS = ['set', 'cloneof', 'sourcefile', 'kind', 'dip', 'type', 'tag', 'mask', 'value', 'setting', 'default'];

	/// MAME's cfg port type by -listxml element.
	private const TYPES = ['dipswitch' => 'DIPSWITCH', 'configuration' => 'CONFIG'];

	public function __construct(
		public readonly string $kind,
		public readonly string $name,
		/** MAME's cfg port type: DIPSWITCH or CONFIG. */
		public readonly string $type,
		public readonly string $tag,
		public readonly int $mask,
		public readonly int $default,
		/** @var array<int, string> setting name by value, in -listxml order */
		public readonly array $settings,
	) {}

	/**
	 * This DIP's port in MAME's cfg: ":<tag>/<mask>".
	 */
	public function key(): string {
		return ":$this->tag/$this->mask";
	}

	/**
	 * The shape DIPs of a `<machine>` element of -listxml.
	 *
	 * @return list<self>
	 */
	public static function fromXml(\DOMElement $machine): array {
		$dips = [];
		foreach (['dipswitch' => 'dipvalue', 'configuration' => 'confsetting'] as $element => $child) {
			foreach ($machine->getElementsByTagName($element) as $node) {
				$kind = self::kind($node->getAttribute('name'));
				if ($kind === null)
					continue;
				$settings = [];
				$default  = null;
				foreach ($node->getElementsByTagName($child) as $setting) {
					$value = (int) $setting->getAttribute('value');
					$settings[$value] ??= $setting->getAttribute('name');
					if ($setting->getAttribute('default') === 'yes')
						$default = $value;
				}
				$dips[] = new self(
					$kind, $node->getAttribute('name'), self::TYPES[$element], $node->getAttribute('tag'), (int) $node->getAttribute('mask'),
					$default ?? throw new \UnexpectedValueException($machine->getAttribute('name') . ': ' . $node->getAttribute('name') . ' has no default'),
					$settings
				);
			}
		}
		return $dips;
	}

	/**
	 * Shape DIPs by set, with each set's parent and driver source file, from the cache; built from -listxml when
	 * missing, older than the binary or of other columns.
	 *
	 * @return array<string, array{cloneof: string, sourcefile: string, dips: list<self>}>
	 */
	public static function cached(Mame $mame, string $path): array {
		if (!is_file($path) || filemtime($path) < filemtime($mame->binary) || rtrim((new \SplFileObject($path))->fgets()) !== implode("\t", self::COLUMNS))
			self::build($mame, $path);
		$groups = [];
		foreach (Tsv::read($path, self::COLUMNS) as $row)
			$groups[$row[0]]["$row[3]\t$row[6]\t$row[7]"][] = $row;
		$sets = [];
		foreach ($groups as $set => $dips) {
			$first      = current($dips)[0];
			$sets[$set] = ['cloneof' => $first[1], 'sourcefile' => $first[2], 'dips' => []];
			foreach ($dips as $rows) {
				[, , , $kind, $name, $type, $tag, $mask] = $rows[0];
				$default = current(array_filter($rows, fn(array $row): bool => $row[10] === '1'))[8];
				$sets[$set]['dips'][] = new self($kind, $name, $type, $tag, (int) $mask, (int) $default, array_column($rows, 9, 8));
			}
		}
		return $sets;
	}

	private static function build(Mame $mame, string $path): void {
		if (!is_dir(dirname($path)))
			mkdir(dirname($path), 0777, true);
		$xml = "$path.xml";
		$mame->writeListXml($xml);
		$reader = \XMLReader::open($xml);
		$rows   = [];
		while ($reader->read() && $reader->name !== 'machine');
		while ($reader->name === 'machine') {
			$node = $reader->expand();
			foreach (self::fromXml($node) as $dip) {
				foreach ($dip->settings as $value => $setting) {
					$rows[] = [
						$node->getAttribute('name'), $node->getAttribute('cloneof'), $node->getAttribute('sourcefile'),
						$dip->kind, $dip->name, $dip->type, $dip->tag, (string) $dip->mask, (string) $value, $setting,
						(string) (int) ($value === $dip->default),
					];
				}
			}
			$reader->next('machine');
		}
		$reader->close();
		unlink($xml);
		Tsv::write($path, self::COLUMNS, $rows);
	}

	private static function kind(string $name): ?string {
		foreach (self::KINDS as $kind => $pattern) {
			if (preg_match($pattern, trim($name)))
				return $kind;
		}
		return null;
	}
}
