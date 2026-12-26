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
Usage: pack.php --work DIR (--export FILE | --import FILE)

  A cabinet setup as one .tar.xz: cabinet settings, config files (machines, ignore, overrides, tuning, seeding,
  shapes), lists and seeds.

  --export  writes the working directory's setup to FILE
  --import  replaces the working directory's setup with FILE's; the current one is saved first as
            DIR/pack_old.tar.xz, which --import restores

TXT;

$options = getopt('', ['work:', 'export:', 'import:', 'help']);
if (isset($options['help']) || !isset($options['work']) || isset($options['export']) === isset($options['import'])) {
	fwrite(isset($options['help']) ? STDOUT : STDERR, USAGE);
	exit(isset($options['help']) ? 0 : 1);
}
$pack = new Pack(new Settings($options['work']));
if (isset($options['export'])) {
	$pack->export($options['export']);
	echo "Setup written to $options[export]\n";
}
else {
	$pack->import($options['import']);
	echo "Setup imported from $options[import]; the previous one is in $options[work]/" . Pack::BACKUP . "\n";
}
