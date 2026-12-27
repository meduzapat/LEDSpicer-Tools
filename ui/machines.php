#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php.
spl_autoload_register(function (string $class): void {
	$directories = ['Common' => '/../common/src/', 'GameData' => '/../gamedata/src/', 'MameCredits' => '/../mame-credits/src/', 'Ui' => '/src/'];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

const USAGE = <<<'TXT'
Usage: machines.php --work DIR --out FILE

  Writes the machine profiles of the working directory's cabinet for generate.php --machines: a line per set with its
  players, coin slots and play mode, the results' required DIPs included.

TXT;

$options = getopt('', ['work:', 'out:', 'help']);
if (isset($options['help']) || !isset($options['work'], $options['out'])) {
	fwrite(isset($options['help']) ? STDOUT : STDERR, USAGE);
	exit(isset($options['help']) ? 0 : 1);
}
$settings = new Settings($options['work']);
$content  = Machines::load($settings, new MameDirectory($settings->mame))->resolved();
file_put_contents("$options[out].tmp", $content);
rename("$options[out].tmp", $options['out']);
echo substr_count($content, "\n") . " machine profiles\n";
