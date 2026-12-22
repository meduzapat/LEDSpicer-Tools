#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\MameCredits\Index;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php.
spl_autoload_register(function (string $class): void {
	$directories = ['Common' => '/../common/src/', 'MameCredits' => '/../mame-credits/src/'];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

const USAGE = <<<'TXT'
Usage: cache.php --mame BINARY --cache DIR

  Rebuilds a MAME version's cache, writing "<machines read> <total>" to ./progress as it goes (total 0 while MAME
  writes its -listxml dump). The UI's cache page starts it and shows the progress.

TXT;

$options = getopt('', ['mame:', 'cache:', 'help']);
if (isset($options['help']) || !isset($options['mame'], $options['cache'])) {
	fwrite(isset($options['help']) ? STDOUT : STDERR, USAGE);
	exit(isset($options['help']) ? 0 : 1);
}
Index::refresh(new Mame($options['mame']), $options['cache'], function (int $read, int $total): void {
	// Renamed into place: the page never reads half a line.
	file_put_contents('progress.new', "$read $total");
	rename('progress.new', 'progress');
});
