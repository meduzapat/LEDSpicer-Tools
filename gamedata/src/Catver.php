<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * progettosnaps catver.ini: the category of each set, and the MAME release it was made for.
 */
final class Catver {

	/// MAME release from the header comment, e.g. "0.264"; empty when the file has none.
	public readonly string $version;

	/** @var array<string, string> category keyed by set name. */
	private array $categories = [];

	public function __construct(string $path) {
		$version = '';
		$section = '';
		foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
			$line = rtrim($line, "\r");
			if (str_starts_with($line, ';;') && preg_match('/MAME (\d+\.\d+)/', $line, $match))
				$version = $match[1];
			elseif (str_starts_with($line, '['))
				$section = $line;
			elseif ($section === '[Category]' && str_contains($line, '=')) {
				[$name, $category] = explode('=', $line, 2);
				$this->categories[$name] = $category;
			}
		}
		$this->version = $version;
	}

	public function category(string $name): ?string {
		return $this->categories[$name] ?? null;
	}

	/**
	 * @return list<string> every category once, sorted.
	 */
	public function categories(): array {
		$categories = array_unique($this->categories);
		sort($categories);
		return $categories;
	}
}
