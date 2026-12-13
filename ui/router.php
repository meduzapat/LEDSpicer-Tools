<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php; the UI reads the tools' own constants and parsers.
spl_autoload_register(function (string $class): void {
	$directories = [
		'Common'      => '/../common/src/',
		'GameData'    => '/../gamedata/src/',
		'MameCredits' => '/../mame-credits/src/',
		'Ui'          => '/src/',
	];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file(__DIR__ . "/public$path"))
	return false;

try {
	$pages = new Pages(new Settings(getenv('LEDSPICER_TOOLS_WORK')));
	match ($path) {
		'/'          => $pages->dashboard(),
		'/settings'  => $pages->settings(),
		'/versions'  => $pages->versions(),
		'/profiler'  => $pages->profiler(),
		'/runs'      => $pages->runs(),
		'/run'       => $pages->run(),
		'/run/log'   => $pages->runLog(),
		'/run/pack'  => $pages->pack(),
		'/browse'    => $pages->browse(),
		'/results'   => $pages->results(),
		'/set'       => $pages->set(),
		'/compare'   => $pages->compare(),
		'/gamedata'  => $pages->gameData(),
		'/publish'   => $pages->publish(),
		'/lists'     => $pages->lists(),
		'/list'      => $pages->list(),
		default      => throw new \InvalidArgumentException("No page $path"),
	};
}
catch (\Throwable $error) {
	http_response_code(500);
	View::render('error', 'Error', ['error' => $error]);
}
