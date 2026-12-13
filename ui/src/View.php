<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * Plain PHP templates in ui/views, wrapped in layout.php.
 */
final class View {

	/**
	 * @param array<string, mixed> $vars
	 */
	public static function render(string $view, string $title, array $vars = []): void {
		extract($vars);
		ob_start();
		require dirname(__DIR__) . "/views/$view.php";
		$content = ob_get_clean();
		require dirname(__DIR__) . '/views/layout.php';
	}

	public static function e(string|int|null $text): string {
		return htmlspecialchars((string) $text);
	}

	public static function redirect(string $location): void {
		header("Location: $location", true, 303);
	}
}
