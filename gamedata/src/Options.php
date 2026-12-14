<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * Command line: `generate.php (--mame BIN | --listxml FILE --catver FILE) [--out FILE]`.
 */
final class Options {

	public const USAGE = <<<'TXT'
Usage: generate.php (--mame BIN | --listxml FILE --catver FILE) [--out FILE]

  --mame BIN      MAME binary to read -listxml from; catver.ini comes from its categorypath
  --listxml FILE  saved -listxml output, for MAME builds that cannot list
  --catver FILE   progettosnaps catver.ini for the same MAME release as --listxml
  --out FILE      gameData v2 file to write (default: gameData.xml); the report goes next to it
                  as <name>-report.tsv
  --help          this text

TXT;

	public string
		$mame    = '',
		$listXml = '',
		$catver  = '',
		$out     = 'gameData.xml';

	public bool $help = false;

	/**
	 * @param string[] $args arguments without the program name.
	 */
	public function __construct(array $args) {
		while ($args) {
			$arg = array_shift($args);
			match ($arg) {
				'--mame'    => $this->mame = self::value($arg, $args),
				'--listxml' => $this->listXml = self::value($arg, $args),
				'--catver'  => $this->catver = self::value($arg, $args),
				'--out'     => $this->out = self::value($arg, $args),
				'--help'    => $this->help = true,
				default     => throw new \InvalidArgumentException("Unknown option: $arg"),
			};
		}
		if ($this->help)
			return;
		if (($this->mame === '') === ($this->listXml === ''))
			throw new \InvalidArgumentException('Give one of --mame or --listxml');
		if (($this->listXml === '') !== ($this->catver === ''))
			throw new \InvalidArgumentException('--catver goes with --listxml; --mame reads catver.ini from its categorypath');
	}

	/**
	 * The report path: the output file name without extension, plus "-report.tsv".
	 */
	public function report(): string {
		$info = pathinfo($this->out);
		return "{$info['dirname']}/{$info['filename']}-report.tsv";
	}

	private static function value(string $option, array &$args): string {
		if (!$args)
			throw new \InvalidArgumentException("$option needs a value");
		return array_shift($args);
	}
}
