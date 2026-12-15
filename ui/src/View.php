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

	/// The wiki page explaining each view, linked from its title.
	private const HELP = [
		'dashboard' => 'Web-interface',
		'settings'  => 'Web-interface',
		'versions'  => 'MAME-versions',
		'profiler'  => 'Profiler',
		'runs'      => 'Runs',
		'run'       => 'Runs',
		'results'   => 'Profiler-results',
		'set'       => 'Profiler-results',
		'compare'   => 'Profiler-results',
		'lists'     => 'Set-lists',
		'list'      => 'Set-lists',
		'gamedata'  => 'gameData',
		'seeds'     => 'Seeding',
		'plugin'    => 'Plugin-test',
		'publish'   => 'Publish',
	];

	/**
	 * @param array<string, mixed> $vars
	 */
	public static function render(string $view, string $title, array $vars = []): void {
		extract($vars);
		ob_start();
		require dirname(__DIR__) . "/views/$view.php";
		$content = ob_get_clean();
		$help    = self::HELP[$view] ?? null;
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
