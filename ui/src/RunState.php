<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

enum RunState: string {
	case Running  = 'running';
	case Finished = 'finished';
	case Stopped  = 'stopped';
	/// Gone without an exit code or a Stop: reboot, out of memory, killed by hand.
	case Killed   = 'killed';
}
