<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

/**
 * A shell command started in its own session from a directory, outliving the server; its pid in <directory>/pid.
 */
final class Detached {

	/**
	 * Starts the command with bash; the server's sockets are inherited, closing them lets the server restart.
	 */
	public static function start(string $directory, string $command): void {
		$pid = exec(
			'cd ' . escapeshellarg($directory) . ' && setsid bash -c '
			. escapeshellarg('for fd in /proc/$$/fd/*; do fd=${fd##*/}; [ $fd -gt 2 ] && exec {fd}>&-; done; ' . $command)
			. ' < /dev/null > /dev/null 2>&1 & echo $!'
		);
		file_put_contents("$directory/pid", $pid);
	}

	/**
	 * The pid is alive and still ours, its working directory unchanged: after a reboot another process may hold the number.
	 */
	public static function alive(string $directory): bool {
		// readlink(1) prints nothing for a process gone or a zombie; PHP's readlink() warns when it goes meanwhile.
		return exec('readlink /proc/' . (int) file_get_contents("$directory/pid") . '/cwd') === realpath($directory);
	}
}
