<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * Plain PHP templates in ui/views, wrapped in layout.php.
 */
final class View {

	public const WIKI = 'https://github.com/meduzapat/LEDSpicer-Tools/wiki/';

	/// Log lines the run page shows.
	public const TAIL = 20;

	/// Rows per page of a long table: the setting, set once per request.
	public static int $rows = 500;

	/// Navigation: label and icon (ui/public/icons/<icon>.png) by path.
	public const NAV = [
		'/'         => ['Home', 'dashboard'],
		'/profiler' => ['Profiler', 'profiler'],
		'/results'  => ['Results', 'results'],
		'/lists'    => ['Set lists', 'lists'],
		'/seeds'    => ['Prepare', 'seeds'],
		'/plugin'   => ['Plugin test', 'plugin'],
		'/machines' => ['Machines', 'machines'],
		'/publish'  => ['Publish', 'publish'],
		'/deploy'   => ['Deploy', 'deploy'],
		'/settings' => ['Settings', 'settings'],
	];

	/// Each view's wiki page, linked from its title, and its icon.
	private const PAGES = [
		'home'      => ['Web-interface', 'dashboard'],
		'settings'  => ['Web-interface', 'settings'],
		'profiler'  => ['Profiler', 'profiler'],
		'run'       => ['Runs', 'runs'],
		'results'   => ['Profiler-results', 'results'],
		'set'       => ['Profiler-results', 'results'],
		'lists'     => ['Set-lists', 'lists'],
		'list'      => ['Set-lists', 'lists'],
		'seeds'     => ['Seeding', 'seeds'],
		'plugin'    => ['Plugin-test', 'plugin'],
		'machines'  => ['Machines', 'machines'],
		'publish'   => ['Publish', 'publish'],
		'deploy'    => ['Deploy', 'publish'],
	];

	/**
	 * @param array<string, mixed> $vars
	 */
	public static function render(string $view, string $title, array $vars = []): void {
		extract($vars);
		ob_start();
		require dirname(__DIR__) . "/views/$view.php";
		$content = ob_get_clean();
		[$help, $icon] = self::PAGES[$view] ?? [null, null];
		require dirname(__DIR__) . '/views/layout.php';
	}

	/**
	 * The last TAIL lines of a log; a log ends with a newline, so its last piece is empty.
	 */
	public static function tail(string $log): string {
		return implode("\n", array_slice(explode("\n", $log), -self::TAIL - 1));
	}

	public static function e(string|int|null $text): string {
		return htmlspecialchars((string) $text);
	}

	/**
	 * How a run that is over ended, in words.
	 */
	public static function ended(Run $run): string {
		return match (true) {
			$run->exitCode() === 0                => 'finished',
			$run->state() === RunState::Stopped   => 'stopped by hand',
			$run->state() === RunState::Killed    => 'cut off, by a reboot or a crash',
			default                               => "failed, exit {$run->exitCode()}",
		};
	}

	/**
	 * Seconds as h:mm:ss.
	 */
	public static function duration(int $seconds): string {
		return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
	}

	/**
	 * A machine shape as "cocktail, 2 players, 1 slots"; a value the DIPs leave out comes from -listxml.
	 *
	 * @param array<string, string> $shape
	 */
	public static function shape(array $shape): string {
		return implode(', ', array_filter([
			$shape['layout'] ?? null,
			isset($shape['ps']) ? "$shape[ps] player" . ($shape['ps'] === '1' ? '' : 's') : null,
			isset($shape['cs']) ? "$shape[cs] slots" : null,
			isset($shape['panels']) ? "$shape[panels] panels" : null,
			isset($shape['pm']) ? Machines::MODES[$shape['pm']] : null,
		])) ?: '-';
	}

	/**
	 * A price as Machines keeps it: "<coins>/<credits>", "free" or "" for factory.
	 */
	public static function price(string $price): string {
		if ($price === '' || $price === 'free')
			return $price === '' ? 'factory coinage' : 'free play';
		[$coins, $credits] = explode('/', $price);
		return "$coins coin" . ($coins === '1' ? '' : 's') . " / $credits credit" . ($credits === '1' ? '' : 's');
	}

