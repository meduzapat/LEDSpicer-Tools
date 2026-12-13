# ui

A local web interface for the tools, served by PHP's built-in server. It runs the tools' own command lines and
reads their output files; nothing the tools do needs it.

> Status: in development. Covers MAME versions, profiler runs and results; set lists, gameData, seeds and plugin
> tests come next.

## Requirements

- Linux.
- PHP ≥ 8.1 CLI with the pcntl extension (the tools need XMLReader and DOM as well).

## Usage

Installation and first steps: see the [main README](../README.md#installation).

```bash
ui/serve.php --work ~/ledspicer-work
```

Then open http://127.0.0.1:16164/. The working directory (created when missing) holds everything the UI and the tools write:

| Path | Content |
|---|---|
| `settings.ini` | Listen address and port, runs kept, MAME versions. Address and port apply on the next start. |
| `results/`, `cache/`, `nvram-defaults/`, `cfg-defaults/` | The profiler's `--data` directory, shared by every MAME version. |
| `runs/current/` | The run in progress: `run.sh`, `pid`, `log`, `exit` once it ended, `stopped` after Stop. |
| `runs/<start>/` | Ended runs, the newest kept (settings: runs kept). |

Runs are started detached, in their own session: closing the browser or stopping the server does not stop them.
Stop sends SIGTERM to the whole run; the profiler finishes the sets in flight and resumes on the next run.
Only one run at a time, as the profiler requires.

## MAME versions

A MAME version is one directory holding the `mame` binary, its `mame.ini` and every directory the ini names
(link ROMs and CHDs kept elsewhere into it). Adding one creates `mame.ini` with `mame -createconfig` when it is
missing and the missing ROM and plugin directories inside it. Tools run from that directory with it first on
`PATH`, so they find that `mame` and its `mame.ini`.

The MAME Coin-Op plugin is linked by the user into the plugins directory; the version page shows whether it and
its `credits.dat` are there.

## Security

The UI starts processes on the machine it runs on and has no login. Keep the default listen address,
`127.0.0.1`, unless the network is trusted.
