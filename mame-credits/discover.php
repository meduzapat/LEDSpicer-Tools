#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\MameCredits;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Rules;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php; Common is shared by the tools.
spl_autoload_register(function (string $class): void {
	$directories = ['Common' => '/../common/src/', 'MameCredits' => '/src/'];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

$options = new Options(array_slice($argv, 1));
if ($options->help) {
	echo Options::USAGE;
	exit(0);
}
// The repository's config, then the user's own lines in <data>/config, which win on the same key.
$config   = fn(string $name): array => [__DIR__ . "/config/$name", ...array_filter(["$options->data/config/$name"], 'is_file')];
// The first mame on PATH, by its full path: the shape cache is rebuilt when the binary is newer.
$mame     = new Mame(current(array_filter(array_map(fn(string $directory): string => "$directory/mame", explode(':', getenv('PATH'))), 'is_executable')) ?: throw new \RuntimeException('No mame on PATH'));
$ignore   = new Rules($config('ignore.txt'), false, $mame->version);
$tuning   = new Tuning($config('tuning.txt'), $mame->version);
$runner   = $options->pluginTest
	? new PluginTester($options, $mame, __DIR__ . '/lua/tester.lua', $ignore, $tuning)
	: new Launcher(
		$options,
		$mame,
		__DIR__ . ($options->playing ? '/lua/playing.lua' : '/lua/discover.lua'),
		new Overrides($config('overrides.txt'), $mame->version),
		$ignore,
		$tuning
	);
exit($runner->run());
