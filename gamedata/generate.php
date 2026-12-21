#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Mame;
use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeMap;
use LEDSpicerTools\Common\Tsv;

// Any warning is a bug: crash loudly.
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
});

// LEDSpicerTools\<Tool>\<Class> lives in <tool>/src/<Class>.php; Common is shared by the tools.
spl_autoload_register(function (string $class): void {
	$directories = ['Common' => '/../common/src/', 'GameData' => '/src/'];
	[, $tool, $name] = explode('\\', $class);
	require __DIR__ . $directories[$tool] . "$name.php";
});

$options = new Options(array_slice($argv, 1));
if ($options->help) {
	echo Options::USAGE;
	exit(0);
}

// The -listxml dump of --mame goes away even when the build fails.
$mame = $options->mame !== '' ? new Mame($options->mame) : null;
$temp = $mame ? tempnam(sys_get_temp_dir(), 'gamedata-') : '';
try {
	$mame?->writeListXml($temp);
	$listXml = new ListXml($temp ?: $options->listXml);
	$catver  = new Catver($mame->catver ?? $options->catver);
	if ($catver->version !== $listXml->version)
		fwrite(STDERR, "Warning: catver.ini is for MAME " . ($catver->version ?: 'unknown') . ", -listxml is $listXml->version; sets it does not know are excluded as no_category.\n");

	// Without nplayers.ini no set gets a play mode; the emitter then treats every player's controls as live.
	$path     = $mame ? $mame->nplayers : $options->nplayers;
	$nplayers = $path !== '' && is_file($path) ? new Nplayers($path) : null;
	if (!$nplayers)
		fwrite(STDERR, "Warning: no nplayers.ini" . ($mame ? " at $path" : '') . "; no set gets a play mode.\n");
	elseif ($nplayers->version !== $listXml->version)
		fwrite(STDERR, "Warning: nplayers.ini is for MAME " . ($nplayers->version ?: 'unknown') . ", -listxml is $listXml->version; sets it does not know take their parent's play mode or none.\n");

	$config     = __DIR__ . '/config';
	$categories = array_filter(
		array_map('trim', file("$config/categories.txt")),
		fn(string $line): bool => $line !== '' && !str_starts_with($line, '#')
	);
	$builder = new Builder(
		$listXml,
		new Filter($catver, new Rules(["$config/ignore.txt"], false, $listXml->version), $categories),
		new Rules(["$config/overrides.txt"], true, $listXml->version),
		$nplayers,
		new ShapeMap("$config/shapes.txt"),
		new Rules($options->machines === '' ? [] : [$options->machines], true, $listXml->version)
	);
}
finally {
	if ($temp)
		unlink($temp);
}

Tsv::write($options->report(), Builder::REPORT, $builder->report);
$errors = Check::errors($builder->lines);
if ($errors) {
	fwrite(STDERR, implode("\n", $errors) . "\nSelf-check failed, " . $options->out . " not written.\n");
	exit(1);
}
file_put_contents("$options->out.tmp", implode("\n", $builder->lines) . "\n");
rename("$options->out.tmp", $options->out);
echo count(preg_grep('/^<[MK] /', $builder->lines)) . " sets written to $options->out, report in " . $options->report() . "\n";
