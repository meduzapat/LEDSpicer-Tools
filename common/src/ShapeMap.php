<?php

declare(strict_types=1);

namespace LEDSpicerTools\Common;

/**
 * What a shape DIP setting means for gameData: layout (upright|cocktail), panels (1|2), ps or cs. A players or coin slots
 * setting that is a plain count ("2", "3 Players", "4P", "2 Chutes") gives ps or cs; any other setting is looked
 * up by its DIP's kind and its name, any case, in the map file, "<kind><TAB><setting><TAB><name>=<value> ...", "#"
 * starting a comment. A setting in neither
 * changes nothing; a map line without values marks a setting that changes nothing.
 */
final class ShapeMap {

	/// Values a setting can give, with their allowed values; null allows a count.
	public const VALUES = ['layout' => ['upright', 'cocktail'], 'panels' => ['1', '2'], 'ps' => null, 'cs' => null];

	private const COUNT = '/^([1-9])\s*(p|players?|coin slots?|chutes?)?$/i';

	/** @var array<string, array<string, string>> values by "<kind><TAB><setting name>". */
	private array $map = [];

	public function __construct(string $path) {
		foreach (file($path, FILE_IGNORE_NEW_LINES) as $number => $line) {
			if (trim($line) === '' || str_starts_with($line, '#'))
				continue;
			$where = "$path:" . ($number + 1);
			if (substr_count($line, "\t") !== 2 || !isset(ShapeDip::KINDS[strtok($line, "\t")]))
				throw new \UnexpectedValueException("$where: expected <kind><TAB><setting><TAB><name>=<value> ...");
			[$kind, $setting, $tokens] = explode("\t", $line);
			$setting = "$kind\t" . strtolower($setting);
			$this->map[$setting] = [];
			foreach (preg_split('/\s+/', trim($tokens), -1, PREG_SPLIT_NO_EMPTY) as $token) {
				[$name, $value] = explode('=', $token, 2) + [1 => ''];
				if (!array_key_exists($name, self::VALUES) || !(self::VALUES[$name] === null ? ctype_digit($value) : in_array($value, self::VALUES[$name], true)))
					throw new \UnexpectedValueException("$where: bad value $token");
				$this->map[$setting][$name] = $value;
			}
		}
	}

	/**
	 * The gameData values of a DIP's setting, empty when it changes nothing.
	 *
	 * @return array<string, string>
	 */
	public function values(ShapeDip $dip, int $value): array {
		$setting = $dip->settings[$value];
		if ($dip->kind !== 'cabinet' && preg_match(self::COUNT, $setting, $count))
			return [$dip->kind === 'players' ? 'ps' : 'cs' => $count[1]];
		return $this->map["$dip->kind\t" . strtolower($setting)] ?? [];
	}

	/**
	 * Whether a setting is a count or in the map.
	 */
	public function knows(ShapeDip $dip, int $value): bool {
		return $this->values($dip, $value) !== [] || isset($this->map["$dip->kind\t" . strtolower($dip->settings[$value])]);
	}

	/**
	 * The values of a set's DIPs at the given settings, later DIPs over earlier ones.
	 *
	 * @param list<ShapeDip> $dips
	 * @param array<string, int> $values setting by DIP key (ShapeDip::key()); DIPs not named are at their default.
	 * @return array<string, string>
	 */
	public function shape(array $dips, array $values = []): array {
		$shape = [];
		foreach ($dips as $dip)
			$shape = [...$shape, ...$this->values($dip, $values[$dip->key()] ?? $dip->default)];
		return $shape;
	}

	/**
	 * Every shape the DIPs reach, with the settings giving it: the defaults first; a shape reached again keeps the
	 * first settings found.
	 *
	 * @param list<ShapeDip> $dips
	 * @return list<array{shape: array<string, string>, settings: array<string, int>}>
	 */
	public function choices(array $dips): array {
		$combinations = [[]];
		foreach ($dips as $dip) {
			$values       = array_unique([$dip->default, ...array_keys($dip->settings)]);
			$combinations = array_merge(...array_map(
				fn(array $settings): array => array_map(fn(int $value): array => [...$settings, $dip->key() => $value], $values),
				$combinations
			));
		}
		$choices = [];
		foreach ($combinations as $settings) {
			$shape = $this->shape($dips, $settings);
			ksort($shape);
			$choices[json_encode($shape)] ??= ['shape' => $shape, 'settings' => $settings];
		}
		return array_values($choices);
	}
}
