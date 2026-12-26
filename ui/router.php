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

$settings   = new Settings(getenv('LEDSPICER_TOOLS_WORK'));
View::$rows = $settings->rows;

// DNS rebinding reaches this server under an attacker's name: only IP addresses, localhost and the configured host are ours.
// Cross-site forms: browsers send Origin on every POST, and pages cannot change it.
$host = parse_url("http://{$_SERVER['HTTP_HOST']}", PHP_URL_HOST);
if (
	!(filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || in_array($host, ['localhost', $settings->host], true))
	|| $_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_ORIGIN'] ?? '') !== "http://{$_SERVER['HTTP_HOST']}"
) {
	http_response_code(403);
	echo "Forbidden: request from another site\n";
	return true;
}

// Browsers ask for the login once and send it with every request after.
if (
	$settings->login($_SERVER['REMOTE_ADDR'])
	&& !(($_SERVER['PHP_AUTH_USER'] ?? '') === $settings->user && password_verify($_SERVER['PHP_AUTH_PW'] ?? '', $settings->password))
) {
	http_response_code(401);
	header('WWW-Authenticate: Basic realm="LEDSpicer Tools"');
	echo "Login required\n";
	return true;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file(__DIR__ . "/public$path"))
	return false;

try {
	$pages = new Pages($settings);
	// The URL stays the page's own: the cache page reloads it until the page opens. Settings, runs and JSON calls go on.
	if ($_SERVER['REQUEST_METHOD'] === 'GET' && !in_array($path, ['/settings', '/mame', '/browse', '/run', '/run/log', '/run/full', '/sets', '/plugin/live', '/preview'], true) && $pages->stale())
		$path = '/cache';
	match ($path) {
		'/'                => $pages->dashboard(),
		'/settings'        => $pages->settings(),
		'/mame'            => $pages->mameAction(),
		'/profiler'        => $pages->profiler(),
		'/run'             => $pages->run(),
		'/run/log'         => $pages->runLog(),
		'/run/full'        => $pages->fullLog(),
		'/run/pack'        => $pages->pack(),
		'/pack'            => $pages->packResults(),
		'/browse'          => $pages->browse(),
		'/results'         => $pages->results(),
		'/set'             => $pages->set(),
		'/machines'        => $pages->machines(),
		'/publish'         => $pages->publish(),
		'/lists'           => $pages->lists(),
		'/seeds'           => $pages->seeds(),
		'/plugin'          => $pages->pluginTest(),
		'/plugin/live'     => $pages->pluginLive(),
		'/list'            => $pages->list(),
		'/list/prune'      => $pages->prune(),
		'/preview'         => $pages->preview(),
		'/sets'            => $pages->setSearch(),
		'/deploy'          => $pages->deploy(),
		'/settings/deploy' => $pages->deploySettings(),
		'/settings/pack'   => $pages->setupPack(),
		'/cache'           => $pages->cache(),
		default            => throw new \InvalidArgumentException("No page $path"),
	};
}
catch (\Throwable $error) {
	// -q mutes error_log() too: the terminal gets the line directly.
	file_put_contents('php://stderr', date('[D M j H:i:s Y] ') . "[500] {$_SERVER['REQUEST_METHOD']} $path: {$error->getMessage()}\n");
	http_response_code(500);
	View::render('error', 'Error', ['error' => $error]);
}