	/**
	 * This page's address with some query values changed; null removes one.
	 *
	 * @param array<string, string|int|null> $changes
	 */
	public static function here(array $changes = []): string {
		$query = array_filter([...$_GET, ...$changes], fn($value): bool => $value !== null);
		return parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) . ($query ? '?' . http_build_query($query) : '');
	}

	/**
	 * A set's page, with the way back to this one.
	 */
	public static function set(string $set): string {
		return '/set?' . http_build_query(['set' => $set, 'from' => self::here()]);
	}

	/**
	 * The page a flow came from (a set's page, a run), carried as "from" or given; null without one.
	 */
	public static function from(?string $from = null): ?string {
		$from ??= $_GET['from'] ?? null;
		if ($from !== null && !preg_match('#^/(?!/)#', $from))
			throw new \InvalidArgumentException("Not a page of this interface: $from");
		return $from;
	}

	/**
	 * "Back to <page>" for a page address: its navigation label, or the set a set's page shows.
	 */
	public static function back(string $from): string {
		parse_str((string) parse_url($from, PHP_URL_QUERY), $query);
		return 'Back to ' . (self::NAV[parse_url($from, PHP_URL_PATH)][0] ?? $query['set']);
	}

	/**
	 * Page links under a long table, the page number in ?<key>; nothing when it fits one page.
	 */
	public static function pager(int $total, string $key = 'page'): string {
		$pages = (int) ceil($total / self::$rows);
		if ($pages < 2)
			return '';
		$page = (int) ($_GET[$key] ?? 1);
		$link = fn(int $to, string $label): string => '<a href="' . self::e(self::here([$key => $to])) . "\">$label</a>";
		return '<p class="inline">Page ' . $page . ' of ' . $pages
			. ($page > 1 ? ' · ' . $link(1, 'First') . ' · ' . $link($page - 1, 'Previous') : '')
			. ($page < $pages ? ' · ' . $link($page + 1, 'Next') . ' · ' . $link($pages, 'Last') : '') . '</p>';
	}

	/**
	 * The rows of the page in ?<key>, keys kept (numeric set names).
	 *
	 * @template T
	 * @param array<array-key, T> $rows
	 * @return array<array-key, T>
	 */
	public static function page(array $rows, string $key = 'page'): array {
		return array_slice($rows, ((int) ($_GET[$key] ?? 1) - 1) * self::$rows, self::$rows, true);
	}

	/**
	 * The rows sorted as ?sort asks: "column", or "-column" for descending, natural order. A column a row lacks is
	 * its key: tables of rows by set.
	 *
	 * @template T of array
	 * @param array<array-key, T> $rows
	 * @return array<array-key, T>
	 */
	public static function sort(array $rows): array {
		$sort = $_GET['sort'] ?? '';
		if ($sort === '')
			return $rows;
		$column = ltrim($sort, '-');
		$value  = fn(int|string $key): string => (string) (array_key_exists($column, $rows[$key]) ? $rows[$key][$column] : $key);
		uksort($rows, fn(int|string $a, int|string $b): int => strnatcasecmp($value($a), $value($b)) * ($sort[0] === '-' ? -1 : 1));
		return $rows;
	}

	/**
	 * A sortable column's heading: ascending first, then descending; the arrow marks the sorted one. Back to page 1.
	 */
	public static function heading(string $column, string $label, string $attributes = ''): string {
		$sort = $_GET['sort'] ?? '';
		return "<th $attributes><a href=\"" . self::e(self::here(['sort' => $sort === $column ? "-$column" : $column, 'page' => null])) . '">' . self::e($label) . '</a>'
			. match ($sort) { $column => ' ▲', "-$column" => ' ▼', default => '' } . '</th>';
	}

	public static function redirect(string $location): void {
		header("Location: $location", true, 303);
	}
}
