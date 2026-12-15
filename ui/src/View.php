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

	/// Navigation: label and icon (ui/public/icons/<icon>.png) by path.
	public const NAV = [
		'/'         => ['Dashboard', 'dashboard'],
		'/profiler' => ['Profiler', 'profiler'],
		'/runs'     => ['Runs', 'runs'],
		'/results'  => ['Results', 'results'],
		'/compare'  => ['Compare', 'compare'],
		'/lists'    => ['Set lists', 'lists'],
		'/seeds'    => ['Seeds', 'seeds'],
		'/plugin'   => ['Plugin test', 'plugin'],
		'/gamedata' => ['gameData', 'gamedata'],
		'/publish'  => ['Publish', 'publish'],
		'/versions' => ['MAME versions', 'versions'],
		'/settings' => ['Settings', 'settings'],
	];

	/// Each view's wiki page, linked from its title, and its icon.
	private const PAGES = [
		'dashboard' => ['Web-interface', 'dashboard'],
		'settings'  => ['Web-interface', 'settings'],
		'versions'  => ['MAME-versions', 'versions'],
		'profiler'  => ['Profiler', 'profiler'],
		'runs'      => ['Runs', 'runs'],
		'run'       => ['Runs', 'runs'],
		'results'   => ['Profiler-results', 'results'],
		'set'       => ['Profiler-results', 'results'],
		'compare'   => ['Profiler-results', 'compare'],
		'lists'     => ['Set-lists', 'lists'],
		'list'      => ['Set-lists', 'lists'],
		'gamedata'  => ['gameData', 'gamedata'],
		'seeds'     => ['Seeding', 'seeds'],
		'plugin'    => ['Plugin-test', 'plugin'],
		'publish'   => ['Publish', 'publish'],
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
	 * Seconds as h:mm:ss.
	 */
	public static function duration(int $seconds): string {
		return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
	}

	public static function redirect(string $location): void {
		header("Location: $location", true, 303);
	}
}
