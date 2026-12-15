#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Plugin test client: connects to the coinop plugin, says hi, prints every line it sends as "HH:MM:SS <line>"
 * until MAME (pid) quits; a reset closes the plugin's socket, so it connects again.
 * It never closes first: MAME dies writing to a closed connection (PROTOCOL.md).
 *
 * Usage: tap.php PORT PID
 */

[, $port, $pid] = $argv;

// A zombie MAME has quit: its parent has not reaped it yet.
$running = fn(): bool => is_file("/proc/$pid/stat") && explode(' ', file_get_contents("/proc/$pid/stat"))[2] !== 'Z';

while ($running()) {
	// Refused until the plugin listens: MAME still booting, or listening again after a reset.
	$socket = @stream_socket_client("tcp://127.0.0.1:$port");
	if ($socket === false) {
		usleep(250000);
		continue;
	}
	fwrite($socket, "hi\n");
	while (($line = fgets($socket)) !== false)
		echo date('H:i:s '), rtrim($line, "\r\n"), "\n";
	fclose($socket);
}
