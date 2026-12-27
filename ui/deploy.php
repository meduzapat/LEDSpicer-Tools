#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Common\Mame;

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
Usage: deploy.php --work DIR --parts PART[,PART...] [--only]

  Copies the parts the Deploy list's sets need into the deploy directory of the working directory's settings.
  Runs from the MAME directory: its mame.ini names the ROM, NVRAM and CFG directories.

  --parts  roms, chd, nvram, cfg, resources, data (gameData and credits.dat)
  --only   gameData and credits.dat with the list's sets only

TXT;

$options = getopt('', ['work:', 'parts:', 'only', 'help']);
if (isset($options['help']) || !isset($options['work'], $options['parts'])) {
	fwrite(isset($options['help']) ? STDOUT : STDERR, USAGE);
	exit(isset($options['help']) ? 0 : 1);
}
$settings = new Settings($options['work']);
$parts    = explode(',', $options['parts']);
if (array_diff($parts, array_keys(Deployer::PARTS)))
	throw new \InvalidArgumentException('Unknown parts: ' . implode(', ', array_diff($parts, array_keys(Deployer::PARTS))));
$sets     = (new Lists($settings->work))->get(Lists::DEPLOY);
$mame     = new Mame('./mame');
$deployer = new Deployer($settings->deploy, $sets);
echo count($sets) . " sets to $settings->deploy\n";
if (!is_dir($settings->deploy))
	mkdir($settings->deploy, 0777, true);
$section = fn(string $name) => print("== $name " . time() . "\n");

if (array_intersect(['roms', 'chd'], $parts)) {
	$section('machines');
	$machines = Deployer::machines($mame, $sets);
	echo count($machines) . " machines with ROMs or disks, parents, BIOS and devices included\n";
	foreach (array_intersect(['roms', 'chd'], $parts) as $part) {
		$section($part);
		$deployer->roms($machines, $mame->rompathDirectories(), $part === 'chd');
	}
}
foreach (array_intersect(['nvram', 'cfg'], $parts) as $part) {
	$section($part);
	$deployer->own($part, $part === 'nvram' ? $mame->nvram : $mame->cfg);
}
if (in_array('resources', $parts, true)) {
	$section('resources');
	$deployer->resources((new Resources($settings->work))->sources());
}
if (in_array('data', $parts, true)) {
	$section('data');
	$deployer->data($settings->gameData, $settings->dat($mame->folder), isset($options['only']));
}
if (in_array('roms', $parts, true)) {
	$section('verify');
	// CHDs are found in <rompath>/<set>/, so chd/ is a rompath directory too.
	passthru('./mame -verifyroms ' . implode(' ', array_map('escapeshellarg', $sets)) . ' -rompath ' . escapeshellarg("$settings->deploy/roms;$settings->deploy/chd") . " | grep -v ' is good\$'");
}
if (count($parts) === count(Deployer::PARTS))
	file_put_contents("$settings->deploy/" . Deployer::COPIED, implode("\n", $sets) . "\n");
