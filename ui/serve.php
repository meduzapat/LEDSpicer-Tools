#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php; Common is shared by the tools.
spl_autoload_register(function (string $class): void {
	$directories = ['Common' => '/../common/src/', 'Ui' => '/src/'];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

const USAGE = <<<'TXT'
Usage: serve.php [--work DIR]

  --work DIR  working directory: settings.ini, the profiler's results, cache and seeds, runs
              created when missing (default: current directory)
  --help      this text

TXT;

$args = array_slice($argv, 1);
if ($args === ['--help']) {
	echo USAGE;
	exit(0);
}
if ($args && ($args[0] !== '--work' || count($args) !== 2)) {
	fwrite(STDERR, USAGE);
	exit(1);
}
$work = $args[1] ?? '.';
if (!is_dir($work))
	mkdir($work, 0777, true);
$work     = realpath($work);
$settings = new Settings($work);
$settings->save();

// The router reads the working directory from the environment; workers keep a slow page from stalling the others.
putenv("LEDSPICER_TOOLS_WORK=$work");
putenv('PHP_CLI_SERVER_WORKERS=4');
// PHP ignores the system zone and falls back to UTC.
$zone = getenv('TZ') ?: preg_replace('#^.*/zoneinfo/#', '', readlink('/etc/localtime'));
echo "LEDSpicer Tools: http://$settings->host:$settings->port/ (working directory $work)\n";
// -q: no line per request; errors still get one, from the router. No time limit: the first page after a MAME update
// rebuilds the caches, longer than PHP's default 30 s.
pcntl_exec(PHP_BINARY, ['-q', '-d', "date.timezone=$zone", '-d', 'max_execution_time=0', '-S', "$settings->host:$settings->port", '-t', __DIR__ . '/public', __DIR__ . '/router.php']);
