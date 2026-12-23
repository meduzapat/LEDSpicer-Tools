<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

/**
 * Command line: `discover.php [options] [-- mame arguments]`.
 */
final class Options {

	public const USAGE = <<<'TXT'
Usage: discover.php [options] [-- extra MAME arguments]

  --sets LIST     comma separated sets, or @FILE with one set per line (default: all)
  --present       only sets (or their parent) found in the rompath
  --force         run sets that already have a result
  --retry-errors  run sets whose result is an error
  --verify        re-run successes not verified yet, checking only their own result
  --playing       find the play/attract byte of verified successes into playing.tsv (with --force and
                  --retry-errors as above); plays two games each
  --plugin-test   test the coinop plugin on the sets in its credits.dat, like the Tools UI's Plugin test, into
                  plugin-tests.tsv; sets tested by hand or passed are kept unless --force
  --hints FILE    another MAME version's results.tsv, its locations tried after the set's own and its parent's
  --dat           write credits.dat from the verified successes, run nothing
  --gamedata FILE with --dat: the published gameData; players past a set's ps there are left out of its entry
  --jobs N        parallel MAME processes (default: CPU count)
  --timeout S     wall clock seconds per set (default: 600, --playing 3600)
  --seconds S     emulated seconds per set (default: 300, --playing 2100)
  --status S      lowest MAME driver status run: good, imperfect or preliminary (default: imperfect);
                  results of sets below it are removed, like those of ignored sets
  --data DIR      directory for results/ and cache/ (default: current directory)
  --help          this text

TXT;

	/** @var string[] */
	public array
		$sets  = [],
		$extra = [];

	public bool
		$present     = false,
		$force       = false,
		$retryErrors = false,
		$verify      = false,
		$playing     = false,
		$pluginTest  = false,
		$dat         = false,
		$help        = false;

	public int
		$jobs,
		$timeout,
		$seconds;

	public string
		$data   = '.',
		$status = 'imperfect';

	public ?string $hints = null;

	public ?string $gameData = null;

	/**
	 * @param string[] $args arguments without the program name.
	 */
	public function __construct(array $args) {
		$this->jobs = (int) shell_exec('nproc');
		while ($args) {
			$arg = array_shift($args);
			match ($arg) {
				'--'             => [$this->extra, $args] = [$args, []],
				'--sets'         => $this->sets = self::sets(self::value($arg, $args)),
				'--present'      => $this->present = true,
				'--force'        => $this->force = true,
				'--retry-errors' => $this->retryErrors = true,
				'--verify'       => $this->verify = true,
				'--playing'      => $this->playing = true,
				'--plugin-test'  => $this->pluginTest = true,
				'--dat'          => $this->dat = true,
				'--hints'        => $this->hints = self::value($arg, $args),
				'--gamedata'     => $this->gameData = self::value($arg, $args),
				'--jobs'         => $this->jobs = self::number($arg, $args),
				'--timeout'      => $this->timeout = self::number($arg, $args),
				'--seconds'      => $this->seconds = self::number($arg, $args),
				'--data'         => $this->data = self::value($arg, $args),
				'--status'       => $this->status = self::status(self::value($arg, $args)),
				'--help'         => $this->help = true,
				default          => throw new \InvalidArgumentException("Unknown option: $arg"),
			};
		}
		if ($this->verify && ($this->force || $this->retryErrors || $this->playing || $this->hints !== null))
			throw new \InvalidArgumentException('--verify runs on its own: not with --force, --retry-errors, --playing or --hints');
		if ($this->pluginTest && ($this->verify || $this->retryErrors || $this->playing || $this->dat || $this->hints !== null))
			throw new \InvalidArgumentException('--plugin-test runs on its own: not with --verify, --retry-errors, --playing, --dat or --hints');
		if ($this->gameData !== null && !$this->dat)
			throw new \InvalidArgumentException('--gamedata goes with --dat');
		if ($this->playing && $this->dat)
			throw new \InvalidArgumentException('--playing runs games, --dat runs nothing: not together');
		// Two full games take longer than a credit search.
		$this->timeout ??= $this->playing ? 3600 : 600;
		$this->seconds ??= $this->playing ? 2100 : 300;
	}

	private static function value(string $option, array &$args): string {
		if (!$args)
			throw new \InvalidArgumentException("$option needs a value");
		return array_shift($args);
	}

	private static function number(string $option, array &$args): int {
		$value = self::value($option, $args);
		if (!ctype_digit($value) || $value === '0')
			throw new \InvalidArgumentException("$option needs a positive number");
		return (int) $value;
	}

	private static function status(string $value): string {
		if (!in_array($value, Machine::STATUSES, true))
			throw new \InvalidArgumentException('--status needs one of: ' . implode(', ', Machine::STATUSES));
		return $value;
	}

	/**
	 * @return string[]
	 */
	private static function sets(string $value): array {
		$list = str_starts_with($value, '@')
			? file(substr($value, 1), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
			: explode(',', $value);
		return array_map('trim', $list);
	}
}
