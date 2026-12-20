<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * Seeding notes for people: config/seeding.txt, the repository's then the user's, one note per line,
 * "<key> <kind> <text>". The key is a driver source file (its sets), a set (it and its clones) or =<set> (that set
 * only), as in the other config files; every matching note shows, driver first.
 */
final class SeedingGuide {

	/// must: do it or the set fails; hint: helps; find: what was seen; note: anything else.
	public const KINDS = ['must', 'hint', 'find', 'note'];

	/** @var list<array{string, string, string}> key, kind, text. */
	private array $notes = [];

	/**
	 * @param string[] $files read in order; missing ones are skipped.
	 */
	public function __construct(array $files) {
		foreach ($files as $file) {
			if (!is_file($file))
				continue;
			foreach (file($file, FILE_IGNORE_NEW_LINES) as $number => $line) {
				if (trim($line) === '' || str_starts_with($line, '#'))
					continue;
				$note = preg_split('/\s+/', trim($line), 3);
				if (count($note) < 3 || !in_array($note[1], self::KINDS, true))
					throw new \UnexpectedValueException("$file:" . ($number + 1) . ': expected "<key> <' . implode('|', self::KINDS) . '> <text>"');
				$this->notes[] = $note;
			}
		}
	}

	/**
	 * A set's notes as kind and text: its driver's, its parent's, its own.
	 *
	 * @param string[] $keys the set's rule keys, least specific first: driver, parent, set, =set.
	 * @return list<array{string, string}>
	 */
	public function notes(array $keys): array {
		$found = [];
		foreach (array_filter($keys) as $key)
			foreach ($this->notes as [$noteKey, $kind, $text])
				if ($noteKey === $key)
					$found[] = [$kind, $text];
		return $found;
	}

	/**
	 * Appends a note to a guide file, creating it.
	 */
	public static function add(string $file, string $key, string $kind, string $text): void {
		$text = preg_replace('/\s+/', ' ', trim($text));
		if (!preg_match('/^=?[\w\/.]+$/', $key) || !in_array($kind, self::KINDS, true) || $text === '')
			throw new \InvalidArgumentException('A guide note needs a set or driver, a kind and a text');
		if (!is_dir(dirname($file)))
			mkdir(dirname($file));
		file_put_contents($file, "$key $kind $text\n", FILE_APPEND);
	}
}
